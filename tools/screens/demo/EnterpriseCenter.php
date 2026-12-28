<?php

declare(strict_types=1);

/*
 * What the sections `e_*.php` have in common: the companies the connectivity center is on for, its people, the
 * invented business each of them lives by (`tools/v7/world/Business.php`), and a way out that ends on this machine.
 *
 * An account is opened, given its right, looked into and its sources given to a company at the addresses where people
 * do it. What a source tells is read by the real runner, in pages of 500, out of files the business was written into:
 * so a reading, how far it goes, what was turned down and every fact come about as they would with a real provider.
 * Nothing here writes a fact, a run or a coverage, and no question leaves the machine.
 *
 * A second run over a world that stands makes nothing twice: it finds what is there, lives the same business again for
 * its figures, and does only what sections added since then say. A section of the first run asks `$center->stands`.
 *
 * SIZE. `DEMO_SIZE=small` (two months, the usual choice) or `usual` (fourteen months, some 40,000 orders).
 */

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use World\Business;
use World\Calendar;
use World\Catalogue;
use World\InventedProviders;
use World\Money;
use World\Plan;
use World\Stories;

require_once __DIR__.'/InventedDays.php';
require_once dirname(__DIR__, 2).'/v7/world/Business.php';
require_once dirname(__DIR__, 2).'/v7/world/InventedProviders.php';

final class EnterpriseCenter
{
    use InventedDays;

    /** Months, orders a day of the company that trades, new subscribers a day of the one that serves. */
    private const SIZES = ['small' => [2, 40.0, 1.0], 'usual' => [14, 88.0, 2.0]];

    /** What the clock does with what was read. */
    private const OF_THE_CLOCK = ['premier:things-match', 'premier:ties-work --all', 'premier:trust-look'];

    /**
     * The days the registers are written on, as shares of how far the world reaches back: four rungs over its months.
     * At the end of each day of a world the clock does its work, which costs minutes in a large one, so a register
     * that wants its rows spread over months takes a rung and not a day of its own. What a row is *about* is free.
     */
    public const RUNGS = [0.08, 0.36, 0.64, 0.90];

    private static ?self $one = null;

    /** The world was made before: nothing of it is made again, and what comes now is put on top of it. */
    public readonly bool $stands;

    /** @var array{string, int} its size and the last day of the business */
    private array $madeAs;

    /** @var array<string, LegalEntity> `trading` and `service`, for which the center is on, and `off` */
    public array $companies = [];

    /** @var array<string, User> */
    public array $people = [];

    /** @var array<string, Business> */
    public array $business = [];

    /** Sources by company and by the name the business has for them. @var array<string, array<string, ConnectSource>> */
    public array $sources = [];

    /** @var array<string, array<string, int>> accounts by company and provider */
    public array $accounts = [];

    /** What a section keeps for another. @var array<string, mixed> */
    public array $kept = [];

    /** Rows of each dataset as they were written out: source id and dataset => file. @var array<string, string> */
    private array $files = [];

    /** Sources that answer nothing any more. @var array<int, true> */
    public array $silent = [];

    /** What a provider names as its sources when it is asked. @var list<array<string, string>> */
    private array $has = [];

    private readonly string $folder;

    /** @var array<string, string> */
    private array $digests = [];

    public static function in(LegalDemoWorld $world): self
    {
        return self::$one ??= new self($world);
    }

    private function __construct(public readonly LegalDemoWorld $world)
    {
        $this->theDaysBeginAt(CarbonImmutable::now('Asia/Kuwait')->startOfDay());
        $this->companies = [
            'trading' => $world->entities['trading'], 'off' => $world->entities['emirates'],
            'service' => LegalEntity::query()->withoutLegalEntityScope()->where('name', 'like', 'Cedarline Americas%')->firstOrFail(),
        ];
        $this->people['owner'] = $world->owner;
        $first = ConnectStream::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->companies['trading']->id)->where('dataset', 'stock')->first(['from_day', 'created_at']);
        $this->stands = $first !== null;
        $this->madeAs = $first === null ? [getenv('DEMO_SIZE') ?: 'small', self::yesterday(CarbonImmutable::now())] : $this->howItWasMade($first);

