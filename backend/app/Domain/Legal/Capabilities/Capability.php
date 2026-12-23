<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

/**
 * One part of the compliance centre, as the server declares it.
 *
 * Its key is the page's own name in both clients (`lib/legalModules.js`, `legal_modules.dart`).
 * What answers for it, what runs by itself for it and what it needs from outside are said here and
 * nowhere else, so the routes, the menus, the schedule and the documents cannot disagree about it.
 */
final readonly class Capability
{
    /**
     * @param  string  $key  Travels on the wire and is stored in a decision; never renamed.
     * @param  bool  $mayRest  Whether it can be turned off. What other parts stand on cannot.
     * @param  list<string>  $addresses  The first segment of every address under `legal/` it answers at.
     * @param  list<string>  $ofAnEntity  The same below one entity: `legal/entities/{entity}/<segment>`.
     * @param  list<string>  $work  Its own scheduled work, by the names in `routes/console.php`.
     * @param  list<string>  $notices  The notices that are only about it.
     * @param  list<string>  $waitsFor  What it can conclude nothing without: keys of {@see Prerequisite}.
     * @param  list<string>  $betterWith  What a part of it waits for, while the rest works.
     * @param  bool  $keepsRecords  Whether what is on record in it is still read while it is off, because it is owed, filed or registered whatever this platform is set to.
     * @param  list<string>  $whileOff  What can still be written then, as "METHOD address": what ends something that is on record, and nothing that begins something.
     */
    public function __construct(
        public string $key,
        public bool $mayRest,
        public array $addresses = [],
        public array $ofAnEntity = [],
        public array $work = [],
        public array $notices = [],
        public array $waitsFor = [],
        public array $betterWith = [],
        public bool $keepsRecords = false,
        public array $whileOff = [],
    ) {}

    /** Whether anything happens in it without somebody asking. */
    public function worksByItself(): bool
    {
        return $this->work !== [] || $this->notices !== [];
    }

    /** Whether a request may go on while the part is off. */
    public function answersWhileOff(string $method, string $address): bool
    {
        return $this->keepsRecords && (in_array($method, ['GET', 'HEAD'], true) || in_array($method.' '.$address, $this->whileOff, true));
    }

    /** @return array{en: string, ar: string} */
    public function called(): array
    {
        return [
            'en' => (string) __('legal_modules.name.'.$this->key, locale: 'en'),
            'ar' => (string) __('legal_modules.name.'.$this->key, locale: 'ar'),
        ];
    }
}
