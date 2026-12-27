<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use RuntimeException;

/**
 * Why nothing usable came back. The word decides what happens next; no address, header or body of the provider is in it.
 */
final class Refused extends RuntimeException
{
    /** The right ended or was taken back. */
    public const AUTHORITY_ENDED = 'authority_ended';

    /** The right does not reach this far. */
    public const NOT_ALLOWED = 'not_allowed';

    /** Too much was asked in a short time; `againAfter` says when to come back. */
    public const TOO_FAST = 'too_fast';

    /** The provider has it no more. */
    public const GONE = 'gone';

    /** The question was not understood: the manifest and the provider no longer agree. */
    public const BAD_QUESTION = 'bad_question';

    /** The provider is at fault or silent. */
    public const THEIR_FAULT = 'their_fault';

    /** A redirect, a sign-in page, another kind of content, a body cut off or of another shape. */
    public const NOT_AN_ANSWER = 'not_an_answer';

    /** An answer that says success and carries an error. */
    public const ERROR_INSIDE = 'error_inside';

    /** Another right took the place of the one it was asked with, so what was said of that one says nothing of the account. */
    public const RIGHT_REPLACED = 'right_replaced';

    /** Not asked at all: a stop, a pause, a host that is not approved, a limit or a budget. */
    public const NOT_ASKED = 'not_asked';

    /**
     * With which right it was asked: the numbers of its rows, and never what stands in them. Null where nobody knows.
     *
     * @var list<int>|null
     */
    public ?array $right = null;

    public function __construct(public readonly string $why, public readonly ?string $detail = null, public readonly ?int $status = null, public readonly ?int $againAfter = null)
    {
        parent::__construct($detail === null ? $why : "{$why}: {$detail}");
    }

    /**
     * Whether it may have been this one time only: a page for people or half an answer, as a provider gives them for a
     * moment. The same thing is asked a few times more before it is believed.
     */
    public static function mayBeAStumble(string $why, ?string $detail): bool
    {
        return $why === self::NOT_AN_ANSWER && in_array($detail, ['page', 'sign_in_page', 'empty', 'cut_off', 'list_moves'], true);
    }

    /** Whether asking the same thing later can help. */
    public function mayPass(): bool
    {
        return in_array($this->why, [self::TOO_FAST, self::THEIR_FAULT, self::RIGHT_REPLACED], true);
    }
}
