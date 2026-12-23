<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Access\AuditLogger;
use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Holding;
use App\Models\ConsolidationContact;
use App\Models\ConsolidationGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The contacts that may be a company of the group, for a person to say once which one each is.
 *
 * What was said holds for the whole group and until the contact is given another name or tax number.
 * It can be said anew, and the trail keeps every time it was.
 */
final readonly class ContactDesk
{
    public function __construct(private Holding $holding, private KnownPartners $partners, private Governing $governing, private AuditLogger $audit) {}

    /**
     * The ones nobody settled first, by name, and then what was settled, the newest first.
     *
     * @return list<array{id: int, name: string, in: list<int>, may_be: list<int>, signs: list<string>, settled: ConsolidationContact|null, holds: bool}>
     */
    public function of(ConsolidationGroup $group): array
    {
        $this->partners->forget();
        $settled = ConsolidationContact::query()->where('consolidation_group_id', $group->id)->with('settler:id,name,deleted_at')->orderByDesc('settled_at')->orderByDesc('id')->get()->keyBy('partner_id');
        $open = [];

        foreach ($this->partners->open((int) $group->id, $this->holding->of($group)) as $company => $contacts) {
            foreach ($contacts as $contact) {
                $id = $contact['partner'];
                $one = $open[$id] ?? ['id' => $id, 'name' => $contact['name'], 'in' => [], 'may_be' => [], 'signs' => [], 'settled' => $settled->get($id), 'holds' => false];
                $one['in'][] = $company;
                $one['may_be'] = array_values(array_unique([...$one['may_be'], ...$contact['may_be']]));
                $one['signs'] = array_values(array_unique([...$one['signs'], ...$contact['signs']]));
                $open[$id] = $one;
            }
        }

        uasort($open, static fn (array $a, array $b): int => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);
        $rest = $settled->diffKeys($open);
        $names = DB::table('partners')->whereIn('id', $rest->keys())->get(['id', 'name', 'vat'])->keyBy('id');

        return [...array_values($open), ...$rest->map(static fn (ConsolidationContact $one): array => [
            'id' => (int) $one->partner_id, 'name' => (string) $names[$one->partner_id]->name, 'in' => [], 'may_be' => [], 'signs' => [], 'settled' => $one,
            'holds' => hash_equals((string) $one->contact_digest, KnownPartners::digestOf($names[$one->partner_id]->name, $names[$one->partner_id]->vat)),
        ])->values()->all()];
    }

    /**
     * @param  int|null  $is  the company it is, or null for none of the group's
     * @return list<string>
     */
    public function settle(ConsolidationGroup $group, User $by, int $contact, ?int $is, string $note): array
    {
        $stops = $this->holding->stopsChanging($group);

        if ($stops !== []) {
            return $stops;
        }

        $one = collect($this->of($group))->firstWhere('id', $contact);

        $problem = match (true) {
            $one === null => 'unknown:contact',
            $is !== null && ! in_array($is, $group->companyIds(), true) => 'company_not_of_the_group',
            $is !== null && isset($this->governing->copies((int) $group->id)[$is]) => 'name_the_one_that_counts',
            default => null,
        };

        if ($problem !== null) {
            return [$problem];
        }

        $said = DB::table('partners')->where('id', $contact)->first(['name', 'vat']);

        DB::transaction(function () use ($group, $by, $contact, $is, $note, $said): void {
            // One at a time for a group, so that two people settling one contact do not leave two answers.
            ConsolidationGroup::query()->whereKey($group->id)->lockForUpdate()->first();
            $kept = ConsolidationContact::query()->updateOrCreate(
                ['consolidation_group_id' => $group->id, 'partner_id' => $contact],
                ['is_company_id' => $is, 'note' => $note, 'contact_digest' => KnownPartners::digestOf($said->name, $said->vat), 'settled_by' => $by->id, 'settled_at' => now()],
            );
            $this->audit->log('finance.consolidation.contact_settled', $kept, [], ['group' => (int) $group->id, 'contact' => $contact, 'company' => $is], $by, (int) $group->company_id);
        });

        $this->partners->forget();

        return [];
    }
}
