<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Strategy\Contracts\Severity;
use Carbon\CarbonImmutable;

/** What one question came to, on its way to the incident it belongs to. */
final readonly class Finding
{
    /**
     * @param  array{en: string, ar: string}  $titled
     * @param  array{en: string, ar: string}  $told
     * @param  array{en: string, ar: string}  $method
     * @param  array{said: array{en: string, ar: string}|null, where: array<string, mixed>|null}|null  $lookAt  what to look at, and the page with the records
     * @param  array<string, mixed>  $figures
     * @param  array<string, string>  $limits
     * @param  list<array{en: string, ar: string}>  $limitations
     * @param  list<string>  $needs
     * @param  list<array{id: string, part: string, on: string|null, came_to: string|null}>  $events  which times of its matter these are, where
     *                                                                                                one matter comes more than once: each is told once
     * @param  float  $size  how much there is of it, to know when it became another matter than the one that was judged
     */
    public function __construct(
        public Question $question,
        public string $severity,
        public string $direction,
        public array $titled,
        public array $told,
        public array $method,
        public ?array $lookAt,
        public array $figures,
        public array $limits,
        public array $limitations,
        public array $needs,
        public ?string $subject,
        public DateRange $days,
        public ?CarbonImmutable $asOf = null,
        public ?int $bookId = null,
        public ?string $book = null,
        public array $events = [],
        public float $size = 0.0,
    ) {}

    /**
     * @param  array<string, string>  $limits
     * @param  list<string>  $needs
     */
    public static function of(Question $question, Insight $found, array $limits, array $needs, DateRange $days, ?CarbonImmutable $asOf, ?int $bookId, ?string $book): self
    {
        $period = $found->period;

        return new self(
            $question, self::severity($question, $found->severity), $found->direction, $found->title, $found->body,
            $found->method ?? ['en' => '', 'ar' => ''], $found->action === null && $found->where === null ? null : ['said' => $found->action, 'where' => $found->where], $found->figures, $limits, array_values(array_filter($found->limitations, is_array(...))),
            $needs, $question->forEach ? $found->subject : null, isset($period['start'], $period['end']) ? DateRange::of($period['start'], $period['end']) : $days,
            $asOf, $bookId, $book, array_map(static fn (array $one): array => ['id' => $one['id'], 'part' => $question->key, 'on' => $one['on'], 'came_to' => null], $found->happened), abs($found->weight),
        );
    }

    /** Good news is counted and is no incident: sales that went up need nobody to look into them. */
    public static function isGoodNews(Question $question, Insight $found): bool
    {
        return ($question->badWhen !== null && $found->direction !== $question->badWhen)
            || (! $question->isAChance && $found->severity === Insight::INFORMATIONAL);
    }

    /** One incident for one thing: the company, who watches, whom or what it is about, and what is wrong. */
    public function key(int $company): string
    {
        return hash('sha256', implode('|', [$company, $this->question->owner(), $this->question->cause, $this->bookId ?? '', $this->subject ?? '']));
    }

    /**
     * What has to be different for this to be a new page of the same story. The days it is asked over move
     * each morning and its figures with them, so a figure that hardly moved is no news.
     */
    public function digest(): string
    {
        $size = null;

        foreach (['change_percent', 'points', 'current_percent', 'share_percent', 'days'] as $name) {
            if (isset($this->figures[$name]) && preg_match('/-?\d+(\.\d+)?/', str_replace(',', '', (string) $this->figures[$name]), $number) === 1) {
                $size = bcdiv($number[0], '5', 0);

                break;
            }
        }

        $times = array_column($this->events, 'id');
        sort($times);

        return hash('sha256', implode('|', [$this->question->key, $this->severity, $size ?? json_encode($this->titled, JSON_THROW_ON_ERROR), ...$times]));
    }

    private static function severity(Question $question, string $severity): string
    {
        return match (true) {
            $question->isAChance => Severity::LOW,
            $severity === Insight::URGENT => $question->mayBeCritical ? Severity::CRITICAL : Severity::HIGH,
            $severity === Insight::NOTABLE => Severity::MEDIUM,
            default => Severity::LOW,
        };
    }
}
