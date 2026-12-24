<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Observation;
use App\Domain\Research\SourceKind;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Models\ResearchPageVersion;

/**
 * One place on the public web as it was read: its pages, what stood on them, and what can be told from that.
 *
 * It is what the pages say. A thing that is not on them may stand on a page nobody read, so none of the questions
 * here answers "no" where it can only answer "not seen".
 */
final readonly class SiteSeen
{
    public const PRODUCT = 'product';

    public const SERVICE = 'service';

    public const PLAN = 'plan';

    /** Two letters that many use who are not there. */
    private const NOT_A_PLACE = ['CO', 'IO', 'AI', 'ME', 'TV', 'FM', 'EU', 'CC', 'GG', 'SH', 'TO', 'LY', 'WS'];

    public string $host;

    public ?PublicPlace $place;

    public ReadWords $text;

    /** The headings and the names of things, where a word weighs more than one in a sentence. */
    public ReadWords $headings;

    /**
     * @param  non-empty-list<ResearchPageVersion>  $versions  the page that was asked for first
     * @param  list<Observation>  $facts
     */
    public function __construct(public array $versions, public array $facts)
    {
        $this->host = (string) $versions[0]->page->host->host;
        $this->place = PublicPlace::of($versions[0]->page->address);
        $names = array_merge(array_map(static fn (ResearchPageVersion $one): string => (string) $one->title, $versions), array_map(
            static fn (Observation $one): string => in_array($one->kind, ['name', 'title', 'category', 'path', 'brand'], true) ? (string) $one->value : '', $facts,
        ));
        $this->headings = ReadWords::of(implode(' . ', array_unique(array_filter($names))));
        $this->text = ReadWords::of(mb_substr(implode(' . ', array_map(static fn (ResearchPageVersion $one): string => (string) $one->wording, $versions)), 0, 80_000).' . '.$this->headings->text);
    }

    public function address(): string
    {
        return $this->place?->ownDomain() === null ? (string) $this->versions[0]->page->address : 'https://'.$this->host.'/';
    }

    /** @return array{0: string, 1: string} what they call themselves, and whether that is `their_word`, a `title` or only the `domain` */
    public function name(): array
    {
        // The company a page names as itself, and otherwise the name it gives its whole site.
        foreach ([static fn (Observation $one): string => $one->thing === 'organisation' && $one->kind === 'name' ? $one->about : '', static fn (Observation $one): string => $one->kind === 'site_name' ? (string) $one->value : ''] as $nameIn) {
            $said = array_count_values(array_filter(array_map(static fn (Observation $one): string => trim($nameIn($one)), $this->facts)));
            arsort($said);

            if ($said !== []) {
                return [mb_substr((string) array_key_first($said), 0, 300), 'their_word'];
            }
        }

        if ($this->place?->ownDomain() !== null) {
            return [(string) $this->place?->host, 'domain'];
        }

        $title = trim((string) $this->versions[0]->title);

        return $title === '' ? [$this->host, 'domain'] : [mb_substr($title, 0, 300), 'title'];
    }

    /** @return list<string> countries the pages name as their own, by their two letters */
    public function countries(): array
    {
        $end = strtoupper((string) substr((string) strrchr($this->host, '.'), 1));
        $said = [
            ...array_map(static fn (Observation $one): ?string => $one->place, $this->facts),
            ...array_map(static fn (ResearchPageVersion $one): ?string => $one->page->market, $this->versions),
            strlen($end) === 2 && ! in_array($end, self::NOT_A_PLACE, true) ? ($end === 'UK' ? 'GB' : $end) : null,
        ];
        $said = array_values(array_unique(array_filter($said)));
        sort($said);

        return $said;
    }

    /** @return list<string> what is sold here, of {@see self::PRODUCT}, {@see self::SERVICE} and {@see self::PLAN} */
    public function sells(): array
    {
        $things = array_column(array_map(static fn (Observation $one): array => ['thing' => $one->thing], array_filter(
            $this->facts, static fn (Observation $one): bool => in_array($one->kind, ['price', 'low_price', 'availability', 'offers'], true),
        )), 'thing');

        return array_values(array_filter([self::PRODUCT, self::SERVICE, self::PLAN], fn (string $kind): bool => ($kind === self::PRODUCT && in_array('product', $things, true))
            || ($kind === self::PLAN && in_array('app', $things, true))
            || $this->showsSigns('sold_'.$kind)));
    }

    public function showsSigns(string $of): bool
    {
        foreach (Vocabulary::signsOf($of) as $sign) {
            if ($this->text->holds(ReadWords::of($sign)->text)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Observation> the prices in one currency */
    public function pricesIn(string $currency): array
    {
        return array_values(array_filter($this->facts, static fn (Observation $one): bool => $one->kind === 'price' && $one->currency === $currency && $one->value !== null && $one->isSure()));
    }

    /** What a page calls the thing a fact is about: its name and the kind of thing it is. */
    public function calls(Observation $one): string
    {
        $its = array_filter($this->facts, static fn (Observation $any): bool => $any->versionId === $one->versionId && $any->item === $one->item && in_array($any->kind, ['name', 'category'], true));

        return implode(' . ', array_unique([$one->about, ...array_map(static fn (Observation $any): string => (string) $any->value, $its)]));
    }

    public function publisher(): string
    {
        return $this->versions[0]->page->host->kind ?? SourceKind::UNKNOWN;
    }

    /** @return list<int> */
    public function versionIds(): array
    {
        return array_map(static fn (ResearchPageVersion $one): int => (int) $one->id, $this->versions);
    }
}
