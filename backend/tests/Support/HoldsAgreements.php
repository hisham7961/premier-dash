<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Agreements between the two entities of {@see HoldsTwoEntities}: their terms, their papers, and an
 * invented rate of tax for the country that pays.
 */
trait HoldsAgreements
{
    use HoldsTwoEntities;

    /** The first entity's register row about the second. */
    private int $party;

    private function startWithAgreements(): void
    {
        $this->startWithTwoEntities();
        $this->party = $this->nameEachOther();
    }

    private function agreements(string $path = ''): string
    {
        return "entities/{$this->entity->id}/arrangements".($path === '' ? '' : '/'.$path);
    }

    /** @param  array<string, mixed>  $terms */
    private function agree(string $kind, array $terms = [], ?User $as = null): int
    {
        return (int) $this->ask($as ?? $this->both, 'POST', $this->agreements(), $this->termsOf($kind, $terms))->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    private function termsOf(string $kind, array $terms = []): array
    {
        return [
            'kind' => $kind,
            'related_party_id' => $this->party,
            // We borrow, we are served, we use somebody's name. A dividend is ours to pay.
            'our_side' => $kind === CrossBorderVocabulary::DIVIDEND ? CrossBorderVocabulary::PROVIDER : CrossBorderVocabulary::RECEIVER,
            'title' => 'A synthetic agreement',
            'currency_code' => 'KWD',
            'effective_from' => '2026-01-01',
            ...match ($kind) {
                CrossBorderVocabulary::LOAN => ['principal' => '100000', 'annual_rate_percent' => '5', 'day_count' => 'actual_365', 'drawn_on' => '2026-01-01'],
                CrossBorderVocabulary::SHARED_EXPENSE => ['allocation_basis' => 'headcount'],
                CrossBorderVocabulary::DIVIDEND => ['declared_on' => '2026-05-01', 'payable_on' => '2026-06-01', 'gross_amount' => '10000'],
                default => ['price_basis' => 'share_of_revenue', 'price_rate_percent' => '5', 'covers' => 'What it is paid for.'],
            },
            ...$terms,
        ];
    }

    /** @param  array<string, mixed>  $more */
    private function enter(int $agreement, string $kind, string $on, string $amount, array $more = []): void
    {
        $this->ask($this->both, 'POST', $this->agreements("{$agreement}/entries"), [
            'kind' => $kind, 'entry_on' => $on, 'amount' => $amount, ...$more,
        ])->assertCreated();
    }

    /** A document in an entity's file. */
    private function paperOf(LegalEntity $entity, string $title = 'A signed paper', string $classification = DocumentCategory::CONTRACT): int
    {
        return (int) LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'classification' => $classification, 'title' => $title, 'title_ar' => 'مستند موقَّع',
            'reference' => 'SYN-REF-1', 'state' => LegalDocument::ACTIVE, 'issued_on' => '2026-01-01',
        ])->id;
    }

    /** @return array<string, mixed> the agreement after a paper was attached to it */
    private function attach(int $agreement, string $purpose, int $id, string $what = 'document', string $side = 'ours'): array
    {
        return $this->ask($this->both, 'POST', $this->agreements("{$agreement}/evidence"), [
            'purpose' => $purpose, 'side' => $side, 'what' => $what, 'id' => $id,
        ])->assertCreated()->json('data');
    }

    /**
     * An invented withholding rate of the country the first entity is in, which is the one that pays.
     *
     * @param  array<string, mixed>  $more  the named arguments of `approvedRule`
     */
    private function withholdingRule(string $rate, array $more = []): int
    {
        static $sequence = 0;
        $sequence++;

        $id = (int) $this->approvedRule($this->here, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => 'withholding'], ...[
            'key' => 'fixture.withholding_'.$sequence, 'packCode' => 'FIX.withholding_'.$sequence, 'topic' => 'withholding_tax', ...$more,
        ])->id;

        app(LegalEntityContext::class)->resolve($this->both);

        return $id;
    }

    /** What is withheld from a payment under an agreement. */
    private function withheld(int $agreement, ?string $gross = '1000', string $on = '2026-06-01', array $more = [], ?User $as = null): array
    {
        return $this->ask($as ?? $this->both, 'POST', $this->agreements("{$agreement}/withholding"), [
            'paid_on' => $on, ...($gross === null ? [] : ['gross' => $gross]), ...$more,
        ])->assertOk()->json('data');
    }

    /** Record something about the other side, checked against a paper or only said. */
    private function known(string $kind, bool $isChecked = true, array $more = []): int
    {
        $path = $this->registerOf($this->entity, "{$this->party}/facts");
        $facts = $this->ask($this->both, 'POST', $path, [
            'kind' => $kind, 'effective_from' => '2026-01-01',
            ...($kind === CrossBorderVocabulary::TAX_RESIDENCY ? ['country_code' => 'AE'] : ['holds' => true]), ...$more,
        ])->assertCreated()->json('data.facts');
        $id = (int) collect($facts)->where('kind', $kind)->max('id');

        if ($isChecked) {
            $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$this->party}/facts/{$id}/confirmation"), [
                'checked_against' => 'A certificate on file.',
            ])->assertOk();
        }

        return $id;
    }

    /** Somebody who drafts treaties and somebody else who puts them in force. */
    private function treatyClerk(): User
    {
        return $this->ruleCurator();
    }

    /**
     * A treaty between the two countries, in force.
     *
     * @param  list<array<string, mixed>>  $rates
     * @return array{treaty: int, version: int}
     */
    private function treatyInForce(array $rates, string $from = '2020-01-01', array $more = []): array
    {
        static $sequence = 0;
        $sequence++;

        $treaty = (int) $this->ask($this->treatyClerk(), 'POST', 'treaties', [
            'code' => 'FIX-'.$sequence, 'title' => 'A synthetic treaty', 'title_ar' => 'معاهدة اختبارية',
            'jurisdiction_ids' => [$this->here->id, $this->there->id],
        ])->assertCreated()->json('data.id');

        return ['treaty' => $treaty, 'version' => $this->versionInForce($treaty, $rates, $from, $more)];
    }

    /** @param  list<array<string, mixed>>  $rates */
    private function versionInForce(int $treaty, array $rates, string $from = '2020-01-01', array $more = []): int
    {
        $version = $this->versionDrafted($treaty, $rates, $from, $more);
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/verification")->assertOk();
        $asked = $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/activation-request")->assertStatus(202)->json('data');
        $this->decided($asked['approval_id'], $this->ruleApprover());
        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$version}/activation", ['approval_id' => $asked['approval_id']])
            ->assertOk()->assertJsonPath('data.state', 'active');

        return $version;
    }

    /** @param  list<array<string, mixed>>  $rates */
    private function versionDrafted(int $treaty, array $rates, string $from = '2020-01-01', array $more = []): int
    {
        static $sequence = 0;
        $sequence++;

        return (int) $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions", [
            'version_label' => 'v'.$sequence, 'effective_from' => $from, 'legal_source_version_id' => $this->acceptedSourceText()->id,
            'rates' => $rates, ...$more,
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> every table the books are kept in, as they stand */
    private function books(): array
    {
        $books = [];

        foreach (['invoices', 'invoice_items', 'payments', 'partners', 'products', 'companies', 'accounting_entry_lines'] as $table) {
            $books[$table] = DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
        }

        return $books;
    }
}
