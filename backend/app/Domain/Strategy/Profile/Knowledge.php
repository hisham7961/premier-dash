<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\User;
use InvalidArgumentException;
use JsonSerializable;

/**
 * What is known about one company, in one approved version that nobody can change.
 *
 * Whatever the center works out begins with one of these and never with a company alone, and keeps
 * `versionId` beside what it made. A company nobody has described yet has version 0: nothing in it, and
 * gaps that say what is missing.
 */
final readonly class Knowledge implements JsonSerializable
{
    /** @var array<string, list<Statement>> */
    private array $sections;

    /**
     * @param  int|null  $versionId  of `strategy_profile_versions`, null for version 0
     * @param  array<string, list<Statement>>  $sections  by {@see Section}
     * @param  list<string>  $withheld  the sections of which something was left out for this reader
     * @param  PublicNow|null  $public  who is asked whether a mark still stands. Without it nothing may be named outside
     */
    public function __construct(
        public LegalEntity $company,
        public ?int $versionId,
        public int $version,
        public string $digest,
        array $sections = [],
        public array $withheld = [],
        private ?PublicNow $public = null,
    ) {
        if (array_diff(array_keys($sections), Section::ALL) !== []) {
            throw new InvalidArgumentException('A profile has no such section: '.implode(', ', array_diff(array_keys($sections), Section::ALL)));
        }

        $this->sections = $sections + array_fill_keys(Section::ALL, []);
    }

    public static function none(LegalEntity $company): self
    {
        return new self($company, null, 0, self::digestOf([]));
    }

    public function isWritten(): bool
    {
        return $this->version > 0;
    }

    /** @return list<Statement> */
    public function section(string $section): array
    {
        return $this->sections[$section] ?? throw new InvalidArgumentException("A profile has no section '{$section}'.");
    }

    /** @return array<string, list<Statement>> every one of them that says something */
    public function sections(): array
    {
        return array_filter($this->sections);
    }

    /** @return list<Statement> */
    public function identity(): array
    {
        return $this->section(Section::IDENTITY);
    }

    /** @return list<Statement> */
    public function activities(): array
    {
        return $this->section(Section::ACTIVITIES);
    }

    /** @return list<Statement> */
    public function brands(): array
    {
        return $this->section(Section::BRANDS);
    }

    /** @return list<Statement> */
    public function offers(): array
    {
        return $this->section(Section::OFFERS);
    }

    /**
     * @param  string|null  $state  `present` or `planned`, or null for both
     * @return list<Statement>
     */
    public function markets(?string $state = null): array
    {
        return array_values(array_filter(
            $this->section(Section::MARKETS),
            static fn (Statement $one): bool => $state === null || (is_array($one->value) && ($one->value['state'] ?? null) === $state),
        ));
    }

    /** @return list<string> the countries of these markets, each once */
    public function countries(?string $state = null): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (Statement $one): ?string => (is_array($one->value) ? $one->value['country'] ?? null : null) ?? $one->market, $this->markets($state),
        ))));
    }

    /** @return list<Statement> */
    public function segments(): array
    {
        return $this->section(Section::SEGMENTS);
    }

    /** @return list<Statement> */
    public function channels(): array
    {
        return $this->section(Section::CHANNELS);
    }

    /** @return list<Statement> */
    public function positioning(): array
    {
        return $this->section(Section::POSITIONING);
    }

    /** @return list<Statement> */
    public function goals(): array
    {
        return $this->section(Section::GOALS);
    }

    /** @return list<Statement> */
    public function limits(): array
    {
        return $this->section(Section::LIMITS);
    }

    /** @return list<Statement> */
    public function exclusions(): array
    {
        return $this->section(Section::EXCLUSIONS);
    }

    /** @return list<Statement> */
    public function assets(): array
    {
        return $this->section(Section::ASSETS);
    }

    /** @return list<Statement> */
    public function aliases(): array
    {
        return $this->section(Section::ALIASES);
    }

    /** @return list<Statement> */
    public function operations(): array
    {
        return $this->section(Section::OPERATIONS);
    }

    /**
     * What is missing, unknown or said in two ways. Something this reader may not see is told as that and
     * never as missing.
     *
     * @return list<Gap>
     */
    public function gaps(): array
    {
        $gaps = [];

        foreach (Section::ALL as $section) {
            $gaps = [...$gaps, ...$this->gapsOf($section)];
        }

        return $gaps;
    }

    public function isReadyFor(string $purpose): Readiness
    {
        $stands = array_merge(...array_map($this->whatIsLacking(...), Purpose::cannotDoWithout($purpose)));
        $broad = array_merge(...array_map($this->whatIsLacking(...), Purpose::isBroadWithout($purpose)));

        return new Readiness($purpose, match (true) {
            $stands !== [] => Readiness::MISSING,
            $broad !== [] => Readiness::EXPLORATORY,
            default => Readiness::READY,
        }, [...$stands, ...$broad]);
    }

    /**
     * The words that may be sent to somebody outside, such as a search: those this version may name, as far as
     * their marks still stand at the moment they are asked for.
     *
     * @return list<PublicTerm>
     */
    public function publicTerms(string $language): array
    {
        $terms = [];

        foreach ($this->sections as $section => $statements) {
            foreach ($statements as $one) {
                $name = $one->isPublic && $one->needs === [] && $one->saysSomething() ? $one->name($language) : null;

                if ($name !== null) {
                    $terms[] = new PublicTerm($name, $language, $section, $one->key, $one->market);
                }
            }
        }

        return $terms === [] || $this->public === null ? [] : $this->public->among($this->company, $terms);
    }

    /** The same without the statements this reader may not see, and with the sections they were in. */
    public function without(User $reader): self
    {
        $sections = [];
        $withheld = $this->withheld;

        foreach ($this->sections as $section => $statements) {
            $sections[$section] = array_values(array_filter($statements, fn (Statement $one): bool => $this->mayRead($reader, $one)));

            if (count($sections[$section]) !== count($statements)) {
                $withheld[] = $section;
            }
        }

        return new self($this->company, $this->versionId, $this->version, $this->digest, $sections, array_values(array_unique($withheld)), $this->public);
    }

    /**
     * Over what the profile says and not over how it was found.
     *
     * @param  array<string, list<Statement>>  $sections
     */
    public static function digestOf(array $sections): string
    {
        $kept = array_map(static fn (array $statements): array => array_map(static fn (Statement $one): array => $one->toKept(), $statements), array_filter($sections));
        ksort($kept);

        return hash('sha256', json_encode($kept, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'version' => $this->version, 'version_id' => $this->versionId, 'digest' => $this->digest,
            'sections' => $this->sections, 'gaps' => $this->gaps(), 'withheld' => $this->withheld,
        ];
    }

    private function mayRead(User $reader, Statement $one): bool
    {
        foreach ($one->needs as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, (int) $this->company->id)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<Gap> */
    private function gapsOf(string $section): array
    {
        $gaps = in_array($section, $this->withheld, true) ? [new Gap($section, Gap::WITHHELD)] : [];

        if ($this->sections[$section] === []) {
            return $gaps !== [] || in_array($section, Section::MAY_BE_NONE, true) ? $gaps : [new Gap($section, Gap::MISSING)];
        }

        foreach ($this->sections[$section] as $one) {
            if (! $one->saysSomething()) {
                $gaps[] = new Gap($section, $one->standing === Standing::CONFLICTING ? Gap::CONFLICTING : Gap::UNKNOWN, $one->key);
            }
        }

        return $gaps;
    }

    /**
     * One statement that holds is enough for a purpose, whatever else about the section is open.
     *
     * @return list<Gap>
     */
    private function whatIsLacking(string $section): array
    {
        foreach ($this->sections[$section] as $one) {
            if ($one->saysSomething()) {
                return [];
            }
        }

        return $this->gapsOf($section);
    }
}
