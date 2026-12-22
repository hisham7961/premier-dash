<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;

/**
 * What came of one question: settled, not settled, or for a person to settle.
 *
 * Anything but settled names its reasons and who has to act on them, because an open question that
 * says neither is read as a clean one.
 */
final readonly class Decision
{
    /**
     * @param  array<string, mixed>  $result  what the answer consists of, as keys and never as sentences
     * @param  list<array{key: string, names?: list<string>}>  $reasons
     */
    private function __construct(
        public string $status,
        public ?string $outcome,
        public ?int $jurisdictionId,
        public array $result,
        public array $reasons,
        public ?string $reviewer,
    ) {}

    /** @param  array<string, mixed>  $result */
    public static function settled(string $outcome, ?int $jurisdictionId = null, array $result = []): self
    {
        return new self(CrossBorderVocabulary::DETERMINED, $outcome, $jurisdictionId, $result, [], null);
    }

    /**
     * Something is missing. No country and no figure is given beside it, so nobody can read one.
     *
     * @param  list<array{key: string, names?: list<string>}>  $reasons
     * @param  array<string, mixed>  $result
     */
    public static function open(array $reasons, array $result = [], ?int $jurisdictionId = null, string $reviewer = Permissions::LEGAL_MANAGE_OBLIGATIONS): self
    {
        return new self(CrossBorderVocabulary::UNDETERMINED, null, $jurisdictionId, $result, $reasons, $reviewer);
    }

    /**
     * What is recorded does not decide it, and somebody with the standing to has to.
     *
     * @param  list<array{key: string, names?: list<string>}>  $reasons
     * @param  array<string, mixed>  $result
     */
    public static function forReview(array $reasons, ?string $outcome = null, ?int $jurisdictionId = null, array $result = [], string $reviewer = Permissions::LEGAL_APPROVE_ACTIONS): self
    {
        return new self(CrossBorderVocabulary::REVIEW_REQUIRED, $outcome, $jurisdictionId, $result, $reasons, $reviewer);
    }

    /** @return array<string, mixed> what is stored beside the status */
    public function stored(): array
    {
        return [...$this->result, 'reasons' => $this->reasons];
    }

    public function isSettled(): bool
    {
        return $this->status === CrossBorderVocabulary::DETERMINED;
    }
}
