<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Models\Notification;
use App\Models\User;

/**
 * One way a notice can reach a person.
 *
 * The inbox is one of them, and the only one that cannot be missing. Everything else depends on a
 * credential the owner has or has not installed, so each channel answers for itself whether it can
 * carry anything today and, when it cannot, why, in both languages. A channel that is offered and
 * quietly drops what it is given is the failure this contract exists to rule out.
 */
interface Channel
{
    /** The word a rule stores: one of {@see Channels::ALL}. */
    public function key(): string;

    /** The transport behind it, as a delivery records it. */
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Why it cannot carry anything, or null when it can.
     *
     * @return array{en: string, ar: string}|null
     */
    public function unavailableBecause(): ?array;

    /** Whether there is somewhere to send this notice to for this person: an address, or a device of theirs. */
    public function hasAnAddressFor(Notification $notification, User $recipient): bool;

    /**
     * Try to deliver, once per address the person has on this channel.
     *
     * What travels is the sentence that belongs to the notice's *type*. The figure, the party and
     * the title stay behind the sign-in, whichever channel carries the notice.
     *
     * @return list<DeliveryAttempt>
     */
    public function send(Notification $notification, User $recipient): array;
}
