<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Enterprise;

use App\Domain\Ai\Tools\Definitions as Tool;

/** Everything an employee may read of the connectivity center. None of them writes, and none of them reaches outside. */
final class EnterpriseTools
{
    public const ALL = [
        Tool\EnterpriseViewsTool::class, Tool\EnterpriseTraceTool::class, Tool\EnterpriseCasesTool::class, Tool\EnterpriseThingsTool::class, Tool\EnterpriseEventsTool::class,
        Tool\EnterpriseTermsTool::class, Tool\EnterpriseProceduresTool::class, Tool\EnterpriseSourcesTool::class, Tool\EnterpriseScenarioTool::class,
    ];
}
