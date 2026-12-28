<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * An answer put together block by block, each asked for the right it needs and each failing for itself.
 *
 *   return Building::for($ask)
 *       ->add(Said::of('enterprise_x.sales'), fn () => new Figures('sales', …))
 *       ->add(Said::of('enterprise_x.profit'), fn () => new Course('profit', …), needs: Permissions::FINANCE_VIEW_PROFIT)
 *       ->answer(coverage: $coverage, gaps: $gaps, method: $method);
 *
 * What its reader may not see is named and not worked out, and what failed is named as a gap.
 */
final class Building
{
    /** @var list<Block> */
    private array $blocks = [];

    /** @var array<string, Said> by the key of the block */
    private array $withheld = [];

    /** @var array<string, Said> by the key of the block */
    private array $failed = [];

    /** @var list<string> */
    private array $opened = [];

    private function __construct(private readonly Ask $ask) {}

    public static function for(Ask $ask): self
    {
        return new self($ask);
    }

    /**
     * A block that has the key its title ends with: `enterprise_x.profit` is the title of the block `profit`.
     *
     * @param  Said  $title  as it is named where it cannot be shown
     * @param  Closure(): (Block|list<Block>|null)  $make  null where there is nothing to show
     */
    public function add(Said $title, Closure $make, string ...$needs): self
    {
        return $this->block(substr((string) strrchr($title->key, '.'), 1), $title, $make, ...$needs);
    }

    /**
     * The same for a block whose title ends otherwise. Its key is what a dashboard knows it by, also where it is closed or failed.
     *
     * @param  Closure(): (Block|list<Block>|null)  $make
     */
    public function block(string $key, Said $title, Closure $make, string ...$needs): self
    {
        if (! array_all($needs, $this->ask->has(...))) {
            $this->withheld[$key] = $title;

            return $this;
        }

        $this->opened = array_values(array_unique([...$this->opened, ...$needs]));

        try {
            $made = $make();
        } catch (HttpExceptionInterface $refused) {
            throw $refused;
        } catch (Throwable $failed) {
            // The kind of failure and where, and no more: what it says may hold a figure of the company.
            Log::error('A block of a view failed.', ['block' => $title->key, 'failure' => $failed::class, 'at' => basename($failed->getFile()).':'.$failed->getLine()]);
            $this->failed[$key] = Said::of('enterprise_ground.block_failed', ['block' => $title]);

            return $this;
        }

        $this->blocks = [...$this->blocks, ...match (true) {
            $made === null => [],
            is_array($made) => $made,
            default => [$made],
        }];

        return $this;
    }

    /**
     * @param  list<Covered>  $coverage
     * @param  array<int|string, Said>  $gaps
     */
    public function answer(array $coverage = [], array $gaps = [], ?Said $method = null, ?CarbonImmutable $asOf = null, ?string $state = null): Answer
    {
        return new Answer($this->blocks, $state, $coverage, [...$this->failed, ...$gaps], $this->withheld, $asOf, $method, $this->failed !== [], $this->opened);
    }
}
