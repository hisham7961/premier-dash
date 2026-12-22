<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * ir.attachment: that a file hangs on an accounting document, and since when.
 *
 * The company is the document's. The one Odoo keeps on the file is the company of whoever uploaded
 * it, which is another company as soon as one person works for two. A file on a document that is not
 * mirrored is declined, and the next full reading picks it up once the document has arrived.
 */
final class DocumentPaperMapper extends BaseMapper
{
    /** Every type of account.move is mirrored in one of these two, and in one only. */
    private const DOCUMENTS = ['invoices', 'accounting_entries'];

    /** @var array<int, int> document odoo id => its company here, for the page being written */
    private array $companies = [];

    public function model(): string
    {
        return 'ir.attachment';
    }

    public function table(): string
    {
        return 'document_papers';
    }

    /**
     * What somebody attached, and not what Odoo keeps in a field of the document.
     *
     * The print Odoo makes of an invoice is the invoice itself and no evidence for it. The field has
     * to be named: Odoo filters by it on its own, but not on the pages after the first, whose domain
     * already names `id`.
     *
     * @return list<mixed>
     */
    public static function domain(): array
    {
        return [['res_model', '=', 'account.move'], ['res_field', '=', false]];
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $this->companies = [];

        foreach (array_chunk($this->idsOf($records, 'res_id'), 1000) as $chunk) {
            foreach (self::DOCUMENTS as $table) {
                $companies = DB::table($table)
                    ->where('odoo_connection_id', $resolver->connectionId())
                    ->whereIn('odoo_id', $chunk)
                    ->pluck('company_id', 'odoo_id');

                foreach ($companies as $odooId => $companyId) {
                    $this->companies[(int) $odooId] = (int) $companyId;
                }
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $document = OdooValue::id($record['res_id'] ?? null);

        if ($document === null || ! isset($this->companies[$document])) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $this->companies[$document],
            'document_odoo_id' => $document,
            'kept_since' => OdooValue::dateTime($record['create_date'] ?? null),
        ];
    }
}
