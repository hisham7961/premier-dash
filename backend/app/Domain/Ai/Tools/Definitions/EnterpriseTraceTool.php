<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Fabric\Lineage\FigureReference;
use App\Domain\Fabric\Lineage\Lineage;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;

/** Where one figure comes from: its rule in its version, whom it asked, and how many records stand behind it. */
final class EnterpriseTraceTool extends EnterpriseTool
{
    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly Lineage $lineage)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_trace';
    }

    public function purpose(): string
    {
        return 'Where one figure of the center comes from: by which rule and in which version it was worked out, which sources were asked and how far each was read, what was kept aside, and the first of the records behind it. Say where a figure comes from only by this.';
    }

    protected function needs(): array
    {
        return [Permissions::ENTERPRISE_VIEW_TRUST];
    }

    protected function requires(): array
    {
        return ['figure'];
    }

    protected function takes(): array
    {
        return ['figure' => ['type' => 'string', 'description' => 'The key of the figure.'], ...self::days(), 'currency' => ['type' => 'string', 'description' => 'The currency it was told in.']];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $figure = (string) ($arguments['figure'] ?? '');
        $currency = isset($arguments['currency']) ? strtoupper((string) $arguments['currency']) : null;

        if (preg_match('/^[a-z0-9_]{1,80}$/D', $figure) !== 1 || ($currency !== null && preg_match('/^[A-Z]{3}$/D', $currency) !== 1)) {
            throw ToolRefused::badArguments('figure has to be the key of a figure, and currency three letters.');
        }

        $days = self::range($arguments);
        $its = $this->lineage->of(new FigureReference($figure, [(int) $company->id], $days->startDate(), $days->endDate(), $currency), $reader, 1, 10) ?? throw ToolRefused::badArguments('there is no such figure for this reader.');

        $lines->version($its->figure->version);
        $lines->figure($its->figure->id, $its->figure->name, $its->figure->result);
        $lines->beside('rule', $its->figure->formula);

        foreach ($its->figure->parts as $one) {
            $lines->figure('part.'.$one['id'], $one['name'], $one['result']);
        }

        foreach ($its->sources as $one) {
            $lines->restsOn($one['source'], $one['name'], EnterpriseLines::dataset($one['dataset']), Said::of($one['counts'] ? ($one['version'] === null ? 'enterprise_trust.usual' : 'enterprise_trust.approved') : 'enterprise_trust.origin.beside'),
                $one['read_from']?->toDateString() ?? $one['from'], $one['read_to']?->toDateString() ?? $one['to'], $one['read_to']?->toIso8601String(), $one['version'] ?? $its->figure->version);

            $one['kept_aside'] > 0 && $lines->found('kept_aside.'.$one['source'].'.'.$one['dataset'], Said::of('enterprise_tools.kept_aside', ['name' => $one['name'], 'n' => $one['kept_aside']]), 'notable');
            $one['holes'] === [] || $lines->found('holes.'.$one['source'].'.'.$one['dataset'], Said::of('enterprise_tools.holes', ['name' => $one['name'], 'n' => count($one['holes'])]), 'notable');
        }

        // How many there are and how fresh, and not what each of them says: that is on the page, for whoever opens it.
        $lines->table('records', EnterpriseLines::word('titles.records'), array_combine(['dataset', 'day', 'seen_at', 'revision'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), ['what', 'day', 'seen_at', 'revision'])),
            array_map(static fn (array $one): array => ['dataset' => EnterpriseLines::dataset($one['dataset']), 'day' => $one['day'], 'seen_at' => $one['seen_at']?->toDateString(), 'revision' => $one['revision']], $its->records), $its->all);

        return ['start' => $days->startDate(), 'end' => $days->endDate()];
    }
}
