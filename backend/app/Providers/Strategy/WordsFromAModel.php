<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\RecordInSentences;
use App\Domain\Strategy\Ports\ToWord;
use App\Domain\Strategy\Ports\Words;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * Finished records put into words by the one assistant. Whoever asks has to be allowed to ask it about that
 * company, and to see the whole record: a text says all of it at once, and cannot leave a part out.
 */
final readonly class WordsFromAModel implements PutsIntoWords
{
    public function __construct(private StrategyWriter $writer, private StrategyGround $ground) {}

    public function about(object $finished, User $reader, string $language): ?Words
    {
        [$asked, $needs] = RecordInSentences::of($finished);

        if (! $asked instanceof ToWord || $this->ground->whyNot($reader, $asked->companyId) !== null
            || array_filter($needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, $asked->companyId)) !== []) {
            return null;
        }

        $company = LegalEntity::query()->find($asked->companyId);

        // One the reader is not looking at stays without words.
        return $company === null ? null : $this->writer->write($asked, Errand::for($company, ResearchModule::OFFICER, $asked->runKey, askedBy: $reader, paidBy: $reader), $reader, $language);
    }
}
