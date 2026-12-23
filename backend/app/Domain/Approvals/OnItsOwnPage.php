<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

/**
 * What is asked and answered on a page of its own, and stands in no list of approvals.
 *
 * The lists are read by everybody the legal centre is open to, by its reports and by its assistant.
 * That somebody lost the way into their account is for the few who may let them back in, and for them
 * it is on the page of that recovery. So such a request is left out of every query about approvals,
 * and only the code that keeps the record it belongs to finds it, for as long as it asks for it here.
 */
final class OnItsOwnPage
{
    /** @var list<string> */
    private array $open = [];

    /** @return list<string> the operations that no query about approvals brings up now */
    public function hidden(): array
    {
        return array_values(array_diff(ApprovalOperation::ON_THEIR_OWN_PAGE, $this->open));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    public function while(string $operation, callable $do): mixed
    {
        $before = $this->open;
        $this->open[] = $operation;

        try {
            return $do();
        } finally {
            $this->open = $before;
        }
    }
}
