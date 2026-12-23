<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Domain\Legal\Modules\Sanctions\SanctionsNews;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalEntity;
use App\Models\SanctionsPotentialMatch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * A party confirmed to be on a sanctions list, told at once to the people who answer for the
 * company's duties.
 *
 * One notice for a party, whichever lists name it. It says that there is one and names nobody: who it
 * is, on which list and who confirmed it are read on the page, by whoever may read names. The hourly
 * look says it for the first time where the first attempt did not get through.
 */
final class SanctionsNotices implements SanctionsNews
{
    use BidiText;

    /** One that nobody was told of for longer is found on the page and is no longer news. */
    private const DAYS = 7;

    public function __construct(private readonly Container $container) {}

    public function confirmed(SanctionsPotentialMatch $match): void
    {
        [$id, $entityId] = [(int) $match->id, (int) $match->legal_entity_id];

        // Once it is written. A notice of something that was then taken back would be untrue, and one
        // that cannot be given takes nothing back.
        DB::afterCommit(fn () => rescue(function () use ($id, $entityId): void {
            $entity = LegalEntity::query()->find($entityId);

            foreach ($entity instanceof LegalEntity ? $this->waiting($entity) : [] as $party => $matches) {
                if (in_array($id, array_map(static fn (SanctionsPotentialMatch $one): int => (int) $one->id, $matches), true)) {
                    $this->container->make(NotificationDispatcher::class)->dispatch(
                        $this->notice($matches, $entity),
                        new DetectionWindow(since: null, now: CarbonImmutable::now()),
                    );
                }
            }
        }));
    }

    /** @return list<Candidate> the parties of one entity that were confirmed lately and nobody has taken up */
    public function of(LegalEntity $entity): array
    {
        $lately = CarbonImmutable::now()->subDays(self::DAYS);

        return array_values(array_map(
            fn (array $matches): Candidate => $this->notice($matches, $entity),
            array_filter($this->waiting($entity), static fn (array $matches): bool => $matches[0]->decided_at?->greaterThanOrEqualTo($lately) === true),
        ));
    }

    /**
     * Whether the party stands marked and its risk is still for somebody to take up.
     *
     * @param  array<string, mixed>  $data
     */
    public function stands(LegalEntity $entity, array $data): bool
    {
        foreach ($this->waiting($entity) as $matches) {
            if ((int) $matches[0]->id === (int) ($data['sanctions_match'] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The parties nobody has taken up: no risk is on record, or it is open and nobody is responsible
     * for it. By party, each with its decisions from the first that stands.
     *
     * @return array<string, non-empty-list<SanctionsPotentialMatch>>
     */
    private function waiting(LegalEntity $entity): array
    {
        $parties = [];

        foreach (SanctionsPotentialMatch::query()->where('legal_entity_id', $entity->id)->marked()->with(['run', 'risk'])->orderBy('id')->get() as $match) {
            $parties[ListedParties::partyOf($match)][] = $match;
        }

        return array_filter($parties, static function (array $matches): bool {
            $risks = array_filter(array_map(static fn (SanctionsPotentialMatch $match) => $match->risk, $matches));

            foreach ($risks as $risk) {
                if ($risk->remediation_state !== RiskVocabulary::OPEN || $risk->responsible_user_id !== null) {
                    return false;
                }
            }

            return true;
        });
    }

    /** @param  non-empty-list<SanctionsPotentialMatch>  $matches */
    private function notice(array $matches, LegalEntity $entity): Candidate
    {
        $risk = null;

        foreach ($matches as $match) {
            $risk ??= $match->risk;
        }

        $said = fn (string $part, string $language): string => (string) __('legal_sanctions.notice.'.$part, [
            'whose' => self::isolated($entity->displayName($language)),
        ], $language);
        $body = $risk === null ? 'without_a_risk' : 'with_a_risk';

        return new Candidate(
            type: NotificationTypes::LEGAL_SANCTIONS_MATCH,
            companyId: null,
            dedupeKey: 'sanctions_match:'.$matches[0]->id,
            severity: 'danger',
            title: $said('title', 'en'),
            titleAr: $said('title', 'ar'),
            body: $said($body, 'en'),
            bodyAr: $said($body, 'ar'),
            data: ['sanctions_match' => (int) $matches[0]->id],
            deepLink: RecordPage::of(
                $risk === null ? DueItem::page(ComplianceModuleRegistry::SANCTIONS_SCREENING, '', 0) : RecordPage::about($risk),
                (int) $entity->id,
            ),
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            // Without a risk there is only the page that names the party, and not everybody may open it.
            alsoRequires: $risk === null ? [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES] : [],
        );
    }
}
