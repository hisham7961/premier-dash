<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Strategy\Said;

/** Something finished, as the sentences and names a text may be written from. Nothing else may stand in the text. */
final readonly class ToWord
{
    /**
     * @param  int  $companyId  the legal person it is about
     * @param  string  $kind  one word for what it is, such as `plan`, and what its text is for in `strategy_cso.words`
     * @param  list<Said|array<string, mixed>|string>  $sentences  every one of them already checked, with its figures and dates
     * @param  list<string>  $names  people, companies and products that stand in them
     * @param  list<Said|array<string, mixed>|string>  $mayNameOthers  those of the sentences in which somebody may stand whom `names` does not hold: where names have to be replaced, they are left out
     * @param  string  $runKey  the same for the same record, so that what it cost stands under it
     */
    public function __construct(public int $companyId, public string $kind, public array $sentences, public array $names, public string $runKey, public array $mayNameOthers = []) {}

    /** @return list<string> the sentences in one language, as a model is given them */
    public function inWords(string $language, bool $isMasked = false): array
    {
        $sentences = $isMasked ? array_filter($this->sentences, fn (mixed $one): bool => ! in_array($one, $this->mayNameOthers, true)) : $this->sentences;

        return array_values(array_filter(array_map(static fn (mixed $one): string => match (true) {
            $one instanceof Said => $one->withItsDaysAsKept($language),
            is_array($one) && isset($one['key']) => Said::fromKept($one)->withItsDaysAsKept($language),
            is_array($one) => (string) ($one[$language] ?? $one['en'] ?? ''),
            default => (string) $one,
        }, $sentences), static fn (string $one): bool => trim($one) !== ''));
    }
}
