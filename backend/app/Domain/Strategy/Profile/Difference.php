<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Strategy\Profile\Facts\FactShape;

/** What one state of a profile says otherwise than another. That more evidence was found for the same is no difference. */
final readonly class Difference implements \JsonSerializable
{
    public const ADDED = 'added';

    public const REMOVED = 'removed';

    public const CHANGED = 'changed';

    public function __construct(public string $section, public string $what, public ?Statement $before, public ?Statement $after) {}

    /**
     * @param  array<string, list<Statement>>  $from
     * @param  array<string, list<Statement>>  $to
     * @return list<self>
     */
    public static function between(array $from, array $to): array
    {
        $found = [];

        foreach (Section::ALL as $section) {
            [$before, $after] = [self::byPlace($from[$section] ?? []), self::byPlace($to[$section] ?? [])];

            foreach ($before + $after as $place => $one) {
                [$was, $is] = [$before[$place] ?? null, $after[$place] ?? null];

                if ($was === null || $is === null) {
                    $found[] = new self($section, $was === null ? self::ADDED : self::REMOVED, $was, $is);
                } elseif (self::meaning($was) !== self::meaning($is)) {
                    $found[] = new self($section, self::CHANGED, $was, $is);
                }
            }
        }

        return $found;
    }

    /**
     * What somebody saw, in a few letters, so that they confirm that and nothing that came since.
     *
     * @param  list<self>  $differences
     */
    public static function seal(array $differences): string
    {
        return hash('sha256', implode("\n", array_map(static fn (self $one): string => implode('|', [
            $one->section, $one->what, ($one->after ?? $one->before)?->key, ($one->after ?? $one->before)?->market, $one->after === null ? '' : self::meaning($one->after),
        ]), $differences)));
    }

    /** @return list<string> every permission it takes to see all of it */
    public function needs(): array
    {
        return array_values(array_unique([...$this->before->needs ?? [], ...$this->after->needs ?? []]));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['section' => $this->section, 'what' => $this->what, 'key' => ($this->after ?? $this->before)?->key, 'before' => $this->before, 'after' => $this->after];
    }

    /**
     * @param  list<Statement>  $statements
     * @return array<string, Statement>
     */
    private static function byPlace(array $statements): array
    {
        $by = [];

        foreach ($statements as $one) {
            $by[$one->key.'|'.$one->market] = $one;
        }

        return $by;
    }

    private static function meaning(Statement $one): string
    {
        return FactShape::written([$one->value, $one->standing, $one->language, $one->needs, (int) $one->isPublic]);
    }
}
