<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use InvalidArgumentException;

/**
 * A kind of work another module gives out, with what its holder needs.
 *
 * It goes by the name of its module and its own, `strategy.review` for instance, which keeps it from the
 * kinds of legal work and is what the table lets in besides them.
 */
final readonly class TaskKind
{
    /**
     * @param  string  $permission  what its holder needs, and whoever reads its words
     * @param  string  $givenWith  what giving it to somebody and changing it takes
     * @param  bool  $severalAtOnce  whether one record may have several of it to do at the same time
     * @param  bool  $namesSomebody  whether it is only ever opened for somebody
     * @param  bool  $closesOnEvidence  whether it is done only once somebody says what was done or files what shows it
     * @param  bool  $opensAgain  whether the same piece of work may be taken up again after it was finished
     */
    public function __construct(
        public string $key,
        public string $en,
        public string $ar,
        public string $permission,
        public string $givenWith,
        public bool $severalAtOnce = false,
        public bool $namesSomebody = false,
        public bool $closesOnEvidence = false,
        public bool $opensAgain = false,
    ) {
        if (preg_match('/^[a-z]+(\.[a-z_]+)+$/', $key) !== 1 || strlen($key) > 48) {
            throw new InvalidArgumentException("'{$key}' is no name for a kind of work: its module, a dot and its own name.");
        }
    }
}
