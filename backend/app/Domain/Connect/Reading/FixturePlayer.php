<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\FetchesWhatWasMade;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Way\Destinations;
use App\Domain\Connect\Way\Judged;
use App\Domain\Connect\Way\Raw;
use App\Domain\Connect\Way\Storehouse;
use App\Models\ConnectAccount;
use SensitiveParameter;

/**
 * Answers the questions of a manifest from invented answers in the shape of the documentation, for a test and for a
 * preview. It opens no connection. A question the manifest does not name is refused here as at the gate, and an
 * answer goes through the same judgement.
 */
final class FixturePlayer implements AsksAProvider, FetchesWhatWasMade
{
    /** @var list<Call> what was asked, in its order */
    public array $asked = [];

    /** @var array<string, int> */
    private array $turn = [];

    /** @param  array<string, list<Raw>>  $answers  by the key of the question, in the order they come; the last one stays */
    public function __construct(private readonly Manifest $manifest, private readonly array $answers, private readonly ?string $folder = null) {}

    /**
     * The answers of a folder: `probe.json`, `orders-1.json`, `orders-2.json`, `orders.returns-1.json`. Beside one can
     * stand `orders-1.head.json` with the headers that came with it.
     */
    public static function of(Manifest $manifest, string $folder): self
    {
        $answers = [];

        foreach (array_keys($manifest->asks) as $of) {
            $files = array_values(array_filter(glob("{$folder}/{$of}*") ?: [], static fn (string $file): bool => preg_match('~/'.preg_quote($of, '~').'(?:-\d+)?\.(?:json|csv|xml|txt|gz)$~D', $file) === 1));
            natsort($files);

            foreach ($files as $file) {
                $head = preg_replace('/\.[a-z]+$/', '.head.json', $file);
                $kind = ['json' => 'application/json', 'csv' => 'text/csv', 'xml' => 'application/xml', 'gz' => 'application/octet-stream'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'text/plain';
                $answers[$of][] = new Raw(200, ['content-type' => $kind, ...(is_string($head) && is_file($head) ? array_change_key_case((array) json_decode((string) file_get_contents($head), true)) : [])], (string) file_get_contents($file), 0);
            }
        }

        return new self($manifest, $answers, $folder);
    }

    /** What was made lies beside the answers, as `ad_days.lies_at.zip`. */
    public function fetch(ConnectAccount $account, string $dataset, #[SensitiveParameter] string $address, string $into): void
    {
        $made = $this->manifest->dataset($dataset)->made ?? throw new Refused(Refused::NOT_ASKED, 'question_not_named');
        $host = Storehouse::hostOf($address) ?? throw new Refused(Refused::NOT_ASKED, 'storage_unfit');
        $made->isNamed($host) || $made->isOfAFamily($host) || throw new Refused(Refused::NOT_ASKED, 'storage_not_named');
        $file = $this->folder === null ? null : (glob("{$this->folder}/{$dataset}.lies_at.*") ?: [])[0] ?? null;
        $file === null && throw new Refused(Refused::NOT_ASKED, 'no_answer_invented');
        copy($file, $into);
        Judged::fetched(new Raw(200, [], (string) file_get_contents($file, length: 4_096), 0), $into, $made->packed);
    }

    public function ask(ConnectAccount $account, Call $call): Reply
    {
        $asked = $this->manifest->ask($call->of);
        $settings = Destinations::settings($account, $this->manifest);
        $host = $this->manifest->hostsFor($settings)[$asked->host ?? $this->manifest->hosts[0]] ?? null;
        $why = $call->host !== $host ? 'host_not_named' : $asked->whyNot($call, $settings);

        if ($why !== null) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }

        $this->asked[] = $call;
        $answers = $this->answers[$call->of] ?? throw new Refused(Refused::NOT_ASKED, 'no_answer_invented');
        $turn = $this->turn[$call->of] = ($this->turn[$call->of] ?? 0) + 1;

        return Judged::of($this->manifest, $asked, $answers[min($turn, count($answers)) - 1]);
    }
}
