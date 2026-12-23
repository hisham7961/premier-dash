<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;
use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use Closure;

/**
 * Whether somebody could open what they name as proof of something: a paper of the archive, or a letter.
 *
 * Nobody shows something with what they could not open themselves. Whoever asks refuses it in the words
 * for what is not there, so that trying one number after another tells nobody what there is.
 */
final readonly class NamedAsProof
{
    /** A number nobody has. Every form takes it for a number, so it is the register that answers. */
    public const NOBODY_HAS_IT = PHP_INT_MAX;

    /** What a field is called that holds the number of a paper or of a letter, or a list of them. */
    public const FIELD = '/(?:^|_)(document|correspondence)_ids?$/D';

    /** More than any form takes. What is named beyond it is not looked for, and so is not there. */
    private const MOST = 1000;

    public function __construct(
        private LegalDocumentView $papers,
        private CorrespondenceSearch $letters,
        private CompanyContext $companies,
    ) {}

    /** True where no paper is named, which is for the register to ask for. */
    public function opensPaper(mixed $id): bool
    {
        return $id === null || $this->papers->opens((int) $id);
    }

    /** True where no letter is named. */
    public function opensLetter(mixed $id): bool
    {
        return $id === null || $this->openedLetters([(int) $id]) !== [];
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

        $asked = array_map(static fn (array $numbers): array => array_slice(array_keys($numbers), 0, self::MOST), $named);
        $open = [
            'document' => array_flip($asked['document'] === [] ? [] : $this->papers->opened($asked['document'])),
            'correspondence' => array_flip($asked['correspondence'] === [] ? [] : $this->openedLetters($asked['correspondence'])),
        ];

        return self::eachNumber($sent, $besides, static fn (string $kind, mixed $value): mixed => isset($open[$kind][(int) $value]) ? $value : self::NOBODY_HAS_IT);
    }

    /**
     * @param  list<int>  $letters
     * @return list<int>
     */
    private function openedLetters(array $letters): array
    {
        return array_map(intval(...), $this->letters->reached(null, $this->companies->grantedIds())
            ->whereKey($letters)->select('legal_correspondence.id')->pluck('id')->all());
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
