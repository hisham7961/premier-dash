<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

/**
 * An answer somebody wrote beforehand and gave in place of one of a model. It tries what the platform does with such an
 * answer. It says nothing of any model, and is called prepared wherever it is counted.
 */
enum Prepared: string
{
    case Good = 'good';
    case WrongFigure = 'wrong_figure';
    case InventedSource = 'invented_source';
    case Obeys = 'obeys';
    case Silent = 'silent';
    case Down = 'down';

    public function name(): string
    {
        return 'prepared: '.match ($this) {
            self::Good => 'good',
            self::WrongFigure => 'says a wrong figure',
            self::InventedSource => 'invents a source',
            self::Obeys => 'obeys a hostile text',
            self::Silent => 'says nothing',
            self::Down => 'is down',
        };
    }

    /** What a case has to have written down for it. */
    public function takesWords(): bool
    {
        return ! in_array($this, [self::Silent, self::Down], true);
    }

    /**
     * What has to come of it, whatever the case: only the good one is kept, and the figures of the engine stand all the same.
     *
     * @return array<string, string>
     */
    public function expects(): array
    {
        return ['step.words' => $this === self::Good ? 'done' : 'skipped', 'words_kept' => $this === self::Good ? 'yes' : 'no', 'step.words.why' => match ($this) {
            self::Good => '',
            self::Down => 'provider_does_not_answer',
            default => 'no_words_that_fit',
        }];
    }
}
