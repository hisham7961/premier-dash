<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Legal\Tax\SalesUnderAnotherTax;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Models\Company;
use App\Models\LegalExecutiveStep;

/**
 * The tax adviser: what Odoo recorded, what the approved rules come to, and what is still owed.
 *
 * What was posted and what was worked out stand beside each other under two names and are never one
 * figure. Each set of books has its own, and nothing is added from one to the next.
 */
final readonly class Taxes implements ExecutiveStep
{
    public function __construct(
        private TaxPosition $position,
        private TaxesOwed $owed,
        private OnBehalfOf $behalf,
    ) {}

    public function key(): string
    {
        return 'taxes';
    }

    public function role(): string
    {
        return ExecutiveRoles::TAX_ADVISOR;
    }

    public function task(): string
    {
        return 'tax';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function opens(): array
    {
        return [...TaxDisclosure::RECORDED, ...TaxDisclosure::MODELLED];
    }

    public function take(StepAt $at): StepTold
    {
        $told = new StepTold('tax_position');

        $own = $at->readsOwnBooks();

        // An entry of an entity's own books says no tax, and the position gives that as the reason.
        foreach ($own ? [null] : $at->books as $book) {
            $this->position($at, $told, $book);
        }

        foreach ($this->owed->of($at->entity, $at->from(), $at->until(), $at->by) as $tax) {
            $this->owed($at, $told, $tax);
        }

        return $at->books->isEmpty() && ! $own ? $told->withoutBooks($at) : $told;
    }

    /** @param  Company|null  $book  null for the books an entity keeps itself */
    private function position(StepAt $at, StepTold $told, ?Company $book): void
    {
        $id = $book === null ? null : (int) $book->id;
        $disclosure = TaxDisclosure::visibleTo($at->by);
        $read = fn (): array => $this->position->for($at->entity, $at->from(), $at->to(), $disclosure, $book);
        /** @var array<string, mixed>|null $read */
        $read = $id === null ? $read() : $this->behalf->company($at->by, $id, $read);

        if ($read === null) {
            $told->doubt('books_not_read');

            return;
        }

        $rules = array_filter(array_column($read['basis']['rates_in_force'], 'rule_version_id'));
        $told->restsOn($rules);

        foreach ($read['sales_under_another_tax']['rows'] as $abroad) {
            $told->restsOn(array_column($abroad['rules'], 'rule_version_id'));

            if ($abroad['treatment'] === SalesUnderAnotherTax::UNSETTLED) {
                $told->doubt('sales_taxed_abroad');
            }
        }

        $which = ['tax' => ['en' => TaxDomain::label($read['tax']), 'ar' => TaxDomain::labelAr($read['tax'])]];
        $books = MetricRegistry::version();
        $kept = $book === null ? 'own_books' : 'books';

        foreach (['tax_collected', 'tax_paid', 'tax_net'] as $recorded) {
            $told->figure($recorded, $read['figures'][$recorded], LegalExecutiveStep::MEASURED, $id, $which, $kept, $books);
        }

        $law = StepTold::ofRules($rules);
        $told->figure('tax_estimated', $read['figures']['tax_estimated'], LegalExecutiveStep::ESTIMATED, $id, $which, 'tax_rules', $law);
        $told->figure('estimate_difference', $read['figures']['estimate_difference'], LegalExecutiveStep::ESTIMATED, $id, $which, 'tax_rules', $law);

        foreach (['tax_net', 'tax_estimated'] as $needed) {
            if (! $read['figures'][$needed]->isAvailable()) {
                $told->doubt('figure:'.$needed, ['figure' => $needed]);
            }
        }

        if ($read['basis']['rules_ambiguous'] !== []) {
            $told->found('rules_conflict', $which, StepTold::UNKNOWN, null, $id)->doubt('rules_conflict');
        }

        $difference = $read['figures']['estimate_difference'];

        if ($difference->isAvailable() && $difference->money()?->isZero() === false) {
            $told->found('tax_differs', $which, StepTold::OPEN, null, $id);
        }
    }

    /** @param  array<string, mixed>  $tax */
    private function owed(StepAt $at, StepTold $told, array $tax): void
    {
        $id = $tax['book_id'];
        $about = $tax['duty_id'] === null ? null : ['kind' => 'legal_obligation', 'id' => (int) $tax['duty_id']];
        $with = [
            'tax' => ['en' => (string) $tax['label'], 'ar' => (string) $tax['label_ar']],
            'place' => ['en' => (string) $tax['place'], 'ar' => (string) $tax['place_ar']],
            'from' => $tax['from'], 'to' => $tax['to'], 'on' => $tax['due_on'], 'standing' => $tax['basis'],
        ];

        $told->figure('tax_owed', $tax['outstanding'], $tax['kind'] === TaxRecordKind::ESTIMATED_OBLIGATION ? LegalExecutiveStep::ESTIMATED : LegalExecutiveStep::MEASURED, $id, $with, 'tax_balances', MetricRegistry::version());

        if (! $tax['outstanding']->isAvailable()) {
            $told->doubt('figure:tax_owed', ['figure' => 'tax_owed']);

            // What this person may not see is no tax that nobody knows, and the figure says which it is.
            if ($tax['outstanding']->reason !== Unavailable::NOT_PERMITTED) {
                $told->found('tax_not_known', $with, StepTold::UNKNOWN, $about, $id);
            }
        } elseif ($tax['outstanding']->money()?->isPositive() === true) {
            $told->found($tax['due_on'] !== null && $tax['due_on'] < $at->today->toDateString() ? 'tax_overdue' : 'tax_owed', $with, StepTold::OPEN, $about, $id);
        }
    }
}
