<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

/**
 * What somebody wants to know: a kind of thing, for which part of the business, where, in which languages,
 * from which addresses on, and how far it may go.
 */
final readonly class Aim
{
    /** The most one run may take, whoever asks. What the budget of the company allows is asked beside it. */
    public const MOST = ['searches' => 20, 'pages' => 100, 'sites' => 30, 'renders' => 10];

    /** What a run is given where nobody says otherwise. */
    public const USUAL = ['searches' => 8, 'pages' => 40, 'sites' => 12, 'renders' => 3];

    /** @var array<string, int> */
    public array $limits;

    /**
     * @param  string  $kind  one of {@see AimKind::ALL}
     * @param  list<string>  $about  keys of statements of the profile, `brand:12`. None is all that may be named
     * @param  list<string>  $countries  two letters. None is where the company is or wants to be
     * @param  list<string>  $languages  `ar`, `en`
     * @param  list<string>  $words  typed by a person
     * @param  list<string>  $seeds  public addresses to begin with
     * @param  array<string, int>  $limits  of {@see self::MOST}
     */
    public function __construct(
        public string $kind,
        public array $about = [],
        public array $countries = [],
        public array $languages = ['ar', 'en'],
        public array $words = [],
        public array $seeds = [],
        array $limits = [],
    ) {
        if (! in_array($kind, AimKind::ALL, true)) {
            throw new \InvalidArgumentException("Nobody looks for '{$kind}'.");
        }

        $asked = array_intersect_key($limits, self::MOST) + self::USUAL;
        $this->limits = array_map(static fn (string $unit): int => max($unit === 'renders' || $unit === 'searches' ? 0 : 1, min(self::MOST[$unit], $asked[$unit])), array_combine(array_keys(self::MOST), array_keys(self::MOST)));
    }

    /** The same question however it was ordered. How far it may go is no part of it. */
    public function digest(): string
    {
        $what = $this->toKept();
        unset($what['limits']);
        $what = array_map(static function (mixed $one): mixed {
            if (is_array($one)) {
                $one = array_values(array_unique(array_map(mb_strtolower(...), $one)));
                sort($one);
            }

            return $one;
        }, $what);

        return hash('sha256', json_encode($what, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        return new self(...$kept);
    }
}
