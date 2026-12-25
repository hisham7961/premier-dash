<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Access\WhoPays;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\Industries\UsualSubjects;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Legal\Status\UncoveredRegister;
use App\Domain\Legal\Tax\TaxDomain;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleResearchText;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Which official texts on file are worth putting to a model for one legal entity without anybody asking
 * for it, and who pays.
 *
 * A place can have its law on file and no rule drawn from it, because nobody came back for that. What to
 * read it for is taken from the entity's own file: what it is registered for there, what it owes there
 * and what its line of work usually brings. Where the file names no subject none is guessed.
 *
 * Money is spent here with nobody watching. So a text is read once for a subject and not again the next
 * night, and somebody has to answer for the cost who could ask for the same reading themselves.
 */
final readonly class TextsToRead
{
    /** Paid research is off, which is how it is shipped. */
    public const OFF = 'paid_research_is_off';

    /** Whoever turned it on is gone, may not ask for a reading any more, or has no spending limit. */
    public const NOBODY_PAYS = 'nobody_pays_for_the_reading';

    /** Whoever gave the officer leave could not ask for a reading themselves. */
    public const NOT_THEIRS_TO_ASK = 'a_reading_is_not_theirs_to_ask_for';

    public const NO_MODEL = 'no_model_to_read_with';

    /** One that stopped before its end is begun again after this long, and not every night. */
    private const AGAIN_AFTER_DAYS = 7;

    /** The subject a registration is about, by its tax and otherwise by its kind. One that is not here names none. */
    private const SUBJECT_OF = [
        TaxDomain::VAT => 'value_added_tax',
        TaxDomain::GST => 'value_added_tax',
        TaxDomain::SALES => 'sales_tax',
        TaxDomain::CORPORATE_INCOME => 'corporate_tax',
        TaxDomain::WITHHOLDING => 'withholding_tax',
        TaxDomain::CUSTOMS => 'customs_and_trade',
        TaxDomain::PAYROLL => 'payroll_and_social',
        'social_insurance' => 'payroll_and_social',
        LegalRegistrationKind::COMMERCIAL_LICENCE => 'licensing',
        LegalRegistrationKind::CHAMBER_OF_COMMERCE => 'licensing',
        'economic_substance' => 'governance_and_filings',
    ];

    public function __construct(
        private DraftsFromLaw $model,
        private ExplainsChanges $budgets,
        private UncoveredRegister $uncovered,
        private UsualSubjects $usual,
        private WhoPays $pays,
    ) {}

    /**
     * What is waiting to be read at these places, and why the rest of it is not.
     *
     * @param  list<Jurisdiction>  $places  those that are in use
     * @param  list<int>  $bare  those among them without any approved law, which are told why nothing is read there
     * @return array{readings: list<array{place: Jurisdiction, subject: string, texts: list<int>}>, without_a_text: list<array{place: Jurisdiction, subject: string}>, read_before: int, stopped: int, no_text: int, no_subject: int}
     */
    public function waiting(LegalEntity $entity, array $places, array $bare, CarbonImmutable $today): array
    {
        $found = ['readings' => [], 'without_a_text' => [], 'read_before' => 0, 'stopped' => 0, 'no_text' => 0, 'no_subject' => 0];
        $ids = array_map(static fn (Jurisdiction $place): int => (int) $place->id, $places);
        $never = $this->uncovered->neverSpokenFor($ids);
        $named = $this->subjectsNamed($entity, $ids, $today);

        foreach ($places as $place) {
            $id = (int) $place->id;
            $isBare = in_array($id, $bare, true);
            $texts = PlaceResearch::textsOf($place)->modelKeys();

            if ($named[$id] === []) {
                $found['no_subject'] += (int) $isBare;
            }

            if ($texts === []) {
                $found['no_text'] += (int) $isBare;

                foreach ($isBare ? array_intersect($named[$id], $never[$id]) : [] as $subject) {
                    $found['without_a_text'][] = ['place' => $place, 'subject' => $subject];
                }

                continue;
            }

            foreach (array_intersect($named[$id], $never[$id]) as $subject) {
                $unread = array_values(array_diff($texts, self::given($id, $subject)));

                if ($unread === []) {
                    $found['read_before']++;
                } elseif (self::stoppedLately($id, $subject)) {
                    $found['stopped']++;
                } else {
                    $found['readings'][] = ['place' => $place, 'subject' => $subject, 'texts' => $unread];
                }
            }
        }

        return $found;
    }

    /**
     * Who pays for a reading nobody asked for by hand, or why nobody does.
     *
     * @param  User  $acting  on whose authority the officer works, who has to be somebody who could ask for it
     * @return array{0: ?User, 1: ?string}
     */
    public function payer(User $acting): array
    {
        return PaidResearch::isOn() && $this->model->whyNot() !== null ? [null, self::NO_MODEL] : $this->whoPays($acting);
    }

    /**
     * The same of anything a model is asked for here: paid research is on, and both are people who could
     * ask for it themselves.
     *
     * @return array{0: ?User, 1: ?string}
     */
    public function whoPays(User $acting): array
    {
        if (! PaidResearch::isOn()) {
            return [null, self::OFF];
        }

        if (! PlaceResearch::mayAsk($acting)) {
            return [null, self::NOT_THEIRS_TO_ASK];
        }

        $payer = User::query()->find(PaidResearch::switchedOnBy());

        $missing = $this->pays->whyNot($payer, static fn (User $one): bool => PaidResearch::mayAnswerFor($one) && PlaceResearch::mayAsk($one));

        return match (true) {
            $missing !== null && $missing !== WhoPays::NOBODY => [null, $missing],
            $missing !== null, ! $this->budgets->canBePaidForBy($payer) => [null, self::NOBODY_PAYS],
            default => [$payer, null],
        };
    }

    /**
     * The subjects the entity's own file speaks of at each place, what it is registered for first.
     *
     * @param  list<int>  $places
     * @return array<int, list<string>>
     */
    private function subjectsNamed(LegalEntity $entity, array $places, CarbonImmutable $today): array
    {
        $day = $today->toDateString();
        $named = array_fill_keys($places, []);

        $registrations = LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('jurisdiction_id', $places)
            ->whereNotIn('status', ['deregistered', 'expired'])
            ->where(static fn ($to) => $to->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day))
            ->orderBy('id')
            ->get(['jurisdiction_id', 'kind', 'tax_domain']);

        foreach ($registrations as $registration) {
            $named[(int) $registration->jurisdiction_id][] = self::SUBJECT_OF[$registration->tax_domain ?? $registration->kind] ?? null;
        }

        $duties = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('jurisdiction_id', $places)
            ->where('applicability', '<>', 'no')
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            ->distinct()
            ->orderBy('topic')
            ->get(['jurisdiction_id', 'topic']);

        foreach ($duties as $duty) {
            $named[(int) $duty->jurisdiction_id][] = $duty->topic;
        }

        $usual = $this->usual->of(array_values(array_filter(array_column(BusinessScope::activities($entity, $today), 'code'))));

        return array_map(static fn (array $subjects): array => array_values(array_unique(array_filter([...$subjects, ...$usual]))), $named);
    }

    /**
     * The texts a model was given on this subject already. One of which nothing was read, because the run
     * ended before its turn came, is not among them. One it answered with nonsense is.
     *
     * @return list<int>
     */
    private static function given(int $place, string $subject): array
    {
        return LegalRuleResearchText::query()
            ->whereHas('run', static fn ($run) => $run->where('jurisdiction_id', $place)->where('topic', $subject))
            ->where(static fn ($text) => $text
                ->where('letters_read', '>', 0)
                ->orWhereHas('run', static fn ($run) => $run->where('why', DraftsRead::UNREADABLE)))
            ->distinct()
            ->pluck('legal_source_version_id')
            ->map(intval(...))
            ->all();
    }

    private static function stoppedLately(int $place, string $subject): bool
    {
        return LegalRuleResearchRun::query()
            ->where('jurisdiction_id', $place)
            ->where('topic', $subject)
            ->where('state', LegalRuleResearchRun::STOPPED)
            ->where('ended_at', '>=', now()->subDays(self::AGAIN_AFTER_DAYS))
            ->exists();
    }
}
