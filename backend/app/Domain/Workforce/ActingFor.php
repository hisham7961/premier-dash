<?php

declare(strict_types=1);

namespace App\Domain\Workforce;

use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use LogicException;

/**
 * On whose behalf something is done, in which office, by which employee and for which piece of work. Every engine
 * of the module takes this instead of a user.
 *
 * `ceiling` are the permissions the version of the employee names: it may use what is in this list and what the
 * person holds at that moment, and nothing that is only in one of the two. For a person acting with their own hands
 * it is null. It says who acts and is no proof that they may: `Contracts\Capabilities` is asked for each act, and
 * {@see Offices\OfficeContext::as()} asks for the office anew.
 */
final readonly class ActingFor
{
    /** @param  list<string>|null  $ceiling */
    private function __construct(
        public User $user,
        public WorkforceOffice $office,
        public ?WorkforceDeployment $deployment,
        public ?WorkforceOrder $order,
        public ?array $ceiling,
    ) {}

    /** Somebody with their own hands: gives work, answers, looks something up. */
    public static function person(User $user, WorkforceOffice $office, ?WorkforceOrder $order = null): self
    {
        self::ofTheOffice($office, $order);

        return new self($user, $office, null, $order, null);
    }

    /**
     * An employee, for a piece of work or for the person it talks with.
     *
     * @param  list<string>  $ceiling  the permissions its version names; an empty list lets it read nothing
     */
    public static function employee(WorkforceDeployment $deployment, User $onBehalfOf, WorkforceOffice $office, array $ceiling, ?WorkforceOrder $order = null): self
    {
        self::ofTheOffice($office, $deployment, $order);

        if ($order !== null && $order->on_behalf_of !== (int) $onBehalfOf->id) {
            throw new LogicException('A piece of work is done on behalf of the person it names.');
        }

        return new self($onBehalfOf, $office, $deployment, $order, array_values(array_unique($deployment->allowed($ceiling))));
    }

    /**
     * The same, with the person, the office and the employee as they were read just now. Somebody who was handed over
     * keeps the rights they had when they were read, for as long as the work goes on.
     */
    public function readAnew(User $user, WorkforceOffice $office, ?WorkforceDeployment $deployment = null): self
    {
        if ((int) $user->id !== (int) $this->user->id || (int) $office->id !== (int) $this->office->id || ($deployment !== null && (int) $deployment->id !== (int) $this->deployment?->id)) {
            throw new LogicException('Whoever is read anew is the same one.');
        }

        return new self($user, $office, $deployment ?? $this->deployment, $this->order, $this->ceiling);
    }

    public function isAnEmployee(): bool
    {
        return $this->deployment !== null;
    }

    public function actor(): Actor
    {
        return $this->deployment === null ? Actor::person($this->user) : Actor::employee($this->deployment);
    }

    private static function ofTheOffice(WorkforceOffice $office, WorkforceDeployment|WorkforceOrder|null ...$records): void
    {
        foreach ($records as $record) {
            if ($record !== null && $record->office_id !== (int) $office->id) {
                throw new LogicException('What is done in one office is not done with a record of another.');
            }
        }
    }
}
