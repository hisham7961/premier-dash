<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\LegalDocument;
use App\Models\LegalEntity;

/** The document that shows a payment was made, without which it is taken off nothing. */
trait HoldsReceipts
{
    private function receiptOf(LegalEntity $entity): int
    {
        return (int) LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'classification' => 'government_correspondence', 'title' => 'Fixture receipt', 'title_ar' => 'إيصال اختباري', 'version' => 1, 'state' => 'active',
        ])->id;
    }
}
