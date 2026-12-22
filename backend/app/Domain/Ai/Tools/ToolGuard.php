<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use Closure;

/**
 * Something that may decline one tool call after the reader has been found entitled to it.
 *
 * It is handed the lookup as a function and returns what that returned, or refuses. The registry
 * keeps deciding who may use what; this decides nothing about permission and cannot widen it.
 */
interface ToolGuard
{
    /**
     * @param  Closure(): ToolResult  $lookup
     *
     * @throws ToolRefused
     */
    public function around(string $tool, ToolContext $context, Closure $lookup): ToolResult;
}
