<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Identities;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;

/**
 * What was recalled, as a model would be given it: between the marks of quoted words, without names where the policy
 * says so. The preview shows this text and whoever words an answer sends this text, so that both are the same.
 */
final readonly class ToldToAModel
{
    /**
     * @param  list<array{key: string, layer: string, text: string, flags: list<string>, names_taken_out: bool}>  $items
     * @param  string  $classification  the most sensitive of what is in it
     */
    private function __construct(public array $items, public string $text, public string $classification, public bool $isMinimised, public ?Minimiser $minimiser) {}

    /** @param  list<Known>  $known */
    public static function of(array $known, WorkforceOffice $office, string $language, OutboundPolicy $policy): self
    {
        $minimiser = $policy->protectedMode() ? new Minimiser : null;

        // The names the office knows its own companies by. What a person wrote besides is theirs to leave out.
        foreach ($minimiser === null ? [] : Identities::ofCompanies(LegalEntity::query()->whereKey($office->companyIds())->get()) as $name) {
            $minimiser->learn($name['kind'], $name['id'], $name['name']);
        }

        $items = [];

        foreach ($known as $one) {
            [$about, $text] = $language === 'ar' ? [$one->aboutAr ?? $one->about, $one->textAr ?? $one->text] : [$one->about, $one->text];
            $plain = trim(($about === '' || $one->layer === 'person' ? '' : $about.': ').$text);
            $scrubbed = Minimiser::scrubContacts($minimiser?->apply($plain) ?? $plain);
            [$said] = Quoted::defuse($scrubbed);
            $items[] = ['key' => $one->key, 'layer' => $one->layer, 'text' => $said, 'flags' => Quoted::scan($plain), 'names_taken_out' => $scrubbed !== $plain];
        }

        $marks = array_map(static fn (Known $one): string => implode(' ', array_filter([$one->layer, $one->standing, $one->asOf, $one->outOfDate])), $known);
        $text = $items === [] ? '' : Quoted::envelope('what the office remembers', 'Each line: where it stands, how sure it is and of which day, then what it says.',
            implode("\n", array_map(static fn (array $its, string $mark): string => '- ['.$mark.'] '.$its['text'], $items, $marks)));

        return new self($items, $text, Classification::highest([Classification::PUBLIC, ...array_map(self::classOf(...), $known)]), $minimiser !== null, $minimiser);
    }

    private static function classOf(Known $one): string
    {
        return match (true) {
            $one->layer === 'public' => Classification::PUBLIC,
            $one->restsOn !== [] => Classification::CONFIDENTIAL,
            default => Classification::INTERNAL,
        };
    }
}
