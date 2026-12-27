<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\ManifestCheck;

/** One question a system answers, as its documentation tells it, that reads and changes nothing. */
final readonly class Question
{
    private const SAYS_IT_READS = '~\b(?:gets?|reads?|returns?|retrieves?|fetch(?:es)?|lists?|search(?:es)?|looks? up|quer(?:y|ies)|shows?|finds?|tells?)\b~i';

    private const SAYS_IT_CHANGES = '~\b(?:chang|updat|set(?:s|ting)?\b|modif|edit|cancel|creat|delet|remov|mark|mov(?:e|es|ing)\b|writ|submit|approv|reject|clos|confirm|refund|clear|assign)~i';

    /**
     * @param  string  $name  what it is about, in the words of the documentation
     * @param  array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}>  $takes  what may stand in the query, by name
     * @param  array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}>  $body  the same for a body
     * @param  ?string  $rows  where the rows stand in the answer
     * @param  array<string, Leaf>  $fields  the places of one row
     * @param  array<string, string>  $around  the places beside the rows, with their kind
     * @param  list<string>  $rights
     * @param  ?string  $host  the server it is written with, where it is written with one: its path is whole then
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $name,
        public string $source,
        public ?string $says = null,
        public array $takes = [],
        public array $body = [],
        public ?string $rows = null,
        public array $fields = [],
        public array $around = [],
        public array $rights = [],
        public ?string $host = null,
    ) {}

    /** Whether it is about one thing and has to be told which. */
    public function isAboutOne(): bool
    {
        return preg_match('/\{[^}]+\}\/?$/', $this->path) === 1;
    }

    /**
     * Whether something asked by POST may be a question at all. A path that ends in the word for a state may as well set
     * it, so there the words beside it have to say that it reads and nothing else.
     */
    public static function mayRead(string $path, string $says): bool
    {
        $last = strtolower((string) array_last(array_filter(explode('/', $path), static fn (string $one): bool => $one !== '' && ! str_contains($one, '{')) ?: ['']));

        if ($last === 'token' || ! in_array($last, ManifestCheck::READING_WORDS, true) || ManifestCheck::isADeed($path)) {
            return false;
        }

        // An address in the text is no word of it.
        $words = (string) preg_replace('~\S*/\S*~', ' ', $says);

        return ! in_array($last, ManifestCheck::READS_OR_CHANGES, true) || (preg_match(self::SAYS_IT_READS, $words) === 1 && preg_match(self::SAYS_IT_CHANGES, $words) !== 1);
    }
}
