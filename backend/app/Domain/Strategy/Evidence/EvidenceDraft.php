<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use InvalidArgumentException;

/**
 * A piece of evidence before it is kept. Three days stand apart: when it happened, when somebody
 * published it, and when it was seen.
 */
final readonly class EvidenceDraft
{
    /**
     * @param  string  $kind  one of {@see EvidenceKind::ALL}
     * @param  array<string, mixed>  $source  what {@see EvidenceKind::NAMES} asks for the kind, and whatever else is known
     * @param  string  $standing  one of {@see Standing::ALL}
     * @param  Said|null  $said  what it says, where the center words it. What a person or a page wrote stands in `source.text`
     * @param  string|null  $value  a decimal, never a float
     * @param  string|null  $unit  `money`, `percent`, `count`, `kg` and so on
     * @param  string|null  $place  a country by its two letters
     * @param  string|null  $happenedFrom  a day, and so are the three below
     * @param  list<Said>  $limitations
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  int|null  $supersedes  the piece of evidence it corrects
     */
    public function __construct(
        public string $kind,
        public array $source,
        public string $standing,
        public ?Said $said = null,
        public ?string $value = null,
        public ?string $unit = null,
        public ?string $currency = null,
        public ?string $place = null,
        public ?string $happenedFrom = null,
        public ?string $happenedTo = null,
        public ?string $publishedOn = null,
        public ?string $freshUntil = null,
        public ?\DateTimeInterface $observedAt = null,
        public ?Confidence $confidence = null,
        public array $limitations = [],
        public array $needs = [],
        public ?int $supersedes = null,
    ) {
        Standing::known($standing);
        $names = EvidenceKind::NAMES[$kind] ?? throw new InvalidArgumentException("'{$kind}' is no kind of evidence.");
        $unsaid = array_diff($names, array_keys($source));

        if ($unsaid !== []) {
            throw new InvalidArgumentException("Evidence of the kind '{$kind}' does not say: ".implode(', ', $unsaid));
        }
    }

    /** The same evidence, however often it is found, whenever it is seen again. */
    public function digest(): string
    {
        $what = get_object_vars($this);
        unset($what['observedAt'], $what['freshUntil'], $what['confidence']);
        $what['said'] = $this->said?->toKept();
        $what['limitations'] = Said::allToKept($this->limitations);

        return hash('sha256', json_encode(self::inOrder($what), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }
}
