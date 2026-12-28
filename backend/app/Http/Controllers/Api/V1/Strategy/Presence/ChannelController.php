<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Presence;

use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Presence\Channels\ChannelExports;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Support\Tables\NotATable;
use App\Domain\Support\Tables\TableFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Presence\BringExportRequest;
use App\Http\Resources\Strategy\PresenceAnswer;
use App\Http\Support\PresenceDesk;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\ThinkOfPresence;
use App\Models\LegalEntity;
use App\Models\StrategyChannelFigure;
use App\Models\StrategyChannelImport;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** The channels of the company: what is seen of them in public, and what the owner's own statistics say. */
final class ChannelController extends Controller
{
    private const MOST_ROWS = 5_000;

    public function __construct(private readonly PresenceDesk $desk, private readonly ChannelState $channels, private readonly ChannelExports $exports) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity);
        $all = PresencePlaces::ours()->whereIn('kind', StrategyPresencePlace::CHANNELS)->orderBy('kind')->orderBy('id')->get();

        return response()->json(['data' => $all->map(fn (StrategyPresencePlace $one): array => PresenceAnswer::channel($one, $this->channels->rhythm($who, $one)))->values(), 'meta' => ['total' => $all->count()]]);
    }

    public function show(Request $request, LegalEntity $entity, int $place): JsonResponse
    {
        $channel = $this->desk->ourChannel($place);
        $who = $this->desk->knows($entity);
        $newest = StrategyChannelImport::query()->with('broughtBy')->where('strategy_presence_place_id', $channel->id)->where('kind', StrategyChannelImport::FIGURES)->orderByDesc('id')->first();
        $feedback = StrategyFeedbackSum::query()->where('strategy_presence_place_id', $channel->id)->orderByDesc('strategy_channel_import_id')->orderByDesc('sample')->get();

        $rhythm = $this->channels->rhythm($who, $channel);

        return response()->json(['data' => [
            ...PresenceAnswer::channel($channel, $rhythm), 'reactions' => $this->channels->reactions($who, $channel), 'beside_peers' => $this->channels->besidePeers($who, $channel),
            'own_statistics' => $newest === null ? null : PresenceAnswer::import($newest, $this->exports->totals($newest)), 'not_known' => ChannelState::notKnown($newest !== null),
            'feedback' => $feedback->where('strategy_channel_import_id', $feedback->first()?->strategy_channel_import_id)->map(PresenceAnswer::feedback(...))->values(),
        ], 'meta' => ['called' => $this->desk->called($entity, array_keys($rhythm['offers'] ?? []), PresenceDesk::reader($request))]]);
    }

    public function posts(Request $request, LegalEntity $entity, int $place): JsonResponse
    {
        $asked = $request->validate(['topic' => ['sometimes', 'string', 'max:40'], 'format' => ['sometimes', 'string', 'max:40']]);
        // The posts of a confirmed competitor are public like ours and can be laid beside them.
        $page = StrategySocialPost::query()->where('strategy_presence_place_id', $this->desk->place($place)->id)->when(isset($asked['topic']), static fn (Builder $some): Builder => $some->whereJsonContains('topics', $asked['topic']))
            ->when(isset($asked['format']), static fn (Builder $some): Builder => $some->where('format', $asked['format']))->orderByRaw('published_on desc nulls last')->orderByDesc('id')->paginate(50);
        $figures = StrategyChannelFigure::query()->whereIn('strategy_social_post_id', array_map(static fn (StrategySocialPost $one): int => (int) $one->id, $page->items()))->orderBy('seen_on')->orderBy('id')->get()->groupBy('strategy_social_post_id');

        return PresenceDesk::list($page, static fn (StrategySocialPost $one): array => PresenceAnswer::post($one, ($figures[$one->id] ?? collect())->keyBy('metric')
            ->map(static fn (StrategyChannelFigure $row): array => ['value' => (string) $row->value, 'currency' => $row->currency, 'origin' => $row->origin, 'seen_on' => $row->seen_on->toDateString()])->all()), [
                'called' => $this->desk->called($entity, collect($page->items())->flatMap(static fn (StrategySocialPost $one): array => $one->offer_keys), PresenceDesk::reader($request)),
            ]);
    }

    public function exports(Request $request, LegalEntity $entity, int $place): JsonResponse
    {
        $page = StrategyChannelImport::query()->with('broughtBy')->where('strategy_presence_place_id', $this->desk->ourChannel($place)->id)->orderByDesc('id')->paginate(25);

        return PresenceDesk::list($page, fn (StrategyChannelImport $one): array => PresenceAnswer::import($one, $this->exports->totals($one)));
    }

    public function bring(BringExportRequest $request, LegalEntity $entity, int $place, Attachments $attachments): JsonResponse
    {
        $channel = $this->desk->ourChannel($place);
        [$file, $kind, $by] = [$request->file('file'), (string) $request->validated('kind'), PresenceDesk::reader($request)];
        $format = strtolower($file->getClientOriginalExtension());

        if (! in_array($format, TableFile::FORMATS, true) || ! AcceptedTypes::holdsATable($file->getClientOriginalName(), $file->getMimeType())) {
            return Refusal::because(['not_a_table'], PresenceDesk::WORDS);
        }

        $sha256 = (string) hash_file('sha256', (string) $file->getRealPath());

        if ($this->exports->before($channel, $kind, $sha256)) {
            return Refusal::because(['brought_before'], PresenceDesk::WORDS, 409);
        }

        $kept = null;

        try {
            $kept = $attachments->storeForLegalEntity((int) $entity->id, $by, EntityBooks::verifiedCompanies($entity), $file);

            if (! $kept->hasBeenRead()) {
                throw $kept->isQuarantined() ? AttachmentRefused::infected() : AttachmentRefused::scannerSilent();
            }

            // Nothing opens the table before it was scanned.
            [$headings, $rows, $problem] = self::read((string) $file->getRealPath(), $format);

            if ($problem !== null) {
                $kept->delete();

                return Refusal::because([$problem], PresenceDesk::WORDS);
            }

            $mapping = TableFile::headings($headings, ChannelExports::COLUMNS[$kind]);

            if ($kind === StrategyChannelImport::FEEDBACK) {
                // It was looked at for something harmful. What people wrote, and who, does not stay here.
                $kept->delete();
                $kept = null;
            } else {
                $kept->forceFill(['text' => null])->save();
            }

            [$import, $problems] = $this->exports->bring($this->desk->knows($entity), $channel, $kind, $rows, $mapping, array_values(array_filter(array_diff_key($headings, array_flip($mapping)))), [
                'file_name' => $file->getClientOriginalName(), 'file_digest' => $sha256, 'attachment_id' => $kept === null ? null : (int) $kept->id, 'taken_from' => (string) $request->validated('taken_from'),
            ], $by);
        } catch (AttachmentRefused $refused) {
            $kept?->delete();

            throw $refused->asValidation(app()->getLocale());
        } catch (Throwable $broken) {
            $kept?->delete();

            throw $broken;
        }

        if ($import === null) {
            $kept?->delete();

            return Refusal::because($problems, PresenceDesk::WORDS);
        }

        ThinkOfPresence::dispatch((int) $entity->id, (int) $request->user()->id);

        return response()->json(['data' => PresenceAnswer::import($import->refresh(), $this->exports->totals($import))], 201);
    }

    /** @return array{0: list<string>, 1: list<array{line: int, cells: list<string>}>, 2: string|null} */
    private static function read(string $path, string $format): array
    {
        [$headings, $rows, $sheet] = [null, [], null];

        try {
            foreach (TableFile::rows($path, $format) as $row) {
                $sheet ??= $row['sheet'];

                // One table is one sheet. The others are other tables.
                if ($row['sheet'] !== $sheet) {
                    break;
                }

                if ($headings === null) {
                    $headings = array_map(static fn (string $one): string => mb_substr($one, 0, 255), $row['cells']);

                    continue;
                }

                if (count($rows) >= self::MOST_ROWS) {
                    return [[], [], 'too_many_rows'];
                }

                $rows[] = ['line' => $row['line'], 'cells' => array_map(static fn (string $one): string => mb_substr($one, 0, 5_000), $row['cells'])];
            }
        } catch (NotATable) {
            return [[], [], 'not_a_table'];
        }

        return $rows === [] ? [[], [], 'no_rows'] : [$headings, $rows, null];
    }
}
