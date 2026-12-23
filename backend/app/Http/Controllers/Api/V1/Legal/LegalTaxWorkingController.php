<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\MissingPermission;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\InReadersCurrency;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Support\ArtifactClass;
use App\Http\Controllers\Controller;
use App\Models\CalculationArtifact;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\RuleWorkings;
use App\Providers\Legal\TaxWorkingRecords;
use App\Providers\Legal\TaxWorkpapers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * How a tax was worked out, now or as it was kept.
 *
 * A working says what the report of the same name says and costs the same grants. What it adds is
 * the steps, and a kept one is done again from its own steps each time it is opened.
 *
 * Without a place it is the working of the entity's own country. With one it is that of a registration
 * abroad, and a place where none is on record is not found.
 */
class LegalTaxWorkingController extends Controller
{
    public function __construct(
        private readonly TaxWorkingRecords $records,
        private readonly RuleWorkings $workings,
        private readonly InReadersCurrency $readers,
        private readonly ReadableBooks $books,
        private readonly TaxWorkpapers $workpapers,
    ) {}

    /** The working as it comes out today. */
    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        [$kind, $book, $from, $to, $place] = $this->asked($request, $entity);
        $worked = $place === null ? $this->workings->of($kind, $book, $from, $to) : $this->workings->in($place, $kind, $book, $from, $to);
        $figures = [];

        foreach ($worked->lines as $line) {
            $figures[$line->key] = $line->amount;
        }

