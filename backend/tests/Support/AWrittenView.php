<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\User;
use Closure;
use Illuminate\Routing\Route;

/** A view a test writes: what it is and what it answers, among the real ones. It counts how often it was worked out. */
final class AWrittenView implements OffersItsOwn, View
{
    public int $workedOut = 0;

    /**
     * @param  Closure(Ask): Answer  $answers
     * @param  array<string, mixed>  $is  of `ViewDefinition`
     * @param  array<string, list<array{value: int|string, title: Said|string}>>  $own
     */
    public function __construct(private readonly Closure $answers, private readonly array $is = [], private readonly array $own = []) {}

    /** @param  array<string, mixed>  $is */
    public static function named(string $name, Closure $answers, array $is = [], array $own = []): self
    {
        $view = new self($answers, ['key' => 'tower.'.$name, ...$is], $own);
        app()->instance('a-written-view.'.$name, $view);
        app()->tag('a-written-view.'.$name, Areas::VIEWS);
        // The addresses keep their controllers for as long as a test runs.
        array_map(static fn (Route $one): mixed => $one->flushController(), app('router')->getRoutes()->getRoutes());

        return $view;
    }

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(...[
            'key' => 'tower.written', 'area' => 'tower', 'title' => Said::of('enterprise_ground.sources_today.title'), 'about' => Said::of('enterprise_ground.sources_today.about'),
            'permissions' => [], 'asks' => [], 'datasets' => ['connect'], ...$this->is,
        ]);
    }

    public function choices(User $reader, array $companies): array
    {
        return $this->own;
    }

    public function answer(Ask $ask): Answer
    {
        $this->workedOut++;

        return ($this->answers)($ask);
    }
}
