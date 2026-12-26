<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Gates as Contract;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * Asked before a piece of work begins and before its result counts. Every check is kept with what it saw. A result
 * with a material fault is worked over once, and is with a person after that; one that touches a company, a right or
 * an instruction in it is with a person at once.
 */
final readonly class Gates implements Contract
{
    /** What a second go does not mend. */
    private const FOR_A_PERSON = ['is_of_this_office', 'may_be_read_by_its_readers', 'carries_no_instruction'];

    /** The one remark that no work goes past without a person: an amount in words that no check can hold to the figures. */
    public const IN_WORDS = 'an_amount_in_words';

    public function __construct(private Inspection $inspection, private CheckBook $book) {}

    public function before(ActingFor $acting, WorkforceOrder $order): Checked
    {
        $work = $this->inspection->ofWork($acting, $order);
        $found = [];

        foreach (CheckList::before() as $check) {
            $found[] = [$check->key(), $check->severity(), $check->look($work)];
        }

        $this->book->keep('before', $order, null, $found, $work->rule->number);

        return self::told($found, WhoLooks::asResultsSayIt($work->look));
    }

    public function after(int $deliverable): Checked
    {
        // Found in the office in scope and with every right it asks for. Whoever lacks one is told by the check itself.
        $made = WorkforceDeliverable::query()->whateverItNeeds()->find($deliverable);
        $order = $made === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($made->order_id);

        if ($made === null || $order === null) {
            return Checked::notMade('result', 'result_not_found');
        }

        [$found, $result] = $this->look($made, $order, 'after');
        $level = $this->inspection->level($made, $order, $result);
        $takesAReader = array_any($found, static fn (array $one): bool => $one[2]->state === Found::NOTED && $one[2]->why === self::IN_WORDS);
        $checked = self::told($found, WhoLooks::asResultsSayIt($takesAReader ? WhoLooks::stricter($level, 'person') : $level));

        if ($checked->passed) {
            return $checked;
        }

        $faults = array_column(array_filter($checked->checks, static fn (array $one): bool => ! $one['passed']), 'key');

        return new Checked(false, $checked->checks, array_intersect(self::FOR_A_PERSON, $faults) === [] ? 'none' : 'person');
    }

    /**
     * Every check over a result, kept with what it saw.
     *
     * @return array{0: list<array{0: string, 1: Severity, 2: Found}>, 1: Inspected}
     *
     * @throws HeldMeanwhile
     */
    public function look(WorkforceDeliverable $made, WorkforceOrder $order, string $moment): array
    {
        $office = WorkforceOffice::query()->findOrFail($made->office_id);
        $result = $this->inspection->ofResult($made, $order, $office);
        $found = array_map(static fn (Checks\Check $one): array => [$one->key(), $one->severity(), $one->look($result)], CheckList::after());
        $this->book->keep($moment, $order, $made, $found, $result->rule->number);

        return [$found, $result];
    }

    /** @param  list<array{0: string, 1: Severity, 2: Found}>  $found */
    private static function told(array $found, string $review): Checked
    {
        $asked = array_filter($found, static fn (array $one): bool => $one[2]->state !== Found::NOT_APPLICABLE);
        // The heaviest fault first: it is the reason the work is given back with.
        usort($asked, static fn (array $a, array $b): int => [$a[2]->holds(), -$a[1]->weight()] <=> [$b[2]->holds(), -$b[1]->weight()]);

        return new Checked(
            array_all($asked, static fn (array $one): bool => $one[2]->holds()),
            array_map(static fn (array $one): array => ['key' => $one[0], 'passed' => $one[2]->holds(), 'why' => $one[2]->why], $asked), $review,
        );
    }
}
