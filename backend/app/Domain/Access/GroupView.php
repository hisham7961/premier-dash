<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reading several legal persons at once: who may, and the record that they did.
 *
 * It widens nothing. The scope is still what this reader was granted one by one, and every record in
 * the answer still says whose it is. What a group view adds is a figure across companies that keep
 * separate books, so it is an authority of its own and leaves a line behind it.
 */
final class GroupView
{
    public const TAKEN = 'legal.group_viewed';

    /** One line an hour for the same person and the same set. A page that asks ten questions is one look. */
    private const SAME_LOOK_MINUTES = 60;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws CombinedScopeNotPermitted */
    public function allow(?User $user): void
    {
        // Nobody signed in is refused by the route, in its own words, and unattended work by a ceiling alone.
        if (! app(AuthorityCeiling::class)->opens($user, Permissions::REPORTS_VIEW_COMBINED)) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }
    }

    /**
     * Write down a group view that was answered, and hand the answer on.
     *
     * After the answer and not before it, because a refusal is not a view. Before the reader has it,
     * because one that could not be written down is not given either.
     */
    public function recording(Request $request, Response $response): Response
    {
        $user = $this->entities->user();
        $ids = $this->entities->ids();

        if ($user === null || count($ids) < 2 || $response->getStatusCode() >= 400 || ! $this->isGroupView($request)) {
            return $response;
        }

        sort($ids);

        $already = AuditLog::query()
            ->where('user_id', $user->id)
            ->where('action', self::TAKEN)
            ->where('created_at', '>=', now()->subMinutes(self::SAME_LOOK_MINUTES))
            ->whereRaw("context->'legal_entity_ids' = ?::jsonb", [json_encode($ids, JSON_THROW_ON_ERROR)])
            ->exists();

        if (! $already) {
            $this->audit->log(self::TAKEN, null, [], ['legal_entity_ids' => $ids, 'asked_for' => (string) $request->route()?->getName()], $user);
        }

        return $response;
    }

    /**
     * Asked for by naming legal entities, or in the legal centre with several companies selected.
     * The second was allowed where the companies were combined, and costs the same permission there.
     *
     * An address that names one legal person is answered about that one, whatever else is selected.
     */
    private function isGroupView(Request $request): bool
    {
        if ($request->route('entity') !== null || $request->route('legalEntity') !== null) {
            return false;
        }

        return $this->entities->isCombined()
            || ($this->companies->isCombined() && $request->routeIs('api.v1.legal.*'));
    }
}
