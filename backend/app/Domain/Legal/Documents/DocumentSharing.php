<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Models\LegalDocument;

/**
 * Which documents may go into a bundle for somebody outside, before anybody approves the bundle.
 *
 * "Everything about this company" never includes a privileged paper. It goes only when a person
 * named that document as privileged and chose it anyway, which is the difference between waiving a
 * privilege and losing it. This decides what may be asked for: the approval still follows, and
 * nothing here sends anything.
 */
final class DocumentSharing
{
    /**
     * @param  iterable<LegalDocument>  $documents  what the sender can see and selected
     * @param  list<int>  $namedAsPrivileged  the ones chosen one by one, as privileged
     * @return array{include: list<int>, refused: list<array{legal_document_id: int, en: string, ar: string}>}
     */
    public static function sort(iterable $documents, array $namedAsPrivileged = []): array
    {
        $include = [];
        $refused = [];

        foreach ($documents as $document) {
            if ($document->privileged_at === null || in_array((int) $document->id, $namedAsPrivileged, true)) {
                $include[] = (int) $document->id;

                continue;
            }

            $refused[] = [
                'legal_document_id' => (int) $document->id,
                'en' => 'This document is privileged and was left out. Sharing it may waive the privilege, so it goes only if you choose it by itself, as privileged.',
                'ar' => 'هذا المستند يتمتع بسرية قانونية فاستُبعد. وقد تُسقط مشاركته هذه السرية، فلا يُرسَل إلا إذا اخترته بعينه على أنه كذلك.',
            ];
        }

        return ['include' => $include, 'refused' => $refused];
    }
}
