<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\FilingEndpoints;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Models\LegalFilingEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Which authorities this platform could talk to, and what stands between it and each of them.
 *
 * It is shipped connected to none.
 */
class FilingConnectionController extends Controller
{
    use AnswersForFilings;

    public function __construct(private readonly FilingEndpoints $endpoints) {}

    public function index(): JsonResponse
    {
        return $this->listed();
    }

    /** Record an address. Recording another one for the same place undoes what was confirmed about it. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'authority_id' => ['required', 'integer'],
            'connector' => ['required', 'string', 'regex:/^[a-z][a-z0-9_-]{1,63}$/'],
            'url' => ['required', 'string', 'max:255'],
            'environment' => ['required', Rule::in([LegalFilingEndpoint::TEST, LegalFilingEndpoint::LIVE])],
        ]);

        [$endpoint, $problems] = $this->endpoints->record([
            'authority_id' => (int) $data['authority_id'], 'connector' => $data['connector'],
            'url' => $data['url'], 'environment' => $data['environment'],
        ], self::reader($request));

        return $endpoint === null ? self::refused($problems) : response()->json($this->listed()->getData(true), 201);
    }

    /** Confirm that it is the authority's own, and say where that was seen. */
    public function verify(Request $request, LegalFilingEndpoint $endpoint): JsonResponse
    {
        $data = $request->validate(['verified_from' => ['required', 'string', 'max:2000']]);
        $problems = $this->endpoints->verify($endpoint, (string) $data['verified_from'], self::reader($request));

        return $problems === [] ? $this->listed() : self::refused($problems);
    }

    /** Let this platform talk to it. */
    public function allow(Request $request, LegalFilingEndpoint $endpoint): JsonResponse
    {
        $problems = $this->endpoints->allow($endpoint, self::reader($request));

        return $problems === [] ? $this->listed() : self::refused($problems);
    }

    public function destroy(Request $request, LegalFilingEndpoint $endpoint): Response
    {
        $this->endpoints->remove($endpoint, self::reader($request));

        return response()->noContent();
    }

    private function listed(): JsonResponse
    {
        return response()->json([
            'data' => array_map(static fn (array $row): array => [
                'authority_id' => (int) $row['authority']->id,
                'authority' => $row['authority']->name,
                'authority_ar' => $row['authority']->name_ar ?? $row['authority']->name,
                'jurisdiction' => $row['authority']->jurisdiction?->name,
                'jurisdiction_ar' => $row['authority']->jurisdiction?->name_ar ?? $row['authority']->jurisdiction?->name,
                'state' => $row['state'],
                'state_label' => FilingConnectors::describe($row['state'])['en'],
                'state_label_ar' => FilingConnectors::describe($row['state'])['ar'],
                'endpoint' => $row['endpoint'] === null ? null : [
                    'id' => (int) $row['endpoint']->id,
                    'connector' => (string) $row['endpoint']->connector,
                    'url' => (string) $row['endpoint']->url,
                    'environment' => (string) $row['endpoint']->environment,
                    'verified_at' => $row['endpoint']->verified_at?->toIso8601String(),
                    'verified_from' => $row['endpoint']->verified_from,
                    'allowed_at' => $row['endpoint']->host_approved_at?->toIso8601String(),
                ],
            ], $this->endpoints->all()),
            'meta' => ['sending_is_open' => SubmissionGate::isOpen()],
        ]);
    }
}
