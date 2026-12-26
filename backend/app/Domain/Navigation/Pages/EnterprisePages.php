<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/**
 * The connectivity and operational intelligence center. `enterprise` stands in the main menu, opens with the tower and
 * leads to the other areas, which stand in a menu of its own: the main menu has one line of it and no more.
 *
 * An area answers everybody who may view the center, and says itself which right it asks for besides. A piece that has
 * a page of its own adds the row under its area with the addresses it opens with.
 */
final class EnterprisePages
{
    /** @return list<Page> */
    public static function all(): array
    {
        $area = static fn (string $key): Page => new Page('enterprise.'.$key, '/enterprise/'.$key, [P::ENTERPRISE_VIEW], ['enterprise.center.show']);

        return [
            new Page('enterprise', '/enterprise', [P::ENTERPRISE_VIEW], ['enterprise.center.show']),
            $area('integrations'),
            $area('data'),
            $area('marketing'),
            $area('commerce'),
            $area('treasury'),
            $area('supply'),
            $area('technology'),
            $area('excellence'),
            // Statements and tables brought by hand, and one of them.
            new Page('enterprise.files', '/enterprise/integrations/files', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.files.index']),
            new Page('enterprise.file', '/enterprise/integrations/files/:id', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.files.show']),
            // Whether two records are one, and what one is made of.
            new Page('enterprise.matches', '/enterprise/matches', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.matches.index']),
            new Page('enterprise.match', '/enterprise/matches/:match', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.matches.show']),
            new Page('enterprise.thing', '/enterprise/things/:thing', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.things.show']),
            // Where money does not agree, one such case, what may pass, and the way from an order to its money.
            new Page('enterprise.cases', '/enterprise/cases', [P::ENTERPRISE_VIEW], ['enterprise.companies.cases.index']),
            new Page('enterprise.case', '/enterprise/cases/:case', [P::ENTERPRISE_VIEW], ['enterprise.companies.cases.show']),
            new Page('enterprise.tolerances', '/enterprise/cases/tolerances', [P::ENTERPRISE_VIEW, P::ENTERPRISE_RECONCILE], ['enterprise.companies.cases.tolerances']),
            new Page('enterprise.money', '/enterprise/money', [P::ENTERPRISE_VIEW], ['enterprise.companies.money.agreed']),
            new Page('enterprise.money.way', '/enterprise/money/:kind/:origin/:key', [P::ENTERPRISE_VIEW], ['enterprise.companies.money.way']),
            // Where it is turned on, which is asked while it is off.
            new Page('enterprise.settings', '/enterprise/settings', [P::ENTERPRISE_VIEW], ['enterprise.center.show'], parts: ['turn' => [P::ENTERPRISE_ADMINISTER]]),
        ];
    }
}
