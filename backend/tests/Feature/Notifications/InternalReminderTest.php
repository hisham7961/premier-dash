<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Channels\Channel;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\Mime\Email;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * A reminder is for the people who work here. A letter to an authority is another thing altogether,
 * written, approved and recorded elsewhere, and a reminder must never be able to become one.
 */
final class InternalReminderTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $company;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['name' => 'Fixture Trading Co']);
    }

    #[Test]
    public function a_reminder_about_a_letter_reaches_the_accounts_that_may_read_it_and_nobody_the_letter_names(): void
    {
        config([
            'premier.notifications.email_enabled' => true, 'mail.default' => 'fixture',
            'mail.mailers.fixture' => ['transport' => 'smtp'], 'mail.from.address' => 'alerts@example.com',
        ]);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $reader->forceFill(['email' => 'reader@example.com', 'locale' => 'en'])->save();
        // Somebody who follows another company, and somebody who may not open the module at all.
        $this->userWith([Permissions::LEGAL_VIEW], []);
        $this->userWith([Permissions::SALES_VIEW], [(int) $this->company->id]);

        foreach (User::query()->pluck('id') as $id) {
            NotificationRule::query()->create([
                'user_id' => $id, 'type' => NotificationTypes::LEGAL_DEADLINE_APPROACHING, 'enabled' => true,
                'channels' => [Channels::IN_APP, Channels::EMAIL],
            ]);
        }

        $this->letter($this->entity, [
            'subject' => 'Request from inspector@authority.example', 'subject_ar' => 'طلب من inspector@authority.example',
            'response_due_state' => 'stated', 'response_due_at' => '2026-12-27 09:00:00', 'response_due_zone' => 'Asia/Kuwait',
        ]);

        $sent = [];
        Mail::shouldReceive('raw')->andReturnUsing(function (string $body, callable $compose) use (&$sent): null {
            $compose($message = new Message(new Email));
            $email = $message->getSymfonyMessage();
            $sent[] = ['to' => array_map(static fn ($a): string => $a->getAddress(), $email->getTo()), 'said' => $email->getSubject().' '.$body];

            return null;
        });

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame([['reader@example.com']], array_column($sent, 'to'));
        self::assertSame([$reader->id], Notification::query()->pluck('user_id')->all());
        // The sentence of its kind, and none of what the letter says or who wrote it.
        self::assertStringNotContainsString('authority.example', $sent[0]['said']);
        self::assertStringNotContainsString('Fixture', $sent[0]['said']);
        self::assertStringNotContainsString('authority.example', (string) json_encode(Notification::query()->sole()->toArray()));
    }

    #[Test]
    public function a_reminder_has_nowhere_to_put_an_outside_address_and_no_channel_that_takes_one(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        foreach (['official_letter', 'authority_portal', 'inspector@authority.example'] as $outside) {
            $this->actingAs($reader)->putJson('/api/v1/notifications/rules', [
                'type' => NotificationTypes::LEGAL_DEADLINE_APPROACHING, 'enabled' => true, 'channels' => [Channels::IN_APP, $outside],
            ])->assertStatus(422)->assertJsonValidationErrors('channels.1');
        }

        self::assertSame(0, NotificationRule::query()->count());
        self::assertSame(['in_app', 'push', 'email', 'whatsapp'], Channels::ALL);

        // Every channel is handed a person with an account here, and looks the address up itself.
        $to = (new ReflectionMethod(Channel::class, 'send'))->getParameters()[1]->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $to);
        self::assertSame(User::class, $to->getName());

        $fields = array_map(static fn ($p): string => $p->getName(), (new ReflectionMethod(Candidate::class, '__construct'))->getParameters());
        self::assertSame([], preg_grep('/address|mail|phone|recipient|authority|party/i', $fields));
        self::assertSame(0, NotificationDelivery::query()->count());
    }
}