        return response()->json(['data' => [
            ...TaxComputation::shown($worked->kept()),
            ...self::named($kind),
            'company' => EntityBooks::told($book),
            // Where else the entity is registered for this tax in these days: each has a working of its own.
            'places' => array_map(static fn (RegisteredPlace $one): array => $one->told(), RuleWorkings::placesAbroad($kind, $entity, $from, $to)),
            'rules' => PackVersions::behind($worked->ruleVersionIds()),
            'in_your_currency' => $this->readers->of($figures, $request->user()->effectiveReportingCurrency(), $to, $book),
        ]]);
    }

    /** What was kept for this entity, the latest first. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();

        return response()->json(['data' => $this->records->of($entity)
            ->filter(static fn (CalculationArtifact $row): bool => ReportCatalogue::get((string) $row->inputs['kind'])->permits($reader))
            ->map(static fn (CalculationArtifact $row): array => self::entry($row))
            ->values()->all()]);
    }

    public function store(Request $request, LegalEntity $entity, AuditLogger $audit): JsonResponse
    {
        [$kind, $book, $from, $to, $place] = $this->asked($request, $entity);
        $kept = $this->records->keep($kind, $entity, $book, $from, $to, $request->user(), $place);

        // Which working, of which days. What it came to is in the working, for whoever may read that.
        $audit->log('legal.tax_working_kept', $kept, [], [
            'legal_entity_id' => (int) $entity->id, 'kind' => $kind, 'from' => $from, 'to' => $to,
            ...($place === null ? [] : ['place' => $place->names()[0]]), 'payload_digest' => $kept->payload_digest,
        ], $request->user(), Book::of($book)->companyId);

        return response()->json(['data' => self::entry($kept)], 201);
    }

    /** One that was kept, and whether its sums still come to the figures in it. */
    public function opened(Request $request, int $working): JsonResponse
    {
        $found = $this->records->open($working);
        abort_if($found === null, 404);

        $kind = (string) $found['artifact']->inputs['kind'];
        $this->mustRead($request->user(), $kind);

        $kept = $found['artifact']->answer();
        $again = TaxComputation::again($kept);
        $lacks = TaxWorkpapers::whatIsMissing($kind, $request->user());

        return response()->json(['data' => [
            ...self::entry($found['artifact']),
            'legal_entity' => ['id' => (int) $found['entity']->id, 'name' => $found['entity']->name, 'name_ar' => $found['entity']->name_ar],
            'working' => TaxComputation::shown($kept),
            'again' => $again,
            'agrees' => ! in_array(false, array_column($again, 'agrees'), true),
            'rules' => PackVersions::behind(array_merge(...array_values(array_column($found['artifact']->rule_pack_versions, 'rule_version_ids')))),
            // An engagement opens a working to be read, and no address that makes a file of it.
            'may_export' => $lacks === null && ! $request->user()->isFromOutside(),
            'export_needs' => MissingPermission::field($lacks, $request->user()),
        ]]);
    }

    /**
     * A kept working as a file for whoever prepares the return. It is a working paper: making it
     * files nothing.
     */
    public function workpaper(Request $request, int $working): JsonResponse
    {
        $found = $this->records->open($working);
        abort_if($found === null, 404);
        self::unlessMissing(TaxWorkpapers::whatIsMissing((string) $found['artifact']->inputs['kind'], $request->user()), $request->user());

        $made = $this->workpapers->make($found['artifact'], $found['entity'], $request->user(), app()->getLocale());

        return response()->json(['data' => [
            'id' => (int) $made->id,
            'format' => $made->format,
            'bytes' => (int) $made->file_size,
            'sha256' => $made->content_sha256,
            'content_digest' => $made->validation['content_digest'],
            'artifact_class' => $made->artifact_class,
            'artifact_label' => ArtifactClass::label((string) $made->artifact_class),
            'disclaimer' => TaxWorkpapers::disclaimer(),
            'expires_at' => $made->expires_at?->toIso8601String(),
            'download_url' => url('/api/v1/exports/download/'.$made->download_token),
        ]], 201);
    }

    /** @return array{0: string, 1: Company|LegalEntity, 2: string, 3: string, 4: RegisteredPlace|null} */
    private function asked(Request $request, LegalEntity $entity): array
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(RuleWorkings::KINDS)],
            'company_id' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'place' => ['sometimes', 'integer'],
        ]);

        $this->mustRead($request->user(), $asked['kind']);
        $book = $this->books->chosen($entity, $asked['company_id'] ?? null);
        abort_if($book === null, 404);

        $place = isset($asked['place']) ? array_values(array_filter(
            RuleWorkings::placesAbroad($asked['kind'], $entity, $asked['from'], $asked['to']),
            static fn (RegisteredPlace $one): bool => $one->id() === (int) $asked['place'],
        ))[0] ?? null : null;
        abort_if(isset($asked['place']) && $place === null, 404);

        return [$asked['kind'], $book, $asked['from'], $asked['to'], $place];
    }

    /** A working and the report of the same name are one thing to a reader. */
    private function mustRead(User $reader, string $kind): void
    {
        self::unlessMissing(ReportCatalogue::get($kind)->whatIsMissing($reader), $reader);
    }

    /** @throws MissingPermission where one is, naming it */
    private static function unlessMissing(?string $permission, User $reader): void
    {
        if ($permission !== null) {
            throw MissingPermission::of($permission, $reader, 'legal.tax_working_not_permitted');
        }
    }

    /** @return array<string, mixed> */
    private static function entry(CalculationArtifact $row): array
    {
        return [
            'id' => (int) $row->id,
            ...self::named((string) $row->inputs['kind']),
            'company_id' => $row->book()->companyId,
            'from' => $row->inputs['from'],
            'to' => $row->inputs['to'],
            // The place abroad it is about, or null for the entity's own country.
            'place' => $row->inputs['place'] ?? null,
            'kept_at' => $row->created_at->toIso8601String(),
            'kept_by' => $row->creator?->signInLabel(),
            'books_read_at' => $row->as_of?->toIso8601String(),
            'digest' => $row->payload_digest,
            'records' => array_map(count(...), $row->record_references),
            'rule_packs' => array_map(
                static fn (array $pack): array => ['pack' => $pack['pack'], 'version' => $pack['version']], $row->rule_pack_versions,
            ),
        ];
    }

    /** @return array{kind: string, label: string, label_ar: string} */
    private static function named(string $kind): array
    {
        $report = ReportCatalogue::get($kind);

        return ['kind' => $kind, 'label' => $report->label, 'label_ar' => $report->labelAr];
    }
}
