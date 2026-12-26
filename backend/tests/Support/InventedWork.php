<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\ReviewDesk;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Checked;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Closure;
use Illuminate\Support\Collection;

/** Work that is carried out, for {@see WorkforceWorld}: skills that do what a test says, checks, and reviews. */
trait InventedWork
{
    private InventedSkills $skillsHere;

    /** @var list<array{deliverable: int, kind: string}> */
    private array $reviewsAsked = [];

    /**
     * Skills that are there and do this. One that is given a result answers with it every time.
     *
     * @param  array<string, SkillResult|Closure>  $do
     * @param  array<string, array<string, mixed>>  $are  what a definition says otherwise than an invented one does
     */
    private function skillsDo(array $do, array $are = []): InventedSkills
    {
        $this->skillsHere = new InventedSkills(
            array_merge(array_fill_keys(array_keys($do), []), $are), array_map(static fn (SkillResult|Closure $one): Closure => $one instanceof Closure ? $one : static fn (): SkillResult => $one, $do),
        );
        $this->app->instance(SkillCatalogue::class, $this->skillsHere);
        $this->app->instance(SkillDesk::class, $this->skillsHere);

        return $this->skillsHere;
    }

    /**
     * Whether what is made passes. A closure is asked each time with the number of the result.
     *
     * @param  bool|Closure(int): Checked  $after
     */
    private function checksSay(bool|Closure $after = true, ?string $before = null, string $review = 'none'): void
    {
        $checked = static fn (bool $passed, ?string $why): Checked => new Checked($passed, [['key' => 'invented', 'passed' => $passed, 'why' => $passed ? null : ($why ?? 'figures_differ')]], $review);
        $this->app->instance(Gates::class, new class($after, $before, $checked) implements Gates
        {
            public function __construct(private readonly bool|Closure $after, private readonly ?string $before, private readonly Closure $checked) {}

            public function before(ActingFor $acting, WorkforceOrder $order): Checked
            {
                return ($this->checked)($this->before === null, $this->before);
            }

            public function after(int $deliverable): Checked
            {
                return $this->after instanceof Closure ? ($this->after)($deliverable) : ($this->checked)($this->after, null);
            }
        });
    }

    private function reviewsAreKept(): void
    {
        $this->app->instance(ReviewDesk::class, new class($this->reviewsAsked) implements ReviewDesk
        {
            /** @param  list<array{deliverable: int, kind: string}>  $asked */
            public function __construct(private array &$asked) {}

            public function ask(int $deliverable, ActingFor $by, string $kind = 'person'): array
            {
                $this->asked[] = ['deliverable' => $deliverable, 'kind' => $kind];

                return [count($this->asked), []];
            }

            public function withdraw(array $deliverables): int
            {
                return 0;
            }
        });
    }

    private static function found(string $value = '120.500', string $key = 'net_sales', array $restsOn = [], string $currency = 'KWD'): SkillResult
    {
        // A day that no rule of an office calls long ago, in whatever year the test is run.
        $day = max('2027-07-04', now()->toDateString());

        return new SkillResult(SkillResult::DONE, figures: [new Figure($key, ['en' => 'Net sales', 'ar' => 'صافي المبيعات'], $value, 'money', $currency, 'before_tax', $day, 'odoo')],
            sources: [['kind' => 'report', 'id' => 'sales', 'title' => 'Sales', 'as_of' => $day]], restsOn: $restsOn);
    }

    /** Somebody who can do one kind of work, and that work in their queue. */
    private function queued(WorkforceOffice $office, string $method = 'skill:sales', array $input = [], array $terms = [], array $order = [], ?WorkforceDeployment $for = null): WorkforceOrder
    {
        $for ??= $this->employ($office, $terms + ['skills' => array_map(static fn (string $one): array => ['key' => $one, 'version' => 1], array_keys($this->skillsHere->are)), 'permissions' => []]);
        [$key, $value] = str_starts_with($method, 'skill:') ? ['skill_key', substr($method, 6)] : ['input', ['method' => $method]];
        $order = $this->order($office, $for, [...$order, 'stage' => 'queued', 'input' => $input, 'expects' => ($order['expects'] ?? []) + ['result' => 'What was earned'], ...($key === 'skill_key' ? ['skill_key' => $value] : ['input' => $value + $input])]);

        return $order;
    }

    /** One worker comes, as the queue would call it. */
    private function aWorkerComes(): void
    {
        $this->app->call([new CarryARun, 'handle']);
    }

    private function lastRun(WorkforceOrder $order): ?WorkforceRun
    {
        return $this->pastTheDoors(static fn (): ?WorkforceRun => WorkforceRun::query()->with('steps')->where('order_id', $order->id)->orderByDesc('number')->first());
    }

    /** @return Collection<int, WorkforceDeliverable> */
    private function results(WorkforceOrder $order): Collection
    {
        return $this->pastTheDoors(static fn (): Collection => WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->orderBy('number')->get()->toBase());
    }

    private function stageOf(WorkforceOrder $order): Stage
    {
        return $this->pastTheDoors(static fn (): Stage => $order->refresh()->stage);
    }

    private function boardOf(): OrderBoard
    {
        return app(OrderBoard::class);
    }
}
