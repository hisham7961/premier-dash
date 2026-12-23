<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use App\Models\Concerns\CanBeNamedAsProof;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether somebody may name a paper of the archive or a letter as proof of something, asked of what they
 * sent. Which one they may is said in {@see CanBeNamedAsProof}, for the registers as well.
 *
 * Whoever asks refuses it in the words for what is not there, so that trying one number after another tells
 * nobody what there is.
 */
final readonly class NamedAsProof
{
    /** A number nobody has. Every form takes it for a number, so it is the register that answers. */
    public const NOBODY_HAS_IT = PHP_INT_MAX;

    /** What a field is called that holds the number of a paper or of a letter, or a list of them. */
    public const FIELD = '/(?:^|_)(document|correspondence)_ids?$/D';

    /** More than any form takes. What is named beyond it is not looked for, and so is not there. */
    private const MOST = 1000;

    /** True where no paper is named, which is for the register to ask for. */
    public function opensPaper(mixed $id): bool
    {
        return $id === null || self::among(LegalDocument::query(), [(int) $id]) !== [];
    }

    /** True where no letter is named. */
    public function opensLetter(mixed $id): bool
    {
        return $id === null || self::among(LegalCorrespondence::query(), [(int) $id]) !== [];
    }

    /**
     * What somebody sent, with the number of each paper and letter they could not open turned into one
     * that nobody has ({@see ProofIsOpenToWhoeverNamesIt}).
     *
     * @param  array<array-key, mixed>  $sent
     * @param  list<string>  $besides  fields of this form that are called alike and hold the number of something else
     * @return array<array-key, mixed>
     */
    public function read(array $sent, array $besides = []): array
    {
        $named = ['document' => [], 'correspondence' => []];

        self::eachNumber($sent, $besides, static function (string $kind, mixed $value) use (&$named): mixed {
            $named[$kind][(int) $value] = true;

            return $value;
        });

        if ($named['document'] === [] && $named['correspondence'] === []) {
            return $sent;
        }

        $open = [
            'document' => self::among(LegalDocument::query(), array_keys($named['document'])),
            'correspondence' => self::among(LegalCorrespondence::query(), array_keys($named['correspondence'])),
        ];

        return self::eachNumber($sent, $besides, static fn (string $kind, mixed $value): mixed => isset($open[$kind][(int) $value]) ? $value : self::NOBODY_HAS_IT);
    }

    /**
     * Of these numbers, the ones they may name.
     *
     * @param  Builder<LegalDocument>|Builder<LegalCorrespondence>  $register
     * @param  list<int>  $numbers
     * @return array<int, int>
     */
    private static function among(Builder $register, array $numbers): array
    {
        return $numbers === [] ? [] : array_flip($register->openToWhoeverAsks()
            ->whereKey(array_slice($numbers, 0, self::MOST))->pluck($register->qualifyColumn('id'))->map(intval(...))->all());
    }

    /**
     * The same array with each number of a paper or a letter read by what is given.
     *
     * Whatever a door could make a number of counts as one. What is none is for the form to refuse.
     *
     * @param  array<array-key, mixed>  $sent
     * @param  list<string>  $besides
     * @param  Closure(string, mixed): mixed  $read  which of the two it is, and what was sent
     * @return array<array-key, mixed>
     */
    private static function eachNumber(array $sent, array $besides, Closure $read, string $field = ''): array
    {
        foreach ($sent as $key => $value) {
            // One of a list is called by the field the list stands in.
            $name = is_int($key) ? $field : $key;

            $sent[$key] = match (true) {
                is_array($value) => self::eachNumber($value, $besides, $read, $name),
                ! is_scalar($value), (int) $value === 0, in_array($name, $besides, true) => $value,
                preg_match(self::FIELD, $name, $of) === 1 => $read($of[1], $value),
                default => $value,
            };
        }

        return $sent;
    }
}
