<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Messages;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Models\ConnectDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksWithMessages;
use Tests\TestCase;

/**
 * What a connector that comes with the platform says of the messages of its provider, held against the door itself: a
 * message signed the way the manifest describes comes in under every word it knows, and the same one with a foreign
 * signature, or from another store, brings nothing. A new connector is found by its file.
 */
final class MessagesOfEveryConnectorTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function connectors(): array
    {
        $all = [];

        foreach (glob(dirname(__DIR__, 4).'/resources/connect/*.php') ?: [] as $file) {
            $key = basename($file, '.php');

            if (! in_array($key, ShippedManifests::NO_CONNECTOR, true) && preg_match("/^    'messages' => \\[/m", (string) file_get_contents($file)) === 1) {
                $all[$key] = [$file];
            }
        }

        return $all;
    }

    #[Test]
    #[DataProvider('connectors')]
    public function a_message_signed_as_its_manifest_says_comes_in_and_no_other(string $file): void
    {
        $this->openTheHub();
        $manifest = Manifest::of(require $file);
        [$account, $source] = $this->connected($manifest, $this->ours);
        $told = Messages::of($manifest, (array) $account->settings) ?? self::fail('It says nothing of messages.');
        $door = app(HookDesk::class)->make($source, $this->owner);
        $secret = $door->secret ?? 'invented-secret-of-the-provider';
        $door->secret ?? app(HookDesk::class)->changeSecret($door->hook, $secret, false, 1, $this->owner);
        self::assertNotSame([], $told->means);
        $nth = 0;

        foreach ($told->means as $kind => $means) {
            $says = [$told->once => 'm-'.++$nth, $told->of => $kind, $means['key'] => "90{$nth}"] + ($told->source === null ? [] : [$told->source => $told->host ?? $source->key]);
            [$body, $headers] = self::written($told, $says);

            $this->send($door, $body, [...$headers, ...self::signed($told, $body, 'somebody-elses-secret')])->assertNotFound();
            $this->send($door, $body, [...$headers, ...self::signed($told, $body, $secret)])->assertOk();
            $came = $this->messagesOf($this->ours)->last();
            self::assertSame([ConnectDelivery::WAITING, null, $means['dataset'], "90{$nth}"], [$came->state, $came->why, $came->dataset, $came->key], $kind);
        }

        self::assertCount($nth, $this->messagesOf($this->ours));

        if ($told->source !== null) {
            [$body, $headers] = self::written($told, [$told->once => 'm-x', $told->of => (string) $kind, $means['key'] => '1', $told->source => 'another-store']);
            $this->send($door, $body, [...$headers, ...self::signed($told, $body, $secret)])->assertOk();
            self::assertSame('of_another_source', $this->messagesOf($this->ours)->last()->why);
        }
    }

    #[Test]
    public function two_deliveries_of_one_action_at_shopify_are_two_messages_and_one_that_is_sent_again_is_one(): void
    {
        $this->openTheHub();
        $manifest = Manifest::of(require resource_path('connect/shopify.php'));
        [$account, $source] = $this->connected($manifest, $this->ours);
        $told = Messages::of($manifest, (array) $account->settings) ?? self::fail('It says nothing of messages.');
        $door = app(HookDesk::class)->make($source, $this->owner);
        app(HookDesk::class)->changeSecret($door->hook, 'invented-secret-of-the-provider', false, 1, $this->owner);

        foreach ([['d-1', 'open'], ['d-1', 'open'], ['d-2', 'shut']] as [$delivery, $state]) {
            $body = (string) json_encode(['admin_graphql_api_id' => 'gid://shopify/Order/900', 'state' => $state]);
            $says = ['Content-Type' => 'application/json', 'X-Shopify-Topic' => 'orders/updated', 'X-Shopify-Event-Id' => 'one-action', 'X-Shopify-Webhook-Id' => $delivery, 'X-Shopify-Shop-Domain' => $told->host ?? $source->key];
            $this->send($door, $body, [...$says, ...self::signed($told, $body, 'invented-secret-of-the-provider')])->assertOk();
        }

        self::assertSame([2, 1], $this->messagesOf($this->ours)->pluck('times')->all());
    }

    /**
     * @param  array<string, string>  $says  by the header or the place in the body
     * @return array{0: string, 1: array<string, string>}
     */
    private static function written(Messages $told, array $says): array
    {
        [$body, $headers] = [['note' => 'invented'], ['Content-Type' => 'application/json']];

        foreach ($says as $at => $word) {
            Messages::isAHeader($at) ? $headers[$at] = $word : data_set($body, $at, $word);
        }

        return [(string) json_encode($body), $headers];
    }

    /** @return array<string, string> */
    private static function signed(Messages $told, string $body, string $secret): array
    {
        $at = (string) now()->getTimestamp();

        if ($told->kind === 'token') {
            return [$told->header => $told->before.$secret];
        }

        $sign = hash_hmac(substr($told->kind, 5), $told->isTheMomentSigned ? $at.'.'.$body : $body, $secret, true);
        $sign = $told->before.($told->as === 'hex' ? bin2hex($sign) : base64_encode($sign));

        return [
            $told->header => $told->parts === null ? $sign : implode(',', [...($told->parts['moment'] === null ? [] : [$told->parts['moment'].'='.$at]), $told->parts['mark'].'='.$sign]),
            ...($told->moment === null ? [] : [$told->moment => $at]),
        ];
    }
}
