<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Value\Ideas;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Ledger;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementOverlap;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/** What could be better, from the day it was seen to what was learned from it, with who answers for it and what waits. */
final readonly class ImprovementsView implements View
{
    use OfWorth;

    public const KEY = 'excellence.improvements';

    /** So many sentences are read; the page of each has the rest. */
    private const int SAID = 12;

    private const int IDEAS = 15;

    public function __construct(private Ledger $ledger, private EntityClock $clock, private Ideas $ideas) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('improvements.title'), self::say('improvements.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['O4.1', 'D08.17'], [], isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $some = $this->ledger->of($ask->companies, $ask->days->startDate(), $ask->days->endDate());

        return Building::for($ask)
            ->block('stages', self::say('blocks.stages'), static fn (): Figures => self::stages($some))
            ->block('waits', self::say('blocks.waits'), fn (): ?Sentences => $this->waits($some, $companies))
            ->block('improvements', self::say('blocks.improvements'), static fn (): ?Table => self::rows($ask, $some, $companies))
            ->block('ideas', self::say('blocks.ideas'), fn (): ?Table => $ask->has(P::ENTERPRISE_IMPROVE) ? $this->ideas($ask, $companies) : null)
            ->answer([], self::closed($this->ledger->closed($ask->companies)), self::say('improvements.method'));
    }

    private static function stages(Collection $some): Figures
    {
        $by = $some->countBy('stage');

        return new Figures('stages', self::say('blocks.stages'), array_map(static fn (string $one): Tile => new Tile($one, self::say('stages.'.$one), self::count((int) ($by[$one] ?? 0))), array_values(array_diff(EnterpriseImprovement::STAGES, [EnterpriseImprovement::DROPPED]))));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function waits(Collection $some, array $companies): ?Sentences
    {
        $said = [];
        $tell = static function (string $what, EnterpriseImprovement $one, string $tone, array $with = []) use (&$said): void {
            $said[] = ['said' => self::say('waits.'.$what, ['title' => ImprovementTold::title($one)] + $with), 'tone' => $tone, 'link' => Improvements::page($one)];
        };

        foreach ($some as $one) {
            /** @var EnterpriseImprovement $one */
            $today = $this->clock->today($companies[(int) $one->legal_entity_id])->toDateString();
            $values = $one->values->keyBy('kind');
            match (true) {
                $one->values->contains(static fn (EnterpriseValue $value): bool => $value->moved_at !== null) => $tell('moved', $one, Block::ACT),
                $one->stage === EnterpriseImprovement::CARRIED_OUT && ! $values->has(EnterpriseValue::MEASURED) && $one->look_on !== null && $one->look_on->toDateString() <= $today => $tell('measure', $one, Block::ACT),
                $one->stage === EnterpriseImprovement::CARRIED_OUT && $values->has(EnterpriseValue::MEASURED) => $tell('verify', $one, Block::WATCH),
                $one->isAsked() => $tell('yes', $one, Block::WATCH),
                $one->ended_at === null && $one->owner_id === null => $tell('owner', $one, Block::ACT),
                default => null,
            };
        }

        $byId = $some->keyBy('id');

        foreach (EnterpriseImprovementOverlap::query()->whereIn('legal_entity_id', array_keys($companies))->where('state', EnterpriseImprovementOverlap::ASKED)->orderBy('id')->limit(50)->get() as $pair) {
            [$one, $other] = [$byId->get($pair->first_id), $byId->get($pair->second_id)];
            $one === null || $other === null || $tell('overlap', $other, Block::WATCH, ['other' => ImprovementTold::title($one)]);
        }

        $rest = count($said) - self::SAID;
        $said = array_slice($said, 0, self::SAID);
        $rest > 0 && $said[] = ['said' => self::say('waits.more', ['n' => $rest]), 'tone' => Block::WATCH, 'link' => null];

        return $said === [] ? null : new Sentences('waits', self::say('blocks.waits'), $said);
    }

    private static function rows(Ask $ask, Collection $some, array $companies): ?Table
    {
        $order = array_flip(EnterpriseImprovement::STAGES);
        $rows = $some->sortBy(static fn (EnterpriseImprovement $one): array => [$order[$one->stage], (int) $one->id])->map(static function (EnterpriseImprovement $one) use ($companies): array {
            $values = $one->values->keyBy('kind');
            $latest = $values->get(EnterpriseValue::VERIFIED) ?? $values->get(EnterpriseValue::MEASURED) ?? $values->get(EnterpriseValue::CARRIED_OUT) ?? $values->get(EnterpriseValue::APPROVED) ?? $values->get(EnterpriseValue::ESTIMATED);

            return self::row('improvement-'.$one->id, [
                'title' => ImprovementTold::title($one), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'stage' => ['said' => self::say('stages.'.$one->stage), 'tone' => match ($one->outcome) {
                    'won' => Block::GOOD, 'nothing' => Block::WATCH, 'lost' => Block::ACT, default => null
                }],
                'cause' => self::say('causes.'.$one->cause), 'worth' => Ledger::amount($latest), 'word' => $latest === null ? null : self::say('words.'.$latest->kind), 'owner' => $one->owner === null ? null : self::plain($one->owner->name), 'look_on' => $one->look_on?->toDateString(),
            ], Improvements::page($one));
        })->values()->all();

        return $rows === [] ? null : self::table($ask, 'improvements', [self::column('title', isMain: true), self::ofWhom($ask), self::column('stage', Column::STATE, true), self::column('cause'), self::figures('worth', true), self::column('word', isMain: true), self::column('owner'), self::column('look_on', Column::DAY)], $rows, self::say('improvements.says'));
    }

    /**
     * What the center saw and nobody follows, each with the page to begin it on.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function ideas(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach (array_slice($this->ideas->of($company, $ask->days, $ask->reader), 0, self::IDEAS) as $at => $one) {
                $rows[] = self::row("idea-{$id}-{$at}", ['title' => $one['title'], 'company' => self::whose($company), 'cause' => self::say('causes.'.$one['cause']), 'begin' => self::say('improvements.begin')], $one['begins']);
            }
        }

        return self::whole('ideas', [self::column('title', isMain: true), self::ofWhom($ask), self::column('cause', isMain: true), self::column('begin')], $rows, self::say('improvements.ideas_say'));
    }

    /** @return list<Said> */
    private static function closed(int $many): array
    {
        return $many === 0 ? [] : [self::say('gaps.closed', ['n' => $many])];
    }
}
