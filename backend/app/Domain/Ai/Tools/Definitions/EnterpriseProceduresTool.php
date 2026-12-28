<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Procedures\Found;
use App\Domain\Enterprise\Procedures\FoundBySearch;
use App\Domain\Enterprise\Procedures\InForce;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;

/** What the company wrote down on how something is done, in the version that holds. */
final class EnterpriseProceduresTool extends EnterpriseTool
{
    private const MOST = 8;

    /** As many words as anybody asks with at once. */
    private const int MOST_WORDS = 12;

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly InForce $inForce)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_procedures';
    }

    public function purpose(): string
    {
        return 'Which approved procedure of the company answers a question, in the version that holds today: its title, its version, since when, and the passage that answers. What is not found is not written down, which does not mean that it is not done.';
    }

    protected function needs(): array
    {
        return [Permissions::ENTERPRISE_VIEW_OPERATIONS];
    }

    protected function requires(): array
    {
        return ['search'];
    }

    protected function takes(): array
    {
        return ['search' => ['type' => 'string', 'description' => 'What is asked about, in a few words.']];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $words = array_slice(FoundBySearch::yearIn(self::search($arguments) ?? '')[1], 0, self::MOST_WORDS);
        $words === [] && throw ToolRefused::badArguments('search has to say what is asked about.');

        $found = array_filter($this->inForce->meeting($reader, [$company], $words, self::MOST), static fn (Found $one): bool => $one->holdsToday);

        foreach ($found as $one) {
            $lines->restsOn(null, $one->version->title, EnterpriseLines::word('of_a_procedure'), EnterpriseLines::word('holds_today'), $one->version->from_day->toDateString(), null, null, $one->version->version);
        }

        $lines->table('procedures', EnterpriseLines::word('titles.procedures'), array_combine($keys = ['name', 'version', 'since', 'passage'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys)),
            array_map(static fn (Found $one): array => [
                'name' => $one->version->title, 'version' => ['code' => (string) $one->version->version], 'since' => $one->version->from_day->toDateString(),
                // The words of a paper stay in the archive. That it answers is said, and who may open it reads it there.
                'passage' => $one->version->legal_document_id === null ? ['quoted' => $one->passage] : Said::of('enterprise_tools.in_a_paper'),
            ], array_values($found)));

        return null;
    }
}
