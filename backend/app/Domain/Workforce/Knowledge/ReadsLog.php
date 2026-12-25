<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Workforce\ActingFor;
use App\Models\WorkforceKnowledgeRead;

/** Who was told what, through whom and for which work. The words that were told are not written here. */
final class ReadsLog
{
    /** @param  list<string>  $keys  of the items that were told */
    public function leave(ActingFor $acting, string $purpose, string $about, array $keys): void
    {
        WorkforceKnowledgeRead::query()->create([
            'office_id' => $acting->office->id, 'user_id' => $acting->user->id, 'deployment_id' => $acting->deployment?->id, 'order_id' => $acting->order?->id,
            'purpose' => $purpose, 'about' => trim($about) === '' ? null : mb_substr(trim($about), 0, 300), 'items' => $keys, 'told' => count($keys), 'read_at' => now(),
        ]);
    }
}
