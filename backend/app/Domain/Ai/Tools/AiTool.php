<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Ai\Privacy\Classification;

/**
 * One thing a model may ask the application to do.
 *
 * A tool is **named, typed and read-only**. There is no tool that takes SQL, no tool that
 * takes a shell command, no tool that writes to Odoo, and no tool that reads a table by name:
 * *"The model must never receive unrestricted database access. It must never execute arbitrary
 * SQL, shell commands, or write operations against Odoo."* What the model can express is
 * exactly the set of questions these classes implement, and each one validates its own
 * arguments before doing anything.
 *
 * `permission()` is checked on **every** invocation against the context's own user, so the
 * conversation does not carry an authorisation forward past the moment it was revoked.
 */
interface AiTool
{
    /** The name the model calls it by. Stable: it appears in stored conversations. */
    public function key(): string;

    /** What it does, as the model is told. One or two sentences, in English. */
    public function purpose(): string;

    /**
     * The JSON Schema for its arguments, as the gateway expects under `function.parameters`.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /** The permission the caller must hold. Null means any signed-in reader may use it. */
    public function permission(): ?string;

    /**
     * The most sensitive thing this tool can hand back, whatever the arguments.
     *
     * Declared rather than discovered, because the privacy ceiling for a whole conversation
     * has to be chosen before the first token leaves — and at that point nobody knows which
     * tool the model will reach for, or with which arguments. A tool that can name a customer
     * in *some* call declares `confidential` for *every* call. Erring upward costs a routing
     * step; erring downward sends a name to a model that was never approved for one.
     *
     * @return Classification::* One of the classification levels.
     */
    public function ceiling(): string;

    /**
     * Do it.
     *
     * @param  array<string, mixed>  $arguments  Already shape-checked by the registry.
     *
     * @throws ToolRefused
     */
    public function run(array $arguments, ToolContext $context): ToolResult;
}
