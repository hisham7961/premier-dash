<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

/**
 * How an administrator made sure whom they are letting in, and why they are doing it.
 *
 * Every channel is one the administrator chose: they meet the person, they see them, or they call them
 * on a number already known here. A message, an e-mail and a call that comes in are not on the list,
 * because whoever took the account over can send each of them.
 */
final readonly class IdentityCheck
{
    /** Somebody who knows them saw or heard that it was them. */
    public const RECOGNISED = 'recognised';

    public const DOCUMENT = 'identity_document';

    /** They answered what only they would know here. */
    public const ANSWERS = 'known_answers';

    public const MANAGER = 'manager_confirmed';

    public const METHODS = [self::RECOGNISED, self::DOCUMENT, self::ANSWERS, self::MANAGER];

    public const IN_PERSON = 'in_person';

    public const VIDEO = 'video_call';

    /** Called by the administrator, on the number already on record. */
    public const NUMBER = 'known_number';

    public const CHANNELS = [self::IN_PERSON, self::VIDEO, self::NUMBER];

    /** The least and the most somebody writes about what they checked, and about why. */
    public const LEAST_WORDS = 10;

    public const MOST_WORDS = 1000;

    public function __construct(
        public string $method,
        public string $channel,
        public string $checked,
        public string $reason,
    ) {}

    /** A document is something one sees, and nobody sees one over the telephone. */
    public function couldBeDone(): bool
    {
        return ! ($this->method === self::DOCUMENT && $this->channel === self::NUMBER);
    }
}
