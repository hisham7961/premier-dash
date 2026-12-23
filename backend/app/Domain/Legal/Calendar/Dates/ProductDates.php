<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Products\PaperName;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Domain\Legal\RecordPage;
use App\Models\ProductClassification;
use App\Models\ProductComplianceRecord;
use App\Models\ProductImportRestriction;
use App\Models\ProductMarketParty;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSiteCertificate;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The days on a product's papers: a registration or a certificate that runs out, a review that falls
 * due, a role somebody has for a time, a class or a limit on importing that changes.
 *
 * What was applied for, decided or reviewed is a day that is over, and stands on the file. The last day
 * of a batch is a day of the stock and not of the law. The alert about a product's papers counts down to
 * what runs out by itself, so nobody is told of it from here a second time.
 */
final class ProductDates implements DatedRecords
{
    /** The days each has, by the column that says them. */
    private const DAYS = [
        'document' => [ProductComplianceRecord::class, ['effective_from' => 'begins', 'expires_on' => 'runs_out']],
        'safety_document' => [ProductSafetyDocument::class, ['review_due_on' => 'review_by']],
        'site_certificate' => [ProductSiteCertificate::class, ['expires_on' => 'runs_out']],
        'party' => [ProductMarketParty::class, ['effective_from' => 'begins', 'effective_to' => 'ends']],
        'classification' => [ProductClassification::class, ['effective_from' => 'begins', 'effective_to' => 'ends']],
        'import_restriction' => [ProductImportRestriction::class, ['effective_from' => 'takes_effect', 'effective_to' => 'ends']],
    ];

    /** Given for a time. Without a last day on record one could run out and nobody would hear. */
    private const LICENCES = [
        'document' => [ProductComplianceRecord::class, ProductComplianceVocabulary::HEALTH_LICENCE],
        'site_certificate' => [ProductSiteCertificate::class, ProductComplianceVocabulary::FACTORY_LICENCE],
    ];

    public function kind(): string
    {
        return 'product';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach (self::DAYS as $part => [$class, $days]) {
            $standing = self::standing($this->onRecord($span, $class));

            foreach ($days as $column => $moment) {
                $found = $span->on($span->withSettled ? $this->onRecord($span, $class) : $standing->clone(), $column)
                    ->orderBy($column)->orderBy('id')->get();
                $open = $span->withSettled ? $standing->clone()->whereKey($found->modelKeys())->pluck('id')->flip() : null;
                $sure = self::howSure($found);

                foreach ($found as $paper) {
                    yield $this->entry(
                        $paper, $part, $moment, $paper->{$column}->toDateString(), $sure($paper),
                        settled: $open !== null && ! $open->has($paper->getKey()),
                    );
                }
            }
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        foreach (self::LICENCES as $part => [$class, $kind]) {
            $held = self::standing($this->onRecord($span, $class))->where('kind', $kind)->whereNull('expires_on')->orderBy('id')->get();

            foreach ($held as $licence) {
                yield $this->entry($licence, $part, 'runs_out', null, [DateStanding::NOT_WORKED_OUT, 'no_last_day_is_on_record']);
            }
        }
    }

    /**
     * A paper is read through its file, which says whose it is. One for a site is on no file.
     *
     * @param  class-string<Model>  $class
     * @return Builder<Model>
     */
    private function onRecord(CalendarSpan $span, string $class): Builder
    {
        $papers = $span->ofTheEntity($class::query());

        return match ($class) {
            ProductSiteCertificate::class => $papers,
            // What was asked for and not given holds from no day, whatever somebody wrote on it.
            ProductComplianceRecord::class => self::onItsFile($papers)->whereIn('status', [
                ProductComplianceVocabulary::APPROVED, ProductComplianceVocabulary::EXPIRED, ProductComplianceVocabulary::WITHDRAWN,
            ]),
            // Recorded by mistake, so it never was one.
            ProductClassification::class => self::onItsFile($papers)->whereNull('set_aside_at'),
            default => self::onItsFile($papers),
        };
    }

    /**
     * Those that nothing has taken over from.
     *
     * @param  Builder<Model>  $papers
     * @return Builder<Model>
     */
    private static function standing(Builder $papers): Builder
    {
        return match ($papers->getModel()::class) {
            ProductComplianceRecord::class => $papers->decidedInFavour()->notRenewed(BusinessTime::today()),
            ProductSiteCertificate::class => $papers->whereNull('withdrawn_on')->notRenewed(BusinessTime::today()),
            ProductMarketParty::class => $papers->notRenewed(BusinessTime::today()),
            ProductSafetyDocument::class => $papers->whereNull('superseded_by_id'),
            ProductClassification::class => $papers->whereNull('ended_by_id'),
            default => $papers,
        };
    }

    /**
     * @param  Builder<Model>  $papers
     * @return Builder<Model>
     */
    private static function onItsFile(Builder $papers): Builder
    {
        return $papers->whereHas('profile')->with(['profile.product:id,name', 'profile.jurisdiction:id,name,name_ar']);
    }

    /**
     * A person typed each of these days. A rule behind one can make it less certain, and never more.
     *
     * @param  Collection<int, Model>  $papers
     * @return Closure(Model): array{0: string, 1: string}
     */
    private static function howSure(Collection $papers): Closure
    {
        $typed = DateStanding::underARule(null);
        $rules = RuleProvenance::of($papers->whereInstanceOf(ProductImportRestriction::class)->pluck('legal_rule_version_id'));

        return static function (Model $paper) use ($typed, $rules): array {
            $said = $paper instanceof ProductImportRestriction
                ? DateStanding::underARule($rules[(int) $paper->legal_rule_version_id] ?? null)
                : $typed;

            return $said[0] === DateStanding::UNCERTAIN ? $said : $typed;
        };
    }

    /** @param  array{0: string, 1: string}  $standing  how sure the day is, and why */
    private function entry(Model $paper, string $part, string $moment, ?string $on, array $standing, bool $settled = false): CalendarEntry
    {
        $file = $paper instanceof ProductSiteCertificate ? null : $paper->profile;

        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $paper->getKey(),
            moment: $moment,
            on: $on,
            standing: $standing[0],
            because: $standing[1],
            title: PaperName::of($paper, $file?->called()),
            legalEntityId: (int) $paper->legal_entity_id,
            companyId: (int) ($file ?? $paper)->company_id,
            jurisdictionId: $file === null ? null : (int) $file->jurisdiction_id,
            link: RecordPage::about($paper),
            ruleVersionId: $paper instanceof ProductImportRestriction ? (int) $paper->legal_rule_version_id : null,
            settled: $settled,
            part: $part,
        );
    }
}
