<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/**
 * The nine areas in the order the menu inside the center has them; the first opens first. The workforce has a center of
 * its own and is led to, not copied: it is no area.
 */
final readonly class Areas
{
    /** What a class that answers a view is tagged with. */
    public const VIEWS = 'enterprise.views';

    /** Something can be read in it. */
    public const READY = 'ready';

    /** Nothing shows anything of it yet, or nothing this reader may see. */
    public const EMPTY = 'empty';

    /** It asks for a right this reader does not have. */
    public const CLOSED = 'closed';

    /** Pages of the platform that are led to from inside, by the ids both clients have for them. */
    public const LEADS_TO = ['workforce', 'enterprise.settings', 'admin.odoo', 'admin.sync', 'admin.dataQuality', 'admin.permissions', 'admin.audit', 'reports', 'strategy.decisions'];

    public function __construct(private Container $container) {}

    /** @return list<Area> */
    public static function all(): array
    {
        return [
            new Area('tower'),
            new Area('integrations'),
            new Area('data', Permissions::ENTERPRISE_VIEW_TRUST),
            new Area('marketing', Permissions::ENTERPRISE_VIEW_MARKETING),
            new Area('commerce', Permissions::ENTERPRISE_VIEW_COMMERCE),
            new Area('treasury', Permissions::ENTERPRISE_VIEW_TREASURY),
            new Area('supply', Permissions::ENTERPRISE_VIEW_SUPPLY),
            new Area('technology', Permissions::ENTERPRISE_VIEW_TECHNOLOGY),
            new Area('excellence', Permissions::ENTERPRISE_VIEW_OPERATIONS),
        ];
    }

    /** @return list<array{area: Area, state: string, views: list<ViewDefinition>}> as this reader has them, each with the views they may open */
    public function for(User $reader): array
    {
        $views = [];

        foreach ($this->container->tagged(self::VIEWS) as $view) {
            /** @var View $view */
            $definition = $view->definition();

            if (array_all($definition->permissions, $reader->hasPermission(...))) {
                $views[$definition->area][] = $definition;
            }
        }

        return array_map(static function (Area $area) use ($views, $reader): array {
            $isOpen = $area->permission === null || $reader->hasPermission($area->permission);
            $its = $isOpen ? $views[$area->key] ?? [] : [];

            return ['area' => $area, 'state' => match (true) {
                ! $isOpen => self::CLOSED,
                $its === [] => self::EMPTY,
                default => self::READY,
            }, 'views' => $its];
        }, self::all());
    }
}
