<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Chances\FindsChances;
use App\Domain\Strategy\Chances\FollowsChances;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use App\Models\WorkTurn;
use App\Providers\Strategy\WhoAsks;
use Illuminate\Support\Facades\DB;

/** A company whose books and profile leave something to be done about. */
trait ChancesInACompany
{
    use GuardedCompany;

    /** @var array<string, list<int>> */
    private array $offered = [];

    private ?ReadsTheLaw $law = null;

    private function chancesFrom(string $morning = '2026-07-06 08:00:00', array $with = []): void
    {
        $this->guardFrom($morning, [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_EXPORT, P::REPORTS_EXPORT, P::LEGAL_VIEW, P::SALES_VIEW_SUBSCRIPTIONS, ...$with]);
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function profiled(array $sections = [], ?LegalEntity $company = null): StrategyProfileVersion
    {
        $company ??= $this->ours;

        return $this->unattended($company, fn (): StrategyProfileVersion => StrategyProfileVersion::make($company, $sections, $this->owner, 'For the test'));
    }

    private static function says(string $key, array $value, array $needs = []): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, needs: $needs);
    }

    /** @return array<string, list<Statement>> */
    private static function usualProfile(): array
    {
        return [
            Section::MARKETS => [self::says('market:BH', ['country' => 'BH', 'state' => 'present', 'name' => 'Bahrain', 'name_ar' => 'البحرين']), self::says('market:KW', ['country' => 'KW', 'state' => 'planned', 'name' => 'Kuwait', 'name_ar' => 'الكويت'])],
            Section::GOALS => [self::says('goal:kuwait', ['name' => 'Be in Kuwait by spring', 'name_ar' => 'أن نكون في الكويت قبل الربيع'])],
            Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => '9000', 'currency' => 'KWD'])],
        ];
    }

    /** What the reader does after a step: a line knows its product. */
    private function linesKnowTheirProducts(string $lines = 'sales_order_items'): void
    {
        DB::statement("update {$lines} l set product_id = p.id from products p where p.odoo_id = l.product_odoo_id and p.odoo_connection_id = l.odoo_connection_id");
    }

    private function findChances(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(FindsChances::NAME, $company);
    }

    private function followChances(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(FollowsChances::NAME, $company);
    }

    private function chance(string $idea, ?LegalEntity $company = null): ?StrategyOpportunity
    {
        return $this->unattended($company ?? $this->ours, static fn (): ?StrategyOpportunity => StrategyOpportunity::query()->where('idea', $idea)->orderBy('id')->first());
    }

    /** @return array<string, string> what each question of the last look came to */
    private function answers(?LegalEntity $company = null): array
    {
        return $this->unattended($company ?? $this->ours, static fn (): array => array_column(StrategyOpportunityLook::query()->orderByDesc('id')->firstOrFail()->checks, 'state', 'question'));
    }

    private function chancesAt(string $path = '', ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/opportunities'.$path;
    }

    /** The law was looked into, and nothing on record stands in the way, until a test says otherwise. */
    private function theLawIs(string $state = LegalStanding::CLEAR, string $asOf = '2026-07-01'): void
    {
        $this->law ??= new class implements ReadsTheLaw
        {
            public LegalStanding $says;

            public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
            {
                $reader = WhoAsks::now();

                return $reader !== null && ! $reader->hasPermission(P::LEGAL_VIEW) ? new LegalStanding(LegalStanding::NOT_PERMITTED) : $this->says;
            }

            public function between(LegalEntity $one, LegalEntity $other): LegalStanding
            {
                return $this->says;
            }
        };
        $this->law->says = new LegalStanding($state, asOf: $asOf);
        $this->app->instance(ReadsTheLaw::class, $this->law);
    }

    /** Somebody else of the same company, who may do what the first one may. */
    private function another(?array $permissions = null): User
    {
        return $this->letInto($this->userWith([P::STRATEGY_VIEW, ...$permissions ?? [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_EXPORT, P::REPORTS_EXPORT, P::LEGAL_VIEW, P::SALES_VIEW_SUBSCRIPTIONS]], [$this->books['ours']->id]), $this->ours);
    }

    /** @return array<string, mixed> one opportunity as it is answered */
    private function begun(array $says = []): array
    {
        return $this->callAs($this->insider, 'POST', $this->chancesAt(), [
            'type' => 'market', 'scope' => 'market', 'title' => 'A shop in Kuwait', 'title_ar' => 'متجر في الكويت', 'country' => 'KW', 'because' => 'Customers ask for it every week.', 'owner_id' => $this->insider->id, ...$says,
        ])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> as it is answered after one more act */
    private function act(array $one, string $method, string $path, array $body = [], ?User $by = null): array
    {
        return $this->callAs($by ?? $this->insider, $method, $this->chancesAt('/'.$one['id'].$path), ['revision' => $one['revision'], ...$body])->assertOk()->json('data');
    }

    /** Everything that is asked on the way to a paper, said. @return array<string, mixed> */
    private function toPlan(array $one): array
    {
        $says = [
            'demand' => ['level' => 'high'], 'competition' => ['level' => 'medium'], 'capability' => ['level' => 'enough'], 'effort' => ['level' => 'medium'],
            'value' => ['low' => '20000', 'high' => '30000', 'currency' => 'KWD'], 'cost' => ['low' => '8000', 'high' => '9000', 'currency' => 'KWD'],
            'risks' => ['items' => [['what' => 'Rent goes up', 'level' => 'medium', 'answer' => 'A lease of three years']]], 'alternatives' => ['items' => [['what' => 'Sell there through a partner']]],
        ];
        $one = $this->act($one, 'PATCH', '', ['next_review_on' => '2026-08-01']);

        foreach ($says as $field => $its) {
            $one = $this->act($one, 'PUT', '/says/'.$field, ['state' => 'known', 'basis' => 'assumed', ...$its]);
        }

        foreach (['qualify', 'research', 'evaluate', 'simulate'] as $to) {
            $one = $this->act($one, 'POST', '/moves', ['to' => $to]);
        }

        return $one;
    }

    /** @return array<string, mixed> a paper that lacks nothing */
    private function paperOf(array $one, array $changes = []): array
    {
        $line = static fn (string $key, string $kind, array $its): array => ['key' => $key, 'name' => $key, 'kind' => $kind, 'currency' => 'KWD', 'basis' => 'quoted', 'source' => 'Offer of 1 July', ...$its];

        return ['name' => 'A shop in Kuwait', 'content' => [
            'summary' => 'One shop, opened in autumn.',
            'alternatives' => [
                ['key' => 'do_nothing', 'title' => 'Do nothing', 'what' => 'Sell as before.', 'is_chosen' => false],
                ['key' => 'shop', 'title' => 'A shop', 'what' => 'Rent and open one shop.', 'is_chosen' => true, 'plan' => [
                    'currency' => 'KWD', 'starts_on' => '2026-09-01', 'months' => 12, 'discount_rate' => ['percent' => '10', 'source' => 'Rate of the bank', 'on' => '2026-07-01'],
                    'lines' => [$line('fitting', 'outlay', ['amounts' => ['6000']]), $line('sales', 'revenue', ['amount' => '3000', 'from' => 1, 'to' => 12, 'basis' => 'assumed']), $line('rent', 'fixed_cost', ['amount' => '1000', 'from' => 1, 'to' => 12])],
                    'cases' => ['worst' => ['changes' => ['revenue' => '-20'], 'why' => 'Fewer visitors']],
                ]],
            ],
            'evidence_ids' => array_column($one['evidence']['rows'], 'id'), 'capacity' => [['what' => 'Staff', 'has' => '4', 'needs' => '3', 'is_enough' => true]], 'tax' => ['is_settled' => true, 'text' => 'No tax on sales there.'],
            'roadmap' => [['what' => 'Sign the lease', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-20', 'person_id' => $this->insider->id, 'done_when' => 'The lease is signed']],
            'criteria' => [['measure' => 'npv', 'at_least' => '1000']], 'risks' => [['what' => 'Rent goes up', 'level' => 'medium', 'answer' => 'A lease of three years']], 'stops' => ['Sales below 1000 a month for three months.'],
            'measures' => [
                ['key' => 'visitors', 'name' => 'Visitors', 'over_days' => 30, 'is_better' => 'up', 'checkpoints' => [['on' => '2026-08-31', 'expected' => '500', 'low' => '400', 'high' => '600']]],
                ['key' => 'orders', 'name' => 'Orders', 'metric' => 'net_invoiced_sales', 'currency' => 'KWD', 'over_days' => 10, 'is_better' => 'up', 'checkpoints' => [['on' => '2026-08-20', 'expected' => '100', 'low' => '90', 'high' => '120']]],
            ],
            'responsible_id' => $this->insider->id, 'budget' => ['amount' => '9000', 'currency' => 'KWD'], 'until' => '2026-10-31', ...$changes,
        ]];
    }

    /** Rose water and oud oil go together in so many orders of June, between orders for soap alone. */
    private function baskets(int $together = 8, string $month = '2026-06', string $books = 'ours'): void
    {
        $its = $this->mirror($books);
        [$rose, $oud, $soap] = $this->offered[$books] ??= [$its->product('Rose water'), $its->product('Oud oil'), $its->product('Soap')];

        for ($day = 1; $day <= 28; $day++) {
            $its->order('B/'.uniqid(), sprintf('%s-%02d', $month, $day), $day <= $together ? [['product' => $rose], ['product' => $oud]] : [['product' => $soap]]);
        }

        $this->linesKnowTheirProducts();
        $its->readEverything();
    }
}
