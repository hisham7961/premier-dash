<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\LegalDataRoomDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * How many copies may leave a room, as a form sends it.
 *
 * A form sends what was typed, which is text. It is the same figure, and it is held to the same bounds.
 */
final class DataRoomLimitTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    #[Test]
    public function a_figure_typed_into_a_form_is_the_number_of_copies_that_may_be_taken(): void
    {
        $this->keepLegalDocuments();
        $manager = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        [$first, $second] = [$this->filed($manager, 'The trade licence'), $this->filed($manager, 'The licence of last year')];
        $rooms = '/api/v1/legal/entities/'.$this->cedar->id.'/data-rooms';

        $made = $this->callAs($manager, 'POST', $rooms, [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan',
            'from' => now('Asia/Kuwait')->toDateString(), 'until' => now('Asia/Kuwait')->addDays(20)->toDateString(),
            'documents' => [['document_id' => $first, 'allows' => LegalDataRoomDocument::DOWNLOAD, 'download_limit' => '2']],
        ])->assertCreated();
        $papers = $rooms.'/'.$made->json('data.id').'/documents';

        foreach (['0', '1001', 'two', '2.5'] as $typed) {
            $this->callAs($manager, 'POST', $papers, ['document_id' => $second, 'allows' => LegalDataRoomDocument::DOWNLOAD, 'download_limit' => $typed])->assertUnprocessable();
        }
        $this->callAs($manager, 'POST', $papers, ['document_id' => $second, 'allows' => LegalDataRoomDocument::DOWNLOAD, 'download_limit' => '3'])->assertCreated();

        self::assertSame(
            [$first => 2, $second => 3],
            LegalDataRoomDocument::query()->withoutLegalEntityScope()->orderBy('id')->pluck('download_limit', 'legal_document_id')->all(),
        );
    }

    private function filed(User $by, string $title): int
    {
        return (int) $this->callAs($by, 'POST', $this->documentsUrl(), [
            'file' => $this->paper($this->pdf([$title]), 'paper.pdf'), 'title' => $title, 'classification' => DocumentCategory::COMMERCIAL_LICENCE,
        ])->assertCreated()->json('data.id');
    }
}
