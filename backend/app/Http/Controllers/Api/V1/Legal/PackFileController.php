<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Packs\PackFile;
use App\Domain\Legal\Rules\RuleWords;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPackVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bringing in a pack that was exported from another installation.
 *
 * What a file says is somebody else's claim. It is looked at first, it is checked as anything typed
 * by hand is, and it arrives as a draft or not at all.
 */
final class PackFileController extends Controller
{
    /** The largest file read, in bytes. The largest pack a version can carry is well under it. */
    private const MOST = 4_000_000;

    public function __construct(private readonly PackFile $files, private readonly AuditLogger $audit) {}

    /** What the file would bring in, rule by rule, and what stands in the way. Writes nothing. */
    public function preview(Request $request): JsonResponse
    {
        [$file, $label, $problems] = self::sent($request);

        if ($problems !== []) {
            return Refusal::because($problems, 'legal_rules');
        }

        [$read, $problems] = $this->files->preview($file, $request->user(), $label);

        return self::told($read, $problems);
    }

    /** Bring it in: every rule or none, as a draft that nobody here has approved. */
    public function store(Request $request): JsonResponse
    {
        [$file, $label, $problems] = self::sent($request);

        if ($problems !== []) {
            return Refusal::because($problems, 'legal_rules');
        }

        [$read, $problems] = $this->files->import($file, $request->user(), $label);

        if ($read === null || $problems !== []) {
            return self::told($read, $problems);
        }

        $version = CountryPackVersion::query()->findOrFail((int) $read['version']['id']);

        $this->audit->log('legal.country_pack_version.brought_in', $version, [], [
            'country_pack_id' => (int) $version->country_pack_id,
            'version_label' => $version->version_label,
            // Not under the word it has in the file: the trail takes that one for a password's and hides it.
            'content_digest' => $read['content_hash'],
            'rules' => count($read['rules']),
            'texts_not_here' => count($read['texts_not_here']),
        ], $request->user());

        return response()->json(['data' => $read], 201);
    }

    /**
     * Read from what was sent and not from the request's own fields: on their way into those, spaces
     * are trimmed and empty words turned to nothing, and the contents would stop matching their hash.
     *
     * @return array{0: array<string, mixed>, 1: ?string, 2: list<string>}
     */
    private static function sent(Request $request): array
    {
        $body = $request->getContent();

        if (strlen($body) > self::MOST) {
            return [[], null, ['the_file_holds_too_much']];
        }

        $sent = json_decode($body, true, 64);
        $file = is_array($sent) ? ($sent['file'] ?? null) : null;
        $label = is_array($sent) ? ($sent['version_label'] ?? null) : null;

        return is_array($file) && ($label === null || (is_string($label) && mb_strlen($label) <= 64))
            ? [$file, $label === null || trim($label) === '' ? null : trim($label), []]
            : [[], null, ['not_a_pack_file']];
    }

    /**
     * @param  ?array<string, mixed>  $read
     * @param  list<string>  $problems
     */
    private static function told(?array $read, array $problems): JsonResponse
    {
        if ($read === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $read['refused'] = array_map(static fn (array $rule): array => [
            ...$rule,
            'problems' => Refusal::sentences($rule['problems'], 'legal_rules'),
        ], $read['refused']);

        return response()->json([
            'data' => $read,
            'meta' => [
                'may_be_brought_in' => $problems === [],
                'details' => Refusal::sentences($problems, 'legal_rules'),
                'note' => RuleWords::say('file_is_a_draft'),
            ],
        ], $problems === [] ? 200 : 422);
    }
}
