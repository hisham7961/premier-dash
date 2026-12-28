<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Domain\Workforce\Skills\Library\Everyday;
use App\Domain\Workforce\Skills\Library\Finance;
use App\Domain\Workforce\Skills\Library\Law;
use App\Domain\Workforce\Skills\Library\Strategy;
use App\Domain\Workforce\Skills\Library\Trade;
use LogicException;

/** Every skill there is, by key. It is written in code: nobody adds one by a page, a text or an answer. */
final class SkillLibrary implements SkillCatalogue
{
    public const SHELVES = ['finance' => Finance::class, 'trade' => Trade::class, 'law' => Law::class, 'strategy' => Strategy::class, 'connected' => Connected::class, 'work' => Everyday::class];

    /** @var array<string, Ability>|null */
    private ?array $all = null;

    /** @var array<string, string> the shelf of each, by the key of the skill */
    private array $shelves = [];

    /** @return array<string, Ability> */
    public function all(): array
    {
        if ($this->all === null) {
            $this->all = [];

            foreach (self::SHELVES as $shelf => $class) {
                foreach ($class::skills() as $one) {
                    $key = $one->definition()->key;
                    isset($this->all[$key]) && throw new LogicException("Two skills are called {$key}.");
                    $this->all[$key] = $one;
                    $this->shelves[$key] = $shelf;
                }
            }
        }

        return $this->all;
    }

    /** @return Ability|null */
    public function get(string $key): ?Skill
    {
        return $this->all()[$key] ?? null;
    }

    public function shelfOf(string $key): string
    {
        $this->all();

        return $this->shelves[$key];
    }
}
