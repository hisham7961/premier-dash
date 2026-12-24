<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\AnswerCheckRequest;
use App\Http\Requests\Strategy\Markets\DecidePartnerRequest;
use App\Http\Requests\Strategy\Markets\DescribePartnerRequest;
use App\Http\Requests\Strategy\Markets\NamePartnerRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyPartner;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Those a company could buy from, sell through or work with, and what is settled about them. */
final class PartnerController extends Controller
{
    public function __construct(private readonly MarketDesk $desk, private readonly PartnerDesk $partners, private readonly PartyBook $parties, private readonly MarketAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'role' => ['nullable', Rule::in(PartnerDesk::ROLES)], 'state' => ['nullable', Rule::in(['suggested', 'confirmed', 'excluded', 'rejected'])], 'country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'], 'words' => ['nullable', 'string', 'max:120'],
        ]);
        $like = '%'.addcslashes($asked['words'] ?? '', '%_\\').'%';
        $who = $this->desk->knows($entity, $request);
        $page = PartnerDesk::all()->with(['roles', 'decidedBy'])
            ->when(isset($asked['role']), static fn (Builder $query): Builder => $query->whereHas('roles', static fn (Builder $role): Builder => $role->where('role', $asked['role'])))
            ->when(isset($asked['state']), static fn (Builder $query): Builder => $query->where('state', $asked['state']))
            ->when(isset($asked['country']), static fn (Builder $query): Builder => $query->whereJsonContains('markets', $asked['country']))
            ->when(isset($asked['words']), static fn (Builder $query): Builder => $query->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhere('name_ar', 'ilike', $like)))
            ->orderByRaw("case state when 'confirmed' then 0 when 'suggested' then 1 else 2 end")->orderBy('name')->orderBy('id')->paginate(25);

        return response()->json([
            'data' => array_map(fn (StrategyParty $one): array => [...$this->answer->partner($one), 'fit' => $this->partners->fit($who, $one)], $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    public function store(NamePartnerRequest $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity, $request);
        $party = $this->partners->name($who, $request->validated(), MarketDesk::reader($request));

        if ($party instanceof Said) {
            return response()->json(['message' => $party->in('en'), 'message_ar' => $party->in('ar'), 'problems' => ['left_out'], 'details' => [['code' => 'left_out', 'en' => $party->in('en'), 'ar' => $party->in('ar')]]], 422);
        }

        return response()->json(['data' => $this->whole($who, $entity, (int) $party->id)], $party->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        return response()->json(['data' => $this->whole($this->desk->knows($entity, $request), $entity, $party)]);
    }

    public function update(DescribePartnerRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $this->partners->describe($this->desk->knows($entity, $request), $this->desk->partner($party), $request->validated(), MarketDesk::reader($request));

        return $this->show($request, $entity, $party);
    }

    public function check(AnswerCheckRequest $request, LegalEntity $entity, int $party, string $point): JsonResponse
    {
        abort_unless(in_array($point, StrategyPartnerCheck::POINTS, true), 404);
        $check = $this->partners->answer($this->desk->knows($entity, $request), $this->desk->partner($party), $point, $request->validated(), MarketDesk::reader($request));

        return is_array($check) ? Refusal::because($check, 'strategy_markets') : $this->show($request, $entity, $party);
    }

    public function decide(DecidePartnerRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $found = $this->desk->partner($party);
        $by = MarketDesk::reader($request);
        match ($request->validated('decision')) {
            'confirm' => $this->parties->confirm($found, $by, $request->validated('because')),
            'exclude' => $this->parties->exclude($found, $by, $request->validated('because')),
            'reject' => $this->parties->reject($found, $by, $request->validated('because')),
        };

        return $this->show($request, $entity, $party);
    }

    /** @return array<string, mixed> */
    private function whole(Knowledge $who, LegalEntity $entity, int $id): array
    {
        $party = $this->desk->partner($id);
        $checks = StrategyPartnerCheck::query()->with(['evidence', 'answeredBy', 'thoseThatWent.answeredBy'])->where('strategy_party_id', $party->id)->get()->keyBy('point');
        $today = $this->desk->today($entity);

        return [
            ...$this->answer->partner($party), ...MarketAnswer::sheet(StrategyPartner::query()->with('thoseThatWent.changedBy')->where('strategy_party_id', $party->id)->first()), 'fit' => $this->partners->fit($who, $party),
            'checks' => array_map(static fn (string $point): array => MarketAnswer::check($point, $one = $checks->get($point), $one !== null && PartnerDesk::isInForce($one, $today)), StrategyPartnerCheck::POINTS),
        ];
    }
}
