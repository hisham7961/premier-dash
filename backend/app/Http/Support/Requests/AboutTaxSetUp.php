<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Tax\TaxCategory;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;

/**
 * What is asked about how tax is set up: a company's settings, its registrations, and a register turned
 * off or on. Each thing is said as it was and as it would be, because the difference is what is decided.
 */
final class AboutTaxSetUp implements SaysWhatIsAsked
{
    /** What of a registration is said, in the order it is read. */
    private const OF_A_REGISTRATION = [
        'status', 'number', 'jurisdiction_id', 'authority_id', 'registered_on', 'effective_from', 'effective_to',
        'filing_frequency', 'filing_period_days', 'filing_periods_from', 'group_registration', 'notes',
    ];

    private const OF_A_COMPANY = [
        'registration_state', 'registration_number', 'registered_from', 'registered_until', 'enabled_categories', 'reports_visible',
    ];

    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::TAX_SETTINGS_CHANGE => $this->company($asked, $said),
            ApprovalOperation::TAX_REGISTRATION_CHANGE => $this->registration($asked, $said),
            ApprovalOperation::TAX_REGISTER_SWITCH => $this->register($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function company(array $asked, Said $said): void
    {
        [$from, $to] = [(array) ($asked['from'] ?? []), (array) ($asked['to'] ?? [])];

        if (($asked['tax_id'] ?? null) !== null) {
            $said->typed('tax', $asked['tax'] ?? null)
                ->moved('return_line', $from['category'] ?? null, $to['category'] ?? null, static fn (mixed $value) => $said->words('return_line', self::line((string) $value)))
                ->typed('note', $asked['note'] ?? null);

            return;
        }

        $said->words('about', Said::both('tax_settings_of_a_company'));
        $this->fields(self::OF_A_COMPANY, $from, $to, $said, false);
    }

    /** @param array<string, mixed> $asked */
    private function registration(array $asked, Said $said): void
    {
        [$from, $to] = [(array) ($asked['from'] ?? []), (array) ($asked['to'] ?? [])];

        if (($asked['about'] ?? null) === 'number') {
            $said->words('about', Said::both('tax_number_of_a_company'));
            $this->fields(['tax_identification_number'], $from, $to, $said, false);
        } else {
            $new = ($asked['registration_id'] ?? null) === null;
            $said->from('about', 'legal_entities.registration_kinds', $asked['kind'] ?? null)
                ->words('does', Said::both($new ? 'registration_would_be_added' : 'registration_would_change'));
            $this->fields(self::OF_A_REGISTRATION, $from, $to, $said, $new);
        }

        $said->day('takes_effect', $asked['effective_on'] ?? null)
            ->words('correction', ($asked['correction'] ?? false) === true ? Said::both('it_was_written_down_wrongly') : null)
            ->code('how_known', 'how_known', $asked['provenance'] ?? null)
            ->typed('note', $asked['source_note'] ?? null)
            ->typed('why', $asked['reason'] ?? null)
            ->record('decision', 'governance_act', $asked['caused_by_act_id'] ?? null)
            ->items('papers', ($asked['evidence_document_id'] ?? null) === null ? [] : $said->papers([['id' => $asked['evidence_document_id'], 'version' => null]]));
    }

    /** @param array<string, mixed> $asked */
    private function register(array $asked, Said $said): void
    {
        $part = CapabilityRegister::find((string) ($asked['module'] ?? ''))?->called();
        $place = ($asked['jurisdiction_id'] ?? null) === null ? null : Jurisdiction::query()->find($asked['jurisdiction_id']);
        $standing = static fn (mixed $on): array => Said::both(match ($on) {
            true => 'turned_on', false => 'turned_off', default => 'as_for_the_others'
        });

        $said->words('about', $part)
            ->words('place', AboutTheLaw::named($place));

        if (($asked['legal_entity_id'] ?? null) === null && $place === null) {
            $said->words('covers', Said::both('every_company'));
        }

        foreach (['before' => $asked['from'] ?? null, 'after' => $asked['to'] ?? null] as $side => $on) {
            $said->onThe($side, static fn (): Said => $said->words('standing_of_it', $standing($on)));
        }

        $said->words('estimates', ($asked['stops_estimates'] ?? false) === true ? Said::both('estimates_stop') : null)
            ->words('stays', ($asked['to'] ?? null) === false ? Said::both('what_is_owed_stays') : null)
            ->typed('why', $asked['reason'] ?? null);
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @param  bool  $new  nothing stood there before, so what is given is said once
     */
    private function fields(array $fields, array $from, array $to, Said $said, bool $new): void
    {
        foreach ($fields as $field) {
            if (! array_key_exists($field, $to)) {
                continue;
            }

            $say = fn (mixed $value): Said => $this->value($field, $value, $said);
            $new ? $say($to[$field]) : $said->moved($field, $from[$field] ?? null, $to[$field], $say);
        }
    }

    private function value(string $field, mixed $value, Said $said): Said
    {
        return match ($field) {
            'registration_state' => $said->code($field, 'registration_state', $value),
            'status' => $said->from($field, 'legal_entities.registration_statuses', $value),
            'jurisdiction_id' => $said->words($field, AboutTheLaw::named(Jurisdiction::query()->find($value))),
            'authority_id' => $said->words($field, AboutTheLaw::named(LegalAuthority::query()->find($value))),
            'registered_on', 'effective_from', 'effective_to', 'filing_periods_from', 'registered_from', 'registered_until' => $said->day($field, $value),
            'filing_frequency' => $said->from($field, 'legal_entities.filing_frequencies', $value),
            'filing_period_days' => $said->count($field, $value),
            'group_registration', 'reports_visible' => $said->words($field, Said::both($value === true ? 'yes' : 'no')),
            'enabled_categories' => $said->items($field, array_map(self::line(...), array_map(strval(...), (array) $value))),
            default => $said->typed($field, $value),
        };
    }

    /** @return array{en: string, ar: string} */
    private static function line(string $category): array
    {
        return ['en' => TaxCategory::label($category), 'ar' => TaxCategory::labelAr($category)];
    }
}
