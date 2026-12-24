<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** One public address somebody would like read. The purpose is for whoever asks and is written on no shared row. */
final readonly class PageRequest
{
    /**
     * @param  int  $maxAge  seconds a kept copy may be old and still be the answer; nought asks the site
     * @param  bool  $mayRender  whether a page that needs a script may be given to the browser
     * @param  bool  $mayReadDocuments  whether a paper, a PDF, may be read there as well; without it one is a file of a kind not read
     */
    public function __construct(
        public string $address,
        public string $purpose,
        public int $maxAge = 86_400,
        public bool $mayRender = false,
        public bool $mayReadDocuments = false,
    ) {}
}
