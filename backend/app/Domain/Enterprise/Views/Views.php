<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Views\Asked\FilterChoices;
use App\Domain\Enterprise\Views\Asked\NoSuchChoice;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Files\HoldsMore;
use App\Domain\Enterprise\Views\Kept\AsKept;
use App\Domain\Enterprise\Views\Kept\Harmed;
use App\Domain\Enterprise\Views\Kept\WhatItRestsOn;
use App\Domain\Intelligence\Told\Overheard;
use App\Domain\Strategy\Said;
use App\Domain\Support\KeptAnswer;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Container\Container;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The one way to a view, for a page, a file, a widget, a planned report, the assistant and an employee.
 *
 * It judges anew each time: that the center is open to the reader for every company, that several may be seen together,
 * and every right the view asks for. A view behind it looks at nothing but its `Ask`.
 */
final class Views
{
    /** @var array<string, View>|null */
    private ?array $all = null;

    public function __construct(
        private readonly Container $container,
        private readonly LegalEntityContext $entities,
        private readonly Question $question,
        private readonly FilterChoices $choices,
        private readonly WhatItRestsOn $rests,
        private readonly Fit $fit,
    ) {}

    /** @return array<string, View> by key, as their pieces registered them */
    public function all(): array
    {
        if ($this->all === null) {
            $this->all = [];

            foreach ($this->container->tagged(Areas::VIEWS) as $view) {
                $this->all[$view->definition()->key] = $view;
            }
        }

        return $this->all;
    }

    /**
     * What this reader may open, those that fit the business of these companies first. One that does not fit says so and
     * can be asked for.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{view: ViewDefinition, fits: bool}>
     */
    public function offered(User $reader, array $companies, ?string $area = null): array
    {
        return $this->over($reader, $companies, function () use ($reader, $companies, $area): array {
            $open = array_filter($this->all(), static fn (View $one): bool => ($area === null || $one->definition()->area === $area) && self::whatIsMissing($one->definition(), $reader) === null);
            $told = array_map(fn (View $one): array => ['view' => $one->definition(), 'fits' => $this->fit->fits($one->definition(), $companies)], array_values($open));
            usort($told, static fn (array $one, array $other): int => $other['fits'] <=> $one['fits']);

            return $told;
        });
    }

    /** @throws NoSuchChoice where there is none of this name */
    public function get(string $key): View
    {
        return $this->all()[$key] ?? throw new NoSuchChoice;
    }

    /** The first right this reader lacks for it, or null where they may open it. */
    public static function whatIsMissing(ViewDefinition $view, User $reader): ?string
    {
        return $reader->firstMissing(self::permissionsOf($view));
    }

    /** @return non-empty-list<string> */
    public static function permissionsOf(ViewDefinition $view): array
    {
        $ofItsArea = array_find(Areas::all(), static fn (object $one): bool => $one->key === $view->area)?->permission;

        return array_values(array_unique(array_filter([Permissions::ENTERPRISE_VIEW, $ofItsArea, ...$view->permissions])));
    }

    /**
     * What somebody wrote, read as a question to this view and judged with it.
     *
     * @param  non-empty-list<int>  $companies
     * @param  array<string, mixed>  $given  by the names of `Question`
     * @param  ?CarbonImmutable  $on  the day `last_30_days` is counted from, where that is not today
     */
    public function ask(string $key, User $reader, array $companies, array $given, ?CarbonImmutable $on = null): Ask
    {
        $view = $this->get($key);

        return $this->over($reader, $companies, function () use ($view, $reader, $companies, $given, $on): Ask {
            $this->judge($view->definition(), $reader, $companies);

            return $this->question->read($view, $reader, $companies, $given, $on);
        });
    }

    /** @return array<string, list<array{value: int|string, title: Said|string}>> what it can be narrowed by, for whom it is asked */
    public function choices(Ask $ask, string $key): array
    {
        return $this->over($ask->reader, $ask->companies, fn (): array => $this->choices->all($this->get($key), $ask->reader, $ask->companies, $ask->only));
    }

    public function of(Ask $ask, string $key): Answer
    {
        $view = $this->get($key);

        return $this->over($ask->reader, $ask->companies, function () use ($view, $ask): Answer {
            $is = $view->definition();
            $this->judge($is, $ask->reader, $ask->companies);

            // What a file is made of is worked out while it is made, so that each of its figures can be named later.
            if (! $is->isKept || Overheard::isListening()) {
                return $this->workOut($view, $ask);
            }

            try {
                [$kept] = KeptAnswer::of('enterprise-view', $this->rests->of($is, $ask), function () use ($view, $ask): string {
                    $answer = $this->workOut($view, $ask);

                    return $answer->isHarmed ? throw new Harmed($answer) : AsKept::write($answer);
                });
            } catch (Harmed $harmed) {
                return $harmed->answer;
            }

            return AsKept::read($kept) ?? $this->workOut($view, $ask);
        });
    }

