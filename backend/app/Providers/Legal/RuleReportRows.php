<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Reporting\Definition\RuleReports;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Http\Request;
use WeakMap;

/**
 * The rule-based reports as rows, one company's working after another's, and after its own country's one
 * for each place abroad where it is registered for that tax. The companies on Odoo come first, and after
 * them each legal entity in scope that is not there and brought in entries of its own.
 *
 * Asked three things of one report: whether it can be answered, its rows, and what its file has to
 * name. The working is kept for the length of the request so that all three speak of the same one.
 */
final readonly class RuleReportRows implements RuleReports
{
    private const BLANK = [
        'place' => null, 'place_ar' => null, 'base' => null, 'rate' => null, 'amount' => null,
        'currency' => null, 'rule' => null, 'rule_ar' => null, 'rule_version' => null,
    ];

    /** @var WeakMap<Request, array<string, non-empty-list<TaxComputation>>> */
    private WeakMap $worked;

    public function __construct(
        private RuleWorkings $workings,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
    ) {
        $this->worked = new WeakMap;
    }

    public function answers(string $report): bool
    {
        return in_array($report, self::ALL, true);
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        $why = [];

        foreach ($this->books() as $book) {
            $worked = $this->worked($report, $book, $from, $to);

            // One place that can be answered is an answer, and the others say in it why they are not.
            if (array_filter($worked, static fn (TaxComputation $one): bool => $one->refused === null) !== []) {
                return null;
            }

            $why[$worked[0]->refused['key']][] = [$book->displayName(), $worked[0]->refused];
        }

        $none = EntityBooks::whyThereAreNone();

        return NoCompanyAnswers::because($why === [] ? ['no_books' => [['', ['en' => (string) $none->detail, 'ar' => (string) $none->detailAr]]]] : $why);
    }

    /** @return list<Company|LegalEntity> every set of books in scope, each worked out by itself */
    private function books(): array
    {
        $own = LegalEntity::query()->registered()->withoutAnOdooCompany()->whereKey($this->entities->ids())->orderBy('name')->orderBy('id')->get()
            ->filter(static fn (LegalEntity $entity): bool => OwnBooks::areKept($entity));

        return [...$this->companies->companies()->all(), ...$own->all()];
    }

    public function rows(string $report, string $from, string $to): array
    {
        $rows = [];

        foreach ($this->books() as $book) {
            foreach ($this->worked($report, $book, $from, $to) as $worked) {
                $rows = [...$rows, ...$this->ofOneBook($book, $worked)];
            }
        }

        return $rows;
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        $entities = [];
        $versions = [];

        foreach ($this->books() as $book) {
            foreach ($this->worked($report, $book, $from, $to) as $worked) {
                $versions = [...$versions, ...$worked->ruleVersionIds()];
            }

            $entity = $book instanceof LegalEntity ? $book : EntityBooks::entityOf($book);

            if ($entity instanceof LegalEntity) {
                $entities[(int) $entity->id] = (string) ($arabic ? ($entity->name_ar ?? $entity->name) : $entity->name);
            }
        }

        return [
            'entity' => $entities === [] ? null : implode($arabic ? '، ' : ', ', $entities),
            'rules' => PackVersions::named(PackVersions::behind(array_values(array_unique($versions)))),
            'legal_entity_ids' => array_keys($entities),
            'relies_on' => [],
        ];
    }

    /** @return non-empty-list<TaxComputation> its own country's first */
    private function worked(string $report, Company|LegalEntity $book, string $from, string $to): array
    {
        $which = implode('|', [$report, Book::of($book)->key(), $from, $to]);
        $kept = $this->worked[request()] ?? [];
        $kept[$which] ??= [
            $this->workings->of($report, $book, $from, $to),
            ...$this->workings->abroad($report, $book, $from, $to),
        ];
        $this->worked[request()] = $kept;

        return $kept[$which];
    }

    /** @return list<array<string, mixed>> what opens the part about a place abroad */
    private static function opening(Company|LegalEntity $book, TaxComputation $worked): array
    {
        return $worked->place === null ? [] : [[
            ...self::BLANK,
            ...self::whose($book),
            'level' => TaxComputationLine::HEADING,
            'line' => 'Registered in '.$worked->place['name'],
            'line_ar' => 'التسجيل في '.$worked->place['name_ar'],
            'place' => $worked->place['name'],
            'place_ar' => $worked->place['name_ar'],
            'note' => 'Worked out by its own rules from the documents that fall under it, and added to no other place.',
            'note_ar' => 'محتسَب بقواعده من المستندات التي تخضع له، ولا يُضاف إلى أي مكان آخر.',
        ]];
    }

    /** @return array{company: string, company_ar: string} */
    private static function whose(Company|LegalEntity $book): array
    {
        return ['company' => $book->displayName(), 'company_ar' => $book->displayName('ar')];
    }

    /** @return list<array<string, mixed>> */
    private function ofOneBook(Company|LegalEntity $book, TaxComputation $worked): array
    {
        $said = $worked->refused ?? $worked->notApplicable;

        if ($said !== null) {
            return [...self::opening($book, $worked), [
                ...self::BLANK,
                ...self::whose($book),
                'level' => TaxComputationLine::HEADING,
                'line' => $worked->refused === null ? 'Not applicable' : 'Not available for this period',
                'line_ar' => $worked->refused === null ? 'لا ينطبق' : 'غير متاح لهذه الفترة',
                'note' => $said['en'],
                'note_ar' => $said['ar'],
            ]];
        }

        $titles = LegalRuleVersion::query()->with('rule')->whereKey($worked->ruleVersionIds())->get()
            ->mapWithKeys(static fn (LegalRuleVersion $version): array => [(int) $version->id => $version->rule]);

        return [...self::opening($book, $worked), ...array_map(static function (TaxComputationLine $line) use ($book, $worked, $titles): array {
            $rule = $line->ruleVersionId === null ? null : $titles->get($line->ruleVersionId);
            $because = $line->amount !== null && ! $line->amount->isAvailable() ? Unavailable::because($line->amount) : null;
            // Its amount, rate and rule stand in columns of their own.
            [$how, $howAr] = $line->beyondItsFigures();

            return [
                ...self::whose($book),
                'level' => $line->level,
                'line' => $line->label,
                'line_ar' => $line->labelAr,
                'place' => $line->place ?? $worked->place['name'] ?? null,
                'place_ar' => $line->placeAr ?? $worked->place['name_ar'] ?? null,
                'base' => $line->base?->decimal(),
                'rate' => $line->rate,
                'amount' => $line->amount?->decimal(),
                // A place may tax in a currency that is not the one the books are kept in.
                'currency' => $line->amount === null && $line->base === null
                    ? null : (($line->amount?->money() ?? $line->base?->money())->currency ?? $worked->currency),
                'rule' => $rule?->title ?? $line->ruleKey,
                'rule_ar' => $rule?->title_ar ?? $rule?->title ?? $line->ruleKey,
                'rule_version' => $line->ruleVersionId,
                // Why there is no figure, or how there is one.
                'note' => $because['en'] ?? $how,
                'note_ar' => $because['ar'] ?? $howAr,
            ];
        }, $worked->lines)];
    }
}
