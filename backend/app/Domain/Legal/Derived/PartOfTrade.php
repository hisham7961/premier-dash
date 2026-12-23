<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleWords;

/**
 * The part of what was sold or bought a figure is kept to: goods, services, those of them supplied
 * online, or what Odoo files under one category of products.
 *
 * Laws are written about each of these, and the books as a whole answer none of them. What a line was
 * is for {@see TradeInTheBooks} to say, from what people recorded and from Odoo's own kind of product.
 */
final readonly class PartOfTrade
{
    public const GOODS = 'goods';

    /** All of them, those supplied online among them. */
    public const SERVICES = 'services';

    public const ONLINE = 'services_online';

    /** A category of products as Odoo names it, with everything filed below it. */
    public const CATEGORY = 'category';

    /** @var list<string> */
    public const ALL = [self::GOODS, self::SERVICES, self::ONLINE, self::CATEGORY];

    private const LONGEST_PATH = 255;

    private function __construct(public string $of, public ?string $category = null) {}

    /**
     * What an input of a rule keeps its figure to, or null where it takes the whole of it.
     *
     * @param  array<string, mixed>  $input
     */
    public static function read(array $input): ?self
    {
        $of = $input['of'] ?? null;

        return is_string($of) && in_array($of, self::ALL, true)
            ? new self($of, $of === self::CATEGORY ? trim((string) ($input['category'] ?? '')) : null)
            : null;
    }

    /**
     * What a figure can be kept to. How many sales there were is not one of those: a single invoice may
     * be for goods and for a service.
     *
     * @return list<string>
     */
    public static function offeredFor(string $figure): array
    {
        $dealing = DealingFigure::catalogue()[$figure] ?? null;

        return match (true) {
            in_array($figure, [DerivedFigure::TURNOVER, DerivedFigure::PURCHASES], true) => self::ALL,
            // Goods and nothing else, so only which of them is left to ask.
            $figure === DealingFigure::GOODS_BROUGHT_IN => [self::CATEGORY],
            $dealing === null || $dealing['takes'] !== 'all' => [],
            in_array($dealing['reads'], [DealingFigure::FROM_SALES, DealingFigure::FROM_PURCHASES], true) => self::ALL,
            default => [],
        };
    }

    /**
     * What is wrong with the part an input names, as the codes {@see RuleInputs} answers in.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public static function problemsWith(string $name, array $input): array
    {
        $figure = ($input['source'] ?? null) === RuleInputs::FROM_DERIVED ? ($input['derived_key'] ?? null) : null;
        $offered = is_string($figure) ? self::offeredFor($figure) : [];
        [$of, $category] = [$input['of'] ?? null, $input['category'] ?? null];

        return match (true) {
            ! array_key_exists('of', $input) && ! array_key_exists('category', $input) => [],
            // On anything else it would be taken by its author to narrow the figure, and nothing would.
            $offered === [] => ['unknown_keys:'.$name],
            ! is_string($of) || ! in_array($of, $offered, true) => ['not_a_part_of_what_is_traded:'.$name],
            $of !== self::CATEGORY => array_key_exists('category', $input) ? ['unknown_keys:'.$name] : [],
            ! is_string($category) || trim($category) === '' || mb_strlen($category) > self::LONGEST_PATH => ['the_category_is_not_named:'.$name],
            default => [],
        };
    }

    /** One name for each, to tell two figures of one kind apart. */
    public function code(): string
    {
        return $this->category === null ? $this->of : $this->of.':'.$this->category;
    }

    /** @return array{en: string, ar: string} as it stands behind the name of a figure */
    public function called(): array
    {
        return RuleWords::say('kept_to.'.$this->of, ['category' => (string) $this->category]);
    }
}
