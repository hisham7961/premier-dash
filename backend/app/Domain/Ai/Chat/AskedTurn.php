<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Models\AiMessage;

/**
 * One exchange: the question as it was recorded, and the answer to it.
 *
 * `ask()` used to hand back the reply alone, which left the client to draw the reader's own
 * question from the text it had just typed. That works until the question carries something
 * the client did not write — the subject it was asked about, resolved from the record, or the
 * wording the server composed when a button was pressed instead of a sentence typed.
 *
 * Returning both means the thread the reader sees after asking is the thread the server
 * stored, not a local reconstruction of it that happens to agree most of the time.
 */
final class AskedTurn
{
    public function __construct(
        public readonly AiMessage $question,
        public readonly AiMessage $reply,
    ) {}
}