    /** What a file of it holds, which for some is more than the page. */
    public function inAFile(Ask $ask, string $key): Answer
    {
        $view = $this->get($key);

        return ! $view instanceof HoldsMore ? $this->of($ask, $key) : $this->over($ask->reader, $ask->companies, function () use ($view, $ask): Answer {
            $this->judge($view->definition(), $ask->reader, $ask->companies);

            return $this->workOut($view, $ask, $view->whole(...));
        });
    }

    /**
     * The answer with its question, as every client, file and widget reads it.
     *
     * @param  array<string, mixed>  $given  what the question was read from
     * @param  list<array<string, mixed>>  $leftOut  companies that were asked for and are closed, as `EnterpriseScope::told()` names them
     */
    public function told(Ask $ask, string $key, array $given = [], array $leftOut = []): Told
    {
        $view = $this->get($key);
        $answer = $this->of($ask, $key);
        $last = self::lastPageOf($answer);

        if ($ask->page > $last) {
            // There are fewer rows than when the page was sent or kept. What is told is the last page there is, by its number.
            $ask = $ask->onPage($last);
            $answer = $this->of($ask, $key);
        }

        return $this->over($ask->reader, $ask->companies, fn (): Told => new Told($view->definition(), [
            'companies' => NamedCompanies::of($ask->companies)
                ->map(static fn (LegalEntity $one): array => ['id' => (int) $one->id, 'name' => $one->displayName('en'), 'name_ar' => $one->displayName('ar')])->values()->all(),
            'left_out' => $leftOut,
            'days' => $ask->days->jsonSerialize(),
            'against' => $ask->against === null ? null : $ask->against->jsonSerialize(),
            'against_is' => $ask->against === null ? Question::NONE : (string) ($given['against'] ?? Question::PREVIOUS),
            'currency' => $ask->currency,
            'tax_basis' => $ask->withTax ? Question::GROSS : Question::NET,
            'only' => $ask->only, 'page' => $ask->page, 'size' => $ask->size, 'sort' => $ask->sort,
        ], $this->choices->all($view, $ask->reader, $ask->companies, $ask->only), $answer));
    }

    /** The most of its tables have. A page without rows has one. */
    private static function lastPageOf(Answer $answer): int
    {
        return max([1, ...array_map(static fn (Block $one): int => $one instanceof Table ? $one->pages : 1, $answer->blocks)]);
    }

    /** @param  ?Closure(Ask): Answer  $how  where it is not answered as its page is */
    private function workOut(View $view, Ask $ask, ?Closure $how = null): Answer
    {
        try {
            $answer = ($how ?? $view->answer(...))($ask);
        } catch (HttpExceptionInterface $refused) {
            throw $refused;
        } catch (Throwable $failed) {
            throw new ViewFailed($view->definition()->key, $failed);
        }

        $coverage = $view->definition()->isOfDays ? HeldElsewhere::told($answer->coverage, $ask) : $answer->coverage;
        $coverage === $answer->coverage || $answer = new Answer($answer->blocks, $answer->state, $coverage, $answer->gaps, $answer->withheld, $answer->asOf, $answer->method, $answer->isHarmed, $answer->opened);
        $seen = array_filter(array_map(static fn (Covered $one): mixed => $one->seenAt, $answer->coverage));

        return new Answer(
            $answer->blocks, $answer->state ?? Standing::of($answer), $answer->coverage, $answer->gaps, $answer->withheld,
            // As old as the oldest thing in it: a page is not newer for one source that is.
            $answer->asOf ?? ($seen === [] ? null : min($seen)), $answer->method, $answer->isHarmed, $answer->opened,
        );
    }

    /**
     * @param  non-empty-list<int>  $companies
     *
     * @throws CombinedScopeNotPermitted
     * @throws MissingPermission
     * @throws NoSuchChoice
     */
    private function judge(ViewDefinition $view, User $reader, array $companies): void
    {
        $companies !== [] && array_diff($companies, OpenCompanies::of($reader)) === [] || throw new NoSuchChoice;

        if (count($companies) > 1 && ! $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }

        $missing = self::whatIsMissing($view, $reader);
        $missing === null || throw MissingPermission::of($missing, $reader);
    }

    /**
     * Inside the scope of exactly these companies, whoever asks from wherever.
     *
     * @template T
     *
     * @param  non-empty-list<int>  $companies
     * @param  Closure(): T  $work
     * @return T
     */
    private function over(User $reader, array $companies, Closure $work): mixed
    {
        $inView = $this->entities->ids();

        return $this->entities->user()?->is($reader) && count($inView) === count($companies) && array_diff($companies, $inView) === []
            ? $work()
            : $this->entities->runOverThese($reader, $companies, $work);
    }
}
