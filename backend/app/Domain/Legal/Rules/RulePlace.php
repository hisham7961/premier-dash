<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Derived\StateInTheBooks;
use App\Domain\Support\ReadOnce;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use WeakMap;

/**
 * The place whose rule is asking, and how the place of a recorded fact stands to it.
 *
 * How a company is classified for tax holds in the country it was recorded for and says nothing
 * about the next one, so a rule reads what was recorded for its own place and never what was
 * recorded elsewhere. A country's classification holds in its emirates and states too. A fact of one
 * emirate is a fact inside the country, and only a list of things may take it in.
 *
 * The federal level of a country is that country: what is recorded for the United States is what a
 * federal rule asks for.
 */
final class RulePlace
{
    /** @var WeakMap<Jurisdiction|LegalRuleVersion, self|null>|null One for each asker, so a walk over the rules of a place reads it once. */
    private static ?WeakMap $read = null;

    /** Its two letters, or null for a group of countries. */
    public readonly ?string $country;

    /** @var array<string, int> this place and those above it, by code, with how many steps up each is */
    private readonly array $above;

    /** @var array<string, array{0: string|null, 1: bool}>|null every place, by code: the one it lies in, and whether it is a federal level */
    private ?array $register = null;

    private function __construct(Jurisdiction $place)
    {
        $above = [];
        $steps = 0;

        foreach ($place->lineage() as $node) {
            $above[self::written((string) $node->code)] = $steps;
            $steps += $node->level === 'federal' ? 0 : 1;
        }

        $this->above = $above;
        $this->country = self::written((string) $place->country_code) ?: null;
    }

    /** The place of whoever asks, or null for a version whose rule belongs to no place. */
    public static function of(Jurisdiction|LegalRuleVersion $asking): ?self
    {
        self::$read ??= new WeakMap;

        if (! isset(self::$read[$asking])) {
            $place = $asking instanceof Jurisdiction ? $asking : self::ofItsPack($asking);
            self::$read[$asking] = $place === null ? null : new self($place);
        }

        return self::$read[$asking];
    }

    public function code(): string
    {
        return (string) array_key_first($this->above);
    }

    /** @return list<string> this place and everything it lies in, by code, nearest first */
    public function codes(): array
    {
        return array_map(strval(...), array_keys($this->above));
    }

    /** The state it is or lies in, by its code, as the address of a customer could name it. */
    public function state(): ?string
    {
        foreach (array_keys($this->above) as $code) {
            if (StateInTheBooks::of((string) $code) !== null) {
                return (string) $code;
            }
        }

        return null;
    }

    /** How many places up this one is: 0 for the place itself, null where it does not lie above it. */
    public function stepsUpTo(string $code): ?int
    {
        $code = self::written($code);

        if (isset($this->above[$code])) {
            return $this->above[$code];
        }

        [$within, $isFederal] = $this->lookedUp($code) ?? [null, false];

        return $isFederal ? ($this->above[$within ?? ''] ?? null) : null;
    }

    /** Whether that place lies inside this one. */
    public function contains(string $code): bool
    {
        $at = $this->lookedUp(self::written($code))[0] ?? null;

        // The register is a few levels deep. A bound, and not a trust in there being no circle.
        for ($step = 0; $at !== null && $step < 12; $step++) {
            if (($this->above[$at] ?? null) === 0) {
                return true;
            }

            $at = $this->lookedUp($at)[0] ?? null;
        }

        return false;
    }

    /** Read beside the version and not onto it: a relation loaded here would be served with it. */
    private static function ofItsPack(LegalRuleVersion $version): ?Jurisdiction
    {
        return ReadOnce::of('the place of rule '.$version->legal_rule_id, static fn (): ?Jurisdiction => Jurisdiction::query()
            ->whereIn('id', CountryPack::query()->select('jurisdiction_id')->whereIn(
                'id', LegalRule::query()->select('country_pack_id')->whereKey($version->legal_rule_id),
            ))->first());
    }

    /** @return array{0: string|null, 1: bool}|null null for a code that is not on the register */
    private function lookedUp(string $code): ?array
    {
        if ($this->register === null) {
            $places = Jurisdiction::query()->get(['id', 'code', 'parent_id', 'level'])->keyBy('id');
            $this->register = [];

            foreach ($places as $place) {
                $within = $place->parent_id === null ? null : $places->get($place->parent_id)?->code;
                $this->register[self::written((string) $place->code)] = [
                    $within === null ? null : self::written((string) $within), $place->level === 'federal',
                ];
            }
        }

        return $this->register[$code] ?? null;
    }

    private static function written(string $code): string
    {
        return mb_strtoupper(trim($code));
    }
}
