<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Two legal persons, the people who may see one of them, and synthetic papers to file.
 *
 * Every name, number and date here is invented. The papers are built in code, so what a reader is
 * expected to find in one can be read beside the expectation.
 */
trait KeepsLegalDocuments
{
    private ?LegalEntity $cedar = null;

    private ?LegalEntity $harbour = null;

    private ?Company $cedarBooks = null;

    private ?Company $harbourBooks = null;

    /** @var array<string, User> */
    private array $people = [];

    private function keepLegalDocuments(): void
    {
        Storage::fake('local');
        $this->seedPermissions();
        [, $this->cedarBooks, $this->harbourBooks] = $this->seedCompanies();
        $this->cedar = $this->legalPerson('Cedarline Trading', 'سيدارلاين للتجارة', $this->cedarBooks);
        $this->harbour = $this->legalPerson('Harbour Supplies', 'هاربور للتوريدات', $this->harbourBooks);
    }

    private function legalPerson(string $name, string $nameAr, Company $books): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'name_ar' => $nameAr,
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $books->id,
            'odoo_connection_id' => $books->odoo_connection_id,
            'link_state' => 'verified',
            'verified_by' => $this->userWith([])->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /** A country that exists nowhere, for a legal person whose duties have to be owed somewhere. */
    private function cedarFollowsALaw(): int
    {
        $jurisdiction = (int) Jurisdiction::query()->firstOrCreate(['code' => 'ZZ'], [
            'level' => 'country',
            'country_code' => 'ZZ',
            'name' => 'Synthetic Country',
            'name_ar' => 'دولة تجريبية',
            'timezone' => 'Asia/Kuwait',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ])->id;
        DB::table('legal_entities')->where('id', $this->cedar->id)->update(['jurisdiction_id' => $jurisdiction]);

        return $jurisdiction;
    }

    /** Somebody who reaches the first legal person and holds everything about its documents. */
    private function clerk(): User
    {
        return $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::LEGAL_MANAGE_SETTINGS,
        ]);
    }

    /** Somebody who may open the register and not see who its papers name. */
    private function onlooker(): User
    {
        return $this->person([Permissions::LEGAL_VIEW]);
    }

    /** @param  list<string>  $permissions */
    private function person(array $permissions, ?LegalEntity $entity = null, ?Company $books = null): User
    {
        $entity ??= $this->cedar;
        $books ??= $this->cedarBooks;
        $key = implode('|', $permissions).'#'.$entity->id;

        if (! isset($this->people[$key])) {
            $user = $this->userWith($permissions, [(int) $books->id]);
            UserLegalEntityAccess::query()->create(['user_id' => $user->id, 'legal_entity_id' => $entity->id]);
            $this->people[$key] = $user;
        }

        app(LegalEntityContext::class)->resolve($this->people[$key]->fresh());

        return $this->people[$key];
    }

    private function documentsUrl(?LegalEntity $entity = null): string
    {
        return '/api/v1/legal/entities/'.($entity ?? $this->cedar)->id.'/documents';
    }

    /** @param  list<string>  $pages  the text of each page, a line to a line */
    private function pdf(array $pages): string
    {
        $count = count($pages);
        $kids = implode(' ', array_map(static fn (int $n): string => (10 + $n).' 0 R', array_keys($pages)));

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids ['.$kids.'] /Count '.$count.' >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        // The page objects in order, and the words in the opposite order further down the file, as
        // a program that writes them when it likes may well do.
        foreach (array_keys($pages) as $n) {
            $objects[10 + $n] = '<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 3 0 R >> >> /Contents '.(100 + $n).' 0 R >>';
        }

        foreach (array_reverse($pages, true) as $n => $text) {
            $lines = array_map(
                static fn (string $line): string => '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).') Tj T*',
                explode("\n", $text),
            );
            $content = "BT /F1 11 Tf 14 TL 50 780 Td\n".implode("\n", $lines)."\nET";
            $objects[100 + $n] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
        }

        $out = "%PDF-1.4\n";

        foreach ($objects as $number => $body) {
            $out .= $number." 0 obj\n".$body."\nendobj\n";
        }

        return $out."trailer << /Size 200 /Root 1 0 R >>\n%%EOF\n";
    }

    /** A page that is only a picture: what a scanner makes. */
    private function scannedPdf(): string
    {
        $picture = '<< /Type /XObject /Subtype /Image /Width 1 /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Length 1 >>'
            ."\nstream\nx\nendstream";
        $content = 'q 595 0 0 842 0 0 cm /Im1 Do Q';

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>',
            4 => $picture,
            5 => '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
        ];

        $out = "%PDF-1.4\n";

        foreach ($objects as $number => $body) {
            $out .= $number." 0 obj\n".$body."\nendobj\n";
        }

        return $out."trailer << /Size 6 /Root 1 0 R >>\n%%EOF\n";
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);
    }

    private function licencePaper(string $ends = '31/01/2027'): string
    {
        return $this->pdf([
            "TRADE LICENCE\nLicence No: CN-1234567\nTrade Name: Cedarline Trading\nIssue Date: 01/02/2026\nExpiry Date: ".$ends,
        ]);
    }

    private function contractPaper(): string
    {
        return $this->pdf([
            "DISTRIBUTION AGREEMENT\nContract No: DA-2027/014\nThis Agreement is made between:\nFirst party: Cedarline Trading\nSecond party: Sample Distribution FZE\n"
            ."1. Term\n1.1 This Agreement commences on 1 April 2027 and shall remain in force for two years.\n"
            .'1.2 This Agreement shall automatically renew for successive periods of one year unless either party gives ninety (90) days written notice before 31 March 2029.',
            "2. Duties of the Distributor\n2.1 The Distributor shall pay each invoice within 45 days of its date.\n"
            ."3. Damages\n3.1 Liquidated damages of 2% per week apply to any late delivery.\n"
            ."7. Liability\n7.2 The Distributor shall indemnify and hold harmless the Supplier against all claims.",
        ]);
    }

    private function paper(string $bytes, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** @param  array<string, mixed>  $fields */
    private function file(string $bytes, string $name, array $fields = [], ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->clerk())
            ->postJson($this->documentsUrl(), ['file' => $this->paper($bytes, $name)] + $fields)
            ->assertCreated()
            ->json('data');
    }

    /** A scanner that calls the industry's harmless test file what every scanner calls it. */
    private function connectAScanner(): void
    {
        $this->app->bind(FileScanner::class, static fn (): FileScanner => new class implements FileScanner
        {
            public function scan(string $path): ScanVerdict
            {
                return str_contains((string) file_get_contents($path), 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE')
                    ? ScanVerdict::quarantined('test-scanner', 'Eicar-Test-Signature', '9.9')
                    : ScanVerdict::clean('test-scanner', '9.9');
            }
        });
    }

    /** @param  list<string>  $pages  what the engine reads off each page */
    private function connectTextRecognition(array $pages, string $version = '5.0'): void
    {
        $this->app->bind(TextRecognition::class, static fn (): TextRecognition => new class($pages, $version) implements TextRecognition
        {
            /** @param  list<string>  $pages */
            public function __construct(private readonly array $pages, private readonly string $version) {}

            public function available(): bool
            {
                return true;
            }

            public function engine(): string
            {
                return 'test-recogniser';
            }

            public function version(): string
            {
                return $this->version;
            }

            public function pages(string $path, string $extension): array
            {
                return $this->pages;
            }
        });
    }
}
