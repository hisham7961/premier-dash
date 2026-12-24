<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Ports\ProofOfARight;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\StrategyBrandRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The brands of one company and what it is to each of them.
 *
 * That a company sells a brand says nothing of a right to it: a role is entered by a person, for a place and
 * for days, and is proven only by a paper or a registration of the compliance center. A brand of the same
 * name in another company is another row, and neither learns of the other.
 */
final readonly class BrandBook
{
    public function __construct(private RegisterDesk $desk, private EvidenceDesk $evidence, private KnowsTheRegister $register) {}

    /**
     * @param  array{name: string, name_ar?: string|null, product_brand_id?: int|null, note?: string|null}  $said
     * @param  list<EvidenceDraft>  $evidence
     * @param  list<Said>  $why
     * @param  list<string>  $needs
     * @return array{0: StrategyBrand, 1: bool} the row, and whether it is new
     */
    public function enter(LegalEntity $company, array $said, string $origin, ?User $by, array $evidence = [], array $why = [], array $needs = [], bool $isPublic = false): array
    {
        $folded = self::folded($said['name']);

        return DB::transaction(function () use ($company, $said, $origin, $by, $evidence, $why, $needs, $isPublic, $folded): array {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $known = $this->known($company, $said['product_brand_id'] ?? null, $folded);

            if ($known !== null) {
                $known->product_brand_id === null && isset($said['product_brand_id']) ? $known->update(['product_brand_id' => $said['product_brand_id']]) : null;
                $this->desk->rests($company, $known, $evidence);

                return [$known, false];
            }

            $row = new StrategyBrand([
                'name' => $said['name'], 'name_ar' => $said['name_ar'] ?? null, 'folded' => $folded, 'product_brand_id' => $said['product_brand_id'] ?? null,
                'note' => $said['note'] ?? null, 'origin' => $origin, 'why' => Said::allToKept($why), 'needs' => $needs,
            ]);

            return [$this->desk->enter($company, $row, $by, $evidence, $isPublic), true];
        });
    }

    public function known(LegalEntity $company, ?int $ofTheBooks, string $folded): ?StrategyBrand
    {
        $rows = StrategyBrand::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
            ->where(static fn ($some) => $some->where('folded', $folded)->when($ofTheBooks !== null, static fn ($more) => $more->orWhere('product_brand_id', $ofTheBooks)))->get();

        return $rows->firstWhere('product_brand_id', $ofTheBooks ?? -1) ?? $rows->first();
    }

    public static function folded(string $name): string
    {
        return mb_substr(WhatIsOurs::folded([$name])[0] ?? mb_strtolower(trim($name)), 0, 255);
    }

    /**
     * Say what the company is to a brand in a place.
     *
     * @param  array{role: string, country?: string|null, valid_from?: string|null, valid_to?: string|null, proof_type?: string|null, proof_id?: int|null, note?: string|null}  $said
     * @return array{0: StrategyBrandRole|null, 1: list<string>}
     */
    public function giveRole(LegalEntity $company, StrategyBrand $brand, array $said, User $by): array
    {
        $country = $said['country'] ?? null;
        $proof = isset($said['proof_id']) ? $this->register->proof($company, (string) ($said['proof_type'] ?? ''), $said['proof_id'], $by) : null;
        $problems = array_keys(array_filter([
            'confirm_it_first' => $brand->state !== StrategyBrand::CONFIRMED,
            'country_unknown' => $country !== null && ! CountryCodes::known($country),
            'ends_before_it_begins' => isset($said['valid_from'], $said['valid_to']) && $said['valid_to'] < $said['valid_from'],
            // Somebody else's paper and one that is not there are told in the same words.
            'proof_not_found' => isset($said['proof_id']) && $proof === null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($company, $brand, $said, $country, $proof, $by): array {
            StrategyBrand::query()->whereKey($brand->id)->lockForUpdate()->firstOrFail();
            $same = $brand->roles()->whereNull('withdrawn_at')->where('role', $said['role'])->where('country', $country)->get()
                ->first(static fn (StrategyBrandRole $one): bool => self::overlap($one, $said['valid_from'] ?? null, $said['valid_to'] ?? null));

            if ($same !== null) {
                return [null, ['said_already']];
            }

            $role = $brand->roles()->create([
                'legal_entity_id' => $company->id, 'role' => $said['role'], 'country' => $country, 'valid_from' => $said['valid_from'] ?? null, 'valid_to' => $said['valid_to'] ?? null,
                'legal_document_id' => $proof?->type === ProofOfARight::DOCUMENT ? $proof->id : null, 'legal_entity_registration_id' => $proof?->type === ProofOfARight::REGISTRATION ? $proof->id : null,
                'note' => $said['note'] ?? null, 'stated_by' => $by->id,
            ]);
            $this->rests($company, $role, $brand, $proof, $by);
            $this->desk->note($brand, 'role_given', $by, ['role' => ['from' => null, 'to' => $said['role']], 'country' => ['from' => null, 'to' => $country]]);

            return [$role, []];
        });
    }

    /**
     * Name the paper that proves a role, or say on which day it ended.
     *
     * @param  array{proof_type?: string, proof_id?: int, valid_to?: string|null}  $said
     * @return list<string>
     */
    public function mendRole(LegalEntity $company, StrategyBrand $brand, StrategyBrandRole $role, array $said, User $by): array
    {
        $proof = isset($said['proof_id']) ? $this->register->proof($company, (string) ($said['proof_type'] ?? ''), $said['proof_id'], $by) : null;
        $problems = array_keys(array_filter([
            'proof_not_found' => isset($said['proof_id']) && $proof === null,
            'does_not_hold' => $role->withdrawn_at !== null,
            'ends_before_it_begins' => isset($said['valid_to']) && $role->valid_from !== null && $said['valid_to'] < $role->valid_from->toDateString(),
        ]));

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($company, $brand, $role, $said, $proof, $by): void {
            $changes = [];

            if ($proof !== null) {
                $role->fill([
                    'legal_document_id' => $proof->type === ProofOfARight::DOCUMENT ? $proof->id : null,
                    'legal_entity_registration_id' => $proof->type === ProofOfARight::REGISTRATION ? $proof->id : null,
                ]);
                $changes['is_proven'] = ['from' => false, 'to' => true];
                $this->rests($company, $role, $brand, $proof, $by);
            }

            if (array_key_exists('valid_to', $said)) {
                $changes['valid_to'] = ['from' => $role->valid_to?->toDateString(), 'to' => $said['valid_to']];
                $role->valid_to = $said['valid_to'];
            }

            $role->save();
            $this->desk->note($brand, 'role_changed', $by, $changes);
        });

        return [];
    }

    /** @return list<string> */
    public function takeRoleBack(StrategyBrand $brand, StrategyBrandRole $role, User $by, ?string $because): array
    {
        if ($role->withdrawn_at !== null) {
            return ['does_not_hold'];
        }

        DB::transaction(function () use ($brand, $role, $by, $because): void {
            $role->update(['withdrawn_at' => now(), 'withdrawn_by' => $by->id]);
            $this->desk->note($brand, 'role_taken_back', $by, ['role' => ['from' => $role->role, 'to' => null], 'country' => ['from' => $role->country, 'to' => null]], $because);
        });

        return [];
    }

    private function rests(LegalEntity $company, StrategyBrandRole $role, StrategyBrand $brand, ?ProofOfARight $proof, User $by): void
    {
        $draft = $proof === null
            ? new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => $brand->name.': '.trans("strategy_know.roles.{$role->role}", [], $by->locale === 'en' ? 'en' : 'ar'), 'by' => (int) $by->id], Standing::OWNER_STATED, place: $role->country)
            : new EvidenceDraft(EvidenceKind::LEGAL_REFERENCE, ['type' => $proof->type, 'id' => $proof->id, 'version' => $proof->version, 'link' => $proof->link], Origin::standing(Origin::REGISTER),
                said: Said::of('strategy_know.proof.'.$proof->type, ['title' => $proof->title]), place: $role->country, freshUntil: $proof->until, needs: $proof->needs);
        $kept = $this->evidence->keep($company, $draft);
        $this->evidence->attach($role, $kept, EvidenceKind::SUPPORTS);
        $this->evidence->attach($brand, $kept, EvidenceKind::SUPPORTS);
    }

    private static function overlap(StrategyBrandRole $one, ?string $from, ?string $to): bool
    {
        return ($to === null || $one->valid_from === null || $one->valid_from->toDateString() <= $to)
            && ($from === null || $one->valid_to === null || $one->valid_to->toDateString() >= $from);
    }
}
