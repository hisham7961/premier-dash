<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\Enterprise\WhoTellsIt;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Things\ByItsWords;
use App\Domain\Enterprise\Things\ReviewDesk;
use App\Domain\Enterprise\Things\Sides;
use App\Domain\Strategy\Center\InTurn;
use App\Models\FabricEntity;
use App\Models\LegalEntity;
use App\Models\User;

/** The things several sources tell of, found by a word, with the number other questions take. */
final class EnterpriseThingsTool extends EnterpriseTool
{
    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly ReviewDesk $desk, private readonly WhoTellsIt $tellers)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_things';
    }

    public function purpose(): string
    {
        return 'Finds a product, customer, supplier, order, campaign, project or place of the company by a part of its name or a number, and gives the number by which a page of it is asked for. It also says how many of a kind wait for somebody to say whether two are one.';
    }

    protected function requires(): array
    {
        return ['kind'];
    }

    protected function takes(): array
    {
        return ['kind' => ['type' => 'string', 'enum' => FabricEntity::KINDS, 'description' => 'What kind of thing.'], 'search' => ['type' => 'string', 'description' => 'A part of its name, or a number.']];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $kind = self::choice($arguments, 'kind', FabricEntity::KINDS) ?? throw ToolRefused::badArguments('kind has to be said.');
        in_array($kind, Sides::kindsFor($reader), true) || throw ToolRefused::notPermitted(Sides::needs($kind), $reader);

        $among = ByItsWords::among((int) $company->id, $kind, self::search($arguments));
        $number = (clone $among)->count();
        $told = $this->desk->toChoose($reader, $among->orderByDesc('id')->limit(EnterpriseLines::MOST_ROWS)->get()->all());

        $lines->table('things', EnterpriseLines::word('titles.things'), ['number' => EnterpriseLines::word('columns.its_number'), 'name' => EnterpriseLines::word('columns.name')],
            array_map(static fn (array $one): array => ['number' => ['code' => (string) $one['id']], 'name' => $one['name']], $told), $number);

        $open = $this->desk->counts((int) $company->id)[$kind] ?? 0;
        $open > 0 && $reader->hasPermission(Permissions::ENTERPRISE_VIEW_TRUST) && $lines->figure('undecided', EnterpriseLines::word('columns.undecided'), $open);
        $this->tellers->ofThings($lines, $company, $kind, $number > 0);

        return null;
    }
}