        foreach (User::query()->where('email', 'like', 'enterprise.%@example.test')->orderBy('id')->pluck('id') as $id) {
            // One at a time, as whoever signs in is found.
            $person = User::query()->findOrFail($id);
            $this->people[$key = substr(strstr($person->email, '@', true), strlen('enterprise.'))] = $person;
            $world->tokens['enterprise_'.$key] = $world->token($person);
        }

        $this->folder = sys_get_temp_dir().'/premier-world-'.getmypid();
        $world->afterwards[] = fn () => $this->live();
    }

    /** @return array{string, int} */
    private function howItWasMade(ConnectStream $first): array
    {
        $until = self::yesterday($first->created_at);

        foreach (self::SIZES as $size => [$months]) {
            if (Calendar::told(self::begins($until, $months)) === $first->from_day->toDateString()) {
                return [$size, $until];
            }
        }

        throw new RuntimeException('What stands in this database was not made here.');
    }

    private static function yesterday(CarbonInterface $of): int
    {
        return intdiv($of->getTimestamp(), 86_400) - 1;
    }

    private static function begins(int $until, int $months): int
    {
        return Calendar::month($until - 14, 1 - $months);
    }

    /**
     * How many days back the business of this world reaches, so that a register spreads its rows over months and not
     * over one day. Known before the days are lived, because a section says on which day it does what.
     */
    public function spans(): int
    {
        [$size, $until] = $this->madeAs;

        return $until - self::begins($until, self::SIZES[$size][0]);
    }

    /** A day of the world, as a share of how far it reaches back: `0.0` its first day, `1.0` yesterday. */
    public function partWayBack(float $share): int
    {
        return max(1, (int) round($this->spans() * (1.0 - $share)));
    }

    /** One of the rungs the registers are written on, by its number, which goes round the ladder; see `RUNGS`. */
    public function rung(int $which): int
    {
        return $this->partWayBack(self::RUNGS[$which % count(self::RUNGS)]);
    }

    /**
     * Something a person does or reads at the address they do it at, having just typed their password.
     *
     * @param  string  $where  behind the door of the company, or from the root where it begins with a stroke
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function say(string $who, string $how, string $company, string $where, array $body = []): array
    {
        return $this->askAt($this->people[$who], $how, str_starts_with($where, '/') ? $where : '/enterprise/companies/'.$this->companies[$company]->id.'/'.$where, $body)['data'] ?? [];
    }

    /**
     * A second person says yes to what waits, at the page where every request of the installation stands. The center
     * has an address of its own for it, and that one answers 404 for a request of the center: `GuardedGrant::officeIn`
     * looks for an office of the workforce, which no address of the center names. So the world says yes where the
     * product says the same request is read anyway, and not where the center alone would read it.
     *
     * @param  string  $note  what the decider writes beside the yes
     */
    public function approved(string $who, int $approval, string $note): void
    {
        $asked = $this->askAt($this->people[$who], 'GET', '/legal/approvals/'.$approval)['data'] ?? [];
        $this->askAt($this->people[$who], 'POST', '/legal/approvals/'.$approval.'/approval', ['seen_digest' => $asked['payload_digest'] ?? '', 'note' => $note]
            + (($asked['needs_a_stated_qualification'] ?? false) === true ? ['qualification' => 'Read it against what it rests on, and nothing was left unread.'] : []));
    }

    /** A second person says no to what waits, where the yes is said. A refusal lets nothing through and never does. */
    public function refused(string $who, int $approval, string $note): void
    {
        $asked = $this->askAt($this->people[$who], 'GET', '/legal/approvals/'.$approval)['data'] ?? [];
        $this->askAt($this->people[$who], 'POST', '/legal/approvals/'.$approval.'/refusal', ['seen_digest' => $asked['payload_digest'] ?? '', 'note' => $note]);
    }

    /** Work about one company that a job does, with nobody at the screen. */
    public function unattended(string $company, Closure $work): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->companies[$company]->id, $work);
    }

    /** @param  list<string>  $permissions  @param  list<string>  $companies */
    public function person(string $key, string $name, array $permissions, array $companies): User
    {
        $person = $this->people[$key] ?? null;

        if ($person === null) {
            $person = $this->world->person($name, "enterprise.{$key}@example.test", $permissions);
            $person->legalEntities()->sync(array_map(fn (string $one): int => (int) $this->companies[$one]->id, $companies));
        }

        $this->world->tokens['enterprise_'.$key] = $this->world->token($person);

        return $this->people[$key] = $person;
    }

    /**
     * An account at a provider, from the first word about it until it reads, and its sources with their company.
     *
     * @param  array<string, string>  $gives  source by the name the business has for it => company it is given to
     */
    public function connect(string $company, string $provider, array $gives, ?CarbonImmutable $endsAt = null): void
    {
        $plans = array_map(fn (string $to): array => $this->business[$to]->plan->sources(), array_combine($gives, $gives));
        $this->has = [];

        foreach ($gives as $name => $to) {
            $of = strstr($name, '.') === false ? $name : substr($name, strpos($name, '.') + 1);
            $this->has[] = ['id' => $name.'-1', 'name' => $plans[$to][$of]['name'], 'currency' => $plans[$to][$of]['currency'], 'zone' => $to === 'service' ? 'UTC' : 'Asia/Kuwait'];
        }

        $began = microtime(true);
        // Nobody connects twenty accounts in a minute, and the application lets nobody try.
        $this->minutesPass(5);
        $isOwn = InventedProviders::manifest($provider)['settings'] ?? [];
        $account = $this->say('chief', 'POST', $company, 'accounts', ['provider' => $provider, 'name' => $this->has[0]['name']] + ($isOwn === [] ? [] : ['settings' => ['server' => InventedProviders::host($provider)]]));

        // A server of the company's own is asked for with the account, and somebody else lets it through.
        foreach ($isOwn === [] ? [] : $this->say('owner', 'GET', $company, 'hosts') as $host) {
            $host['state'] === 'asked' && $this->say('owner', 'PUT', $company, "hosts/{$host['id']}/decision", ['approve' => true]);
        }

        $account = $this->say('chief', 'PUT', $company, "accounts/{$account['id']}/secrets", ['secrets' => ['token' => 'invented words that open nothing'], 'ends_at' => $endsAt?->toIso8601String(), 'lock_version' => $account['lock_version']]);
        $this->accounts[$company][$provider] = (int) $account['id'];
        $this->say('chief', 'POST', $company, "accounts/{$account['id']}/sources");
        $found = $this->unattended($company, static fn () => ConnectSource::query()->withoutLegalEntityScope()->where('connect_account_id', $account['id'])->pluck('id', 'key'));

        foreach ($this->has as $which => $one) {
            $to = array_values($gives)[$which];
            $this->say('chief', 'PUT', $company, "sources/{$found[$one['id']]}/company", ['company_id' => $this->companies[$to]->id, 'zone' => $one['zone'], 'currency' => $one['currency']]);
            $of = substr((string) strrchr('.'.array_keys($gives)[$which], '.'), 1);
            $this->sources[$to][$of] = ConnectSource::query()->withoutLegalEntityScope()->where('connect_account_id', $account['id'])->where('key', $one['id'])->where('state', ConnectSource::GIVEN)->firstOrFail();
        }

        // Trying an account and switching it on belong to whoever runs it. Until there is an address for it, this is the one move made by hand.
        $this->unattended($company, fn () => app(AccountDesk::class)->move(ConnectAccount::query()->findOrFail($account['id']), null, function (ConnectAccount $now): void {
            $now->state = ConnectAccount::ACTIVE;
            $now->state_by = $this->people['chief']->id;
        }));
        $this->took("{$company} connects {$provider}", $began);
    }

    /** The clock of the day goes on from where it is. */
    private function minutesPass(int $minutes): void
    {
        $at = CarbonImmutable::now()->addMinutes($minutes);
        $from = microtime(true);
        $clock = static fn (): CarbonImmutable => $at->addMicroseconds((int) round(1_000_000 * (microtime(true) - $from)));
        Carbon::setTestNow($clock);
        CarbonImmutable::setTestNow($clock);
    }

    /** Everything a source tells is turned on, and with that its history is read to the end. @param  ?list<string>  $only */
    public function read(string $company, string $source, ?array $only = null): void
    {
        $plan = $this->business[$company]->plan;

        foreach ($only ?? $plan->sources()[$source]['tells'] as $dataset) {
            $began = microtime(true);
            $this->say('chief', 'PUT', $company, "sources/{$this->sources[$company][$source]->id}/streams/{$dataset}", ['is_on' => true, 'every_minutes' => 1_440, 'from_day' => Calendar::told($plan->from)]);
            $this->took("{$company} {$source} {$dataset}", $began);
        }
    }

    /** Asked for what is new, a silent source refuses until nobody asks again. */
    public function asksInVain(string $company, string $source, string $dataset): void
    {
        $this->say('chief', 'POST', $company, "sources/{$this->sources[$company][$source]->id}/streams/{$dataset}/runs", ['mode' => 'incremental']);
    }

    /** A table of orders has no kind among the files that a page takes, so its rows go to the intake as those of a file do, in the name of who brought it. */
    public function bringTheTable(string $company, string $source, string $dataset): void
    {
        $its = $this->business[$company]->plan->sources()[$source];
        $opened = $this->say('chief', 'POST', $company, 'files/sources', ['kind' => $its['kind'], 'name' => $its['name'], 'currency' => $its['currency'], 'zone' => 'Asia/Kuwait']);
        $this->unattended($company, function () use ($company, $source, $dataset, $opened): void {
            $this->sources[$company][$source] = $from = ConnectSource::query()->findOrFail($opened['id']);

            foreach ($this->pages($from, $dataset, new Wanted(Taking::FILE)) as $page) {
                $taken = app(TakesFactsIn::class)->take($from->asScope('file'), $dataset, $page->rows, new Taking(Taking::FILE, 'invented_table', 1, byUser: (int) $this->people['chief']->id));
                $taken->refused === [] || throw new RuntimeException('A row of the table was turned down: '.json_encode($taken->refused));
            }
        });
    }

    /**
     * The orders the shop and the books have in common get the number of the shop typed into them, as a person in the
     * sales office would. Three of them were entered twice: another order of the books carries the number too, with its
     * own amount. Nothing else of the mirror is touched, so every figure of the books stays what it was.
     */
    public function theBooksSayTheNumbersOfTheShop(): void
    {
        $business = $this->business['trading'];
        $numbers = $business->numbersOfTheMirror;
        $type = static fn (int $order, string $number): int => DB::table('sales_orders')->where('id', $order)->update(['client_order_ref' => '#'.$number]);

        foreach ($numbers as $order => $number) {
            $type($order, $number);
        }

        $twice = DB::table('sales_orders')->whereIn('company_id', $this->companyInTheBooks())->whereNull('removed_at')->where(self::hasNoNumberOfItsOwn(...))->whereNotIn('id', array_keys($numbers))->where('state', 'sale')->where('currency_code', 'KWD')
            ->where('date_order', '>=', Calendar::told($business->plan->from))->orderBy('amount_total')->orderBy('id')->limit(3)->get(['id', 'date_order', 'amount_total']);

        if ($twice->count() < 3 || count($numbers) < 3) {
            throw new RuntimeException('The books hold too few orders for three of them to stand there twice.');
        }

        foreach ($twice as $which => $order) {
            $type($order->id, array_values($numbers)[$which]);
        }

        $those = array_slice(array_values($numbers), 0, 3);
        $amount = static fn (mixed $told): string => number_format((float) $told, 3, '.', '').' KWD';
        $first = DB::table('sales_orders')->whereIn('id', array_slice(array_keys($numbers), 0, 3))->sum('amount_total');
        $business->stories->tell('in_odoo_twice', [$business->plan->until], 'shop', 'orders', $those, ['orders' => 3, 'first_amounts' => $amount($first), 'second_amounts' => $amount($twice->sum('amount_total'))]);
        $all = $this->unattended('trading', fn (): int => (int) DB::table('fabric_orders')->where('connect_source_id', $this->sources['trading']['shop']->id)->count());
        $business->stories->tell('not_in_odoo', [$business->plan->until], 'shop', 'orders', [], ['orders' => $all, 'in_odoo' => count($numbers), 'not_in_odoo' => $all - count($numbers)]);
    }

    /** A number with a stroke before it was typed in here, the time before. */
    private static function hasNoNumberOfItsOwn(Builder $orders): void
    {
        $orders->whereNull('client_order_ref')->orWhere('client_order_ref', 'like', '#%');
    }

    public function fileOf(string $company, string $source, string $dataset): string
    {
        return "{$this->folder}/{$company}.{$source}.{$dataset}";
    }

    private function live(): void
    {
        mkdir($this->folder, 0700);
        // A reading is carried to its end by whoever asked for it: there is no worker beside this one.
        config(['premier.connect.slice_pages' => 100_000, 'premier.connect.slice_seconds' => 100_000, 'premier.connect.lease_seconds' => 100_000]);
        DB::connection()->disableQueryLog();

        try {
            $this->liveTheDays(function (): void {
                app()->bind(InventedProviders::class);
                app()->tag(InventedProviders::class, Manifests::TAG);
                app()->forgetInstance(Manifests::class);
                Http::fake(['api.invented-*.example/*' => fn (Request $asked) => Http::response(match (parse_url($asked->url(), PHP_URL_PATH)) {
                    '/v1/rights' => ['rights' => [['name' => 'read_everything']]],
                    '/v1/sources' => ['data' => $this->has],
                    default => ['id' => 'invented', 'name' => $this->has[0]['name'] ?? 'Invented'],
                }, 200, ['Content-Type' => 'application/json'])]);
                $this->answersFromTheFiles();
                $this->liveTheBusiness();
                $this->stands && $this->findAgain();
            });
            $this->tellWhatIsThere();
        } finally {
            array_map(unlink(...), glob($this->folder.'/*') ?: []);
            rmdir($this->folder);
        }
    }

    /** The accounts and sources of a world that stands, by the names the business has for them. */
    private function findAgain(): void
    {
        foreach ($this->companies as $company => $entity) {
            foreach (ConnectSource::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->orderBy('id')->get() as $source) {
                $name = preg_replace('/^.*\\.|-1$/', '', (string) $source->key);
                $name = isset($this->business[$company]) && isset($this->business[$company]->plan->sources()[$name]) ? $name : ($source->name === 'Orders typed by hand example' ? 'table' : null);
                $name === null || $this->sources[$company][$name] ??= $source;
            }

            $this->accounts[$company] = ConnectAccount::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->pluck('id', 'provider')->map(static fn (mixed $id): int => (int) $id)->all();
        }

        $this->silent[$this->sources['trading']['market']->id] = true;
        $this->theBooksSayTheNumbersOfTheShop();
    }

    /** Both companies are lived through, and what they tell is written into a file for each source and dataset. */
    private function liveTheBusiness(): void
    {
        [$size, $until] = $this->madeAs;
        [$months, $orders, $subscribers] = self::SIZES[$size] ?? throw new RuntimeException("There is no size {$size}.");
        $from = self::begins($until, $months);

        foreach ([
            'trading' => new Plan('trading', 'premier', 'KWD', 'KW', 10_800, $from, $until, $orders, 0, $this->catalogueOfTheMirror(), $this->ordersOfTheMirror($from, $until)),
            'service' => new Plan('service', 'premier', 'USD', 'US', 0, $from, $until, 4, $subscribers, Catalogue::of('USD', 3.25), [], false),
        ] as $company => $plan) {
            $began = microtime(true);
            $this->business[$company] = $business = new Business($plan);
            $open = [];

            foreach ($business->told() as [$source, $dataset, $key, $at, $fields, $below]) {
                $file = $this->fileOf($company, $source, $dataset);
                $open[$file] ??= fopen($file, 'wb');
                fwrite($open[$file], json_encode([$key, $at, $fields, $below], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            }

            array_map(fclose(...), $open);
            $this->took($company.' was lived', $began);
        }
    }

    /** What of the mirror a shop would sell. The dear things stay with the wholesale. @return list<array<string, mixed>> */
    private function catalogueOfTheMirror(): array
    {
        $own = $this->companyInTheBooks();
        $all = DB::table('products')->leftJoin('product_brands', 'product_brands.id', '=', 'products.product_brand_id')->whereNull('products.removed_at')->where('products.active', true)
            ->whereIn('products.odoo_connection_id', DB::table('companies')->whereIn('id', $own)->select('odoo_connection_id'))
            ->whereNotNull('default_code')->whereBetween('list_price', [2, 125])->orderBy('products.odoo_id')->get(['products.odoo_id', 'products.name', 'default_code', 'barcode', 'list_price', 'standard_price', 'product_brands.name as brand']);

        $kwd = static fn (mixed $told): int => Money::read(number_format((float) $told, 3, '.', ''), 'KWD');

        return [Catalogue::abc('KWD'), ...$all->map(static fn (stdClass $one): array => [
            'sku' => $one->default_code, 'barcode' => $one->barcode, 'name' => $one->name, 'brand' => $one->brand ?? 'Example', 'category' => ['Care', 'Supplements', 'Devices', 'Supplies'][$one->odoo_id % 4],
            'price' => $kwd($one->list_price), 'cost' => (float) $one->standard_price > 0 ? $kwd($one->standard_price) : null, 'grams' => 60 + $one->odoo_id * 97 % 1_900, 'keeps' => $one->odoo_id % 3 === 0 ? null : 360 + $one->odoo_id * 31 % 700,
        ])->all()];
    }

    /** @return list<int> which company of Odoo is the one that trades */
    private function companyInTheBooks(): array
    {
        return DB::table('legal_entity_companies')->where('legal_entity_id', $this->companies['trading']->id)->pluck('company_id')->all();
    }

    /** Orders of the books that came in over the shop, two or three a month: small ones, delivered whole pieces, with nothing typed as their number yet. @return list<array<string, mixed>> */
    private function ordersOfTheMirror(int $from, int $until): array
    {
        $orders = DB::table('sales_orders')->whereIn('company_id', $this->companyInTheBooks())->whereNull('removed_at')->where(self::hasNoNumberOfItsOwn(...))->where('state', 'sale')->where('currency_code', 'KWD')
            ->where('amount_total', '<', 12_000)->whereBetween('date_order', [Calendar::told($from).' 06:00:00', Calendar::told($until - 1).' 23:00:00'])
            ->orderByRaw("(invoice_status = 'invoiced') desc, date_order, id")->get(['id', 'date_order', 'amount_untaxed', 'amount_tax', 'amount_total', 'partner_odoo_id']);
        $kwd = static fn (mixed $told): int => (int) round((float) $told * 1_000);
        $taken = [];

        foreach ($orders as $order) {
            $lines = DB::table('sales_order_items')->leftJoin('products', 'products.id', '=', 'sales_order_items.product_id')->where('sales_order_id', $order->id)->whereNull('display_type')->whereNull('sales_order_items.removed_at')
                ->orderBy('sales_order_items.id')->get(['sales_order_items.name', 'default_code', 'product_uom_qty', 'price_unit', 'price_subtotal']);
            $month = substr((string) $order->date_order, 0, 7);
            $isWhole = $lines->every(static fn (stdClass $one): bool => (float) $one->product_uom_qty === floor((float) $one->product_uom_qty) && (float) $one->product_uom_qty > 0);
            $goods = $kwd($order->amount_untaxed);

            if ($lines->isEmpty() || ! $isWhole || $lines->sum(static fn (stdClass $one): int => $kwd($one->price_subtotal)) !== $goods || $goods + $kwd($order->amount_tax) !== $kwd($order->amount_total) || count($taken[$month] ?? []) >= 3) {
                continue;
            }

            $taken[$month][] = [
                'id' => (int) $order->id, 'at' => CarbonImmutable::parse($order->date_order, 'UTC')->getTimestamp(), 'goods' => $goods, 'tax' => $kwd($order->amount_tax), 'total' => $kwd($order->amount_total), 'customer' => 'person:'.(900_000 + (int) $order->partner_odoo_id),
                'lines' => $lines->map(static fn (stdClass $one): array => ['sku' => (string) $one->default_code, 'name' => mb_substr((string) $one->name, 0, 120), 'quantity' => (int) $one->product_uom_qty, 'unit' => $kwd($one->price_unit), 'total' => $kwd($one->price_subtotal)])->all(),
            ];
        }

        $all = array_merge(...array_values($taken));
        usort($all, static fn (array $one, array $other): int => $one['at'] <=> $other['at']);

        return $all;
    }

    /** Whoever is asked for a source's rows gets them out of its file, page by page, as its reader would bring them. */
    private function answersFromTheFiles(): void
    {
        app()->instance(ReadsASource::class, new readonly class(fn (ConnectSource $source, string $dataset, Wanted $wanted): Generator => $this->pages($source, $dataset, $wanted)) implements ReadsASource
        {
            public function __construct(private Closure $pages) {}

            public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
            {
                yield from ($this->pages)($source, $dataset, $wanted);
            }
        });
    }

    /** @return Generator<int, Page> */
    private function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
    {
        if (isset($this->silent[$source->id])) {
            throw new Refused(Refused::NOT_ALLOWED, 'the_store_is_closed_to_us');
        }

        // What is new since the history was read is nothing: these days are over.
        $file = $wanted->mode === 'incremental' ? '' : $this->nameOf($source, $dataset);

        if (! is_file($file)) {
            yield new Page([], [], ['at' => 0], true);

            return;
        }

        $read = fopen($file, 'rb');
        fseek($read, (int) ($wanted->cursor['at'] ?? 0));
        $rows = [];

        while (($line = fgets($read)) !== false) {
            [$key, $at, $fields, $below] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

            // Two states of one thing never stand on one page.
            if (count($rows) === 500 || isset($rows[$key])) {
                yield new Page(array_values($rows), [], ['at' => ftell($read) - strlen($line)], false);
                $rows = [];
            }

            if (isset($fields['customer'])) {
                $fields['customer'] = $this->digest((int) $source->legal_entity_id, $fields['customer']);
            }

            $rows[$key] = new Row($key, CarbonImmutable::createFromTimestampUTC($at), array_filter($fields, static fn (mixed $one): bool => $one !== null), $below);
        }

        yield new Page(array_values($rows), [], ['at' => ftell($read)], true);
        fclose($read);
    }

    private function nameOf(ConnectSource $source, string $dataset): string
    {
        foreach ($this->sources as $company => $its) {
            foreach ($its as $name => $one) {
                if ($one->id === $source->id) {
                    return $this->fileOf($company, $name, $dataset);
                }
            }
        }

        throw new LogicException("Nobody invented source {$source->id}.");
    }

    /** The same invented person has the same address in both companies, and is somebody else in each. */
    private function digest(int $company, string $person): ?string
    {
        return $this->digests[$company.$person] ??= app(Persons::class)->digest($company, 'customer', str_replace(':', '', $person).'@people.example');
    }

    /** The stories with their figures and what was read, on the way to whoever made the world: the tokens go to the other one. */
    private function tellWhatIsThere(): void
    {
        $says = array_merge(...array_values(Stories::ALL));

        foreach ($this->business as $company => $business) {
            fwrite(STDERR, "\n{$company}, {$this->companies[$company]->name}: ".Calendar::told($business->plan->from).' to '.Calendar::told($business->plan->until)."\n");

            foreach ($business->stories->all() as $name => $story) {
                fwrite(STDERR, "  {$name}: ".implode(' to ', array_unique($story['days'])).', '.trim("{$story['source']} {$story['dataset']} ".implode(' ', $story['keys'])).', '.implode(', ', array_map(static fn (string $of, string $one): string => str_replace('_', ' ', $of)." {$one}", array_keys($story['figures']), $story['figures']))."\n");
            }

            $this->world->tokens['stories'][$company] = array_map(static fn (string $name, array $story): array => ['key' => $name, 'seen' => $says[$name][0]] + $story, array_keys($business->stories->all()), $business->stories->all());
        }

        foreach (DB::select('select s.legal_entity_id, r.dataset, count(*) as states, count(*) filter (where r.is_last) as things from fabric_records r join connect_sources s on s.id = r.connect_source_id group by 1, 2 order by 1, 2') as $one) {
            fwrite(STDERR, sprintf("  %d %-16s %8d things, %8d states\n", $one->legal_entity_id, $one->dataset, $one->things, $one->states));
        }
    }

    private function workNobodyAsksFor(): void
    {
        foreach (self::OF_THE_CLOCK as $command) {
            $began = microtime(true);
            app()->forgetScopedInstances();
            Artisan::call($command);
            $this->took($command, $began);
        }
    }

    private function took(string $what, float $began): void
    {
        $seconds = microtime(true) - $began;
        getenv('DEMO_TIMES') && $seconds >= (float) getenv('DEMO_TIMES_FROM') && fwrite(STDERR, sprintf("%5.1f %s\n", $seconds, $what));
    }

    /** What the people of the center may do. @return array<string, list<string>> */
    public static function rights(): array
    {
        $all = array_keys(P::catalogue());
        $ofTheCenter = array_values(array_filter($all, static fn (string $one): bool => str_starts_with($one, 'enterprise.')));

        return [
            'chief' => array_values(array_diff($all, [P::ENTERPRISE_ADMINISTER])),
            'marketing' => [P::DASHBOARD_VIEW, P::SALES_VIEW, P::PRODUCTS_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE],
            'treasurer' => [P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_BANK_BALANCES, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_BANK_DETAILS],
            'without' => array_values(array_diff($all, $ofTheCenter)),
        ];
    }
}
