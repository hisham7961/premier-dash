<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Requirements\InputWords;
use App\Domain\Legal\Modules\Requirements\RequiredVersusHeld;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\StatusReport;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\User;

/**
 * What an entity ought to hold on file and does not, with what each missing thing is wanted for.
 *
 * Four questions this platform already answers on four pages, asked once: a duty with nothing accepted
 * to show for it, a registration with no paper behind it, a paper a rule asks for by name, and a fact
 * nobody recorded. A gap is only ever one of these. Where no approved rule says what would be needed,
 * that is reported as not known, apart from the gaps, because an empty list would read as a full file.
 *
 * No value and no count of a protected party is here for anybody: this is read on the way to a model.
 */
final readonly class PapersReading
{
    /** A duty applies, and nothing accepted shows it was met. */
    public const DUTY = 'nothing_accepted_shows_a_duty';

    /** Something was accepted, and it no longer proves anything. */
    public const LAPSED = 'what_was_accepted_no_longer_counts';

    /** A registration is on record, and no paper on file shows it. */
    public const REGISTRATION = 'a_registration_with_no_paper';

    /** An approved rule asks for it by name. */
    public const REQUIRED = 'a_rule_asks_for_it';

    /** A rule needs it to decide, and nobody recorded it. */
    public const FACT = 'a_fact_nobody_recorded';

    /** @var array<string, array{en: string, ar: string}> */
    public const KINDS = [
        self::DUTY => ['en' => 'Nothing accepted shows this duty was met', 'ar' => 'لا دليل مقبول يُظهر الوفاء بهذا الالتزام'],
        self::LAPSED => ['en' => 'What was accepted no longer counts', 'ar' => 'ما سبق قبوله لم يعد يُعتد به'],
        self::REGISTRATION => ['en' => 'A registration with no document on file', 'ar' => 'تسجيل بلا مستند محفوظ'],
        self::REQUIRED => ['en' => 'An approved rule asks for it', 'ar' => 'تطلبه قاعدة معتمدة'],
        self::FACT => ['en' => 'A fact nobody recorded', 'ar' => 'معلومة لم يسجّلها أحد'],
    ];

    public function __construct(
        private StatusReport $status,
        private RequiredVersusHeld $required,
        private EntityClock $clock,
    ) {}

    /**
     * @return array{
     *     as_of: string,
     *     gaps: list<array<string, mixed>>,
     *     not_known: list<array{en: string, ar: string}>,
     *     rule_version_ids: list<int>,
     *     listed_of: int,
     * }
     */
    public function of(LegalEntity $entity, User $reader): array
    {
        $today = $this->clock->today($entity)->toDateString();
        $report = $this->status->of($entity);
        [$duties, $versions] = $this->duties($report['rows']);
        [$required, $notKnown] = $this->required($entity, $reader);

        foreach ($report['uncovered']['jurisdictions'] as $place) {
            if ($place['topics_covered'] === 0) {
                $notKnown[] = [
                    'en' => 'No approved rule covers '.$place['name'].', so what has to be on file there is not known.',
                    'ar' => 'لا قاعدة معتمدة تغطي '.$place['name_ar'].'، فلا يُعرف ما يجب حفظه هناك.',
                ];
            }
        }

        if ($report['missing']['obligations_unknown'] > 0) {
            $notKnown[] = [
                'en' => 'Whether '.$report['missing']['obligations_unknown'].' of the duties apply at all is not settled, so what they need is not known.',
                'ar' => 'لم يُحسم انطباق بعض الالتزامات وعددها '.$report['missing']['obligations_unknown'].'، فلا يُعرف ما تحتاج إليه.',
            ];
        }

        return [
            'as_of' => $today,
            'gaps' => [...$duties, ...$this->registrations($entity, $today, RegistrationDisclosure::visibleTo($reader)), ...$required, ...$this->facts($report['missing']['items'])],
            'not_known' => $notKnown,
            'rule_version_ids' => $versions,
            'listed_of' => (int) $report['total'],
        ];
    }

    /**
     * Duties that apply and that nothing accepted shows.
     *
     * @param  list<array<string, mixed>>  $rows  of {@see StatusReport}
     * @return array{0: list<array<string, mixed>>, 1: list<int>}
     */
    private function duties(array $rows): array
    {
        $gaps = [];
        $versions = [];

        foreach ($rows as $row) {
            $proof = $row['rests_on'];

            if ($row['applicability'] !== 'yes' || $row['status'] === LegalObligation::NOT_APPLICABLE
                || ($proof !== null && $proof['standing']['code'] === EvidenceStanding::STANDS)) {
                continue;
            }

            $version = $row['rule_version']['id'] ?? null;
            $versions[] = (int) $version;
            $gaps[] = [
                'kind' => $proof === null ? self::DUTY : self::LAPSED,
                'what' => $proof === null
                    ? ['en' => 'Evidence that it was done', 'ar' => 'دليل على أنه أُنجز']
                    : ['en' => (string) $proof['standing']['en'], 'ar' => (string) $proof['standing']['ar']],
                'for' => self::period($row['title'], $row['period_key']),
                'place' => $row['jurisdiction'] === null ? null : ['en' => $row['jurisdiction']['name'], 'ar' => $row['jurisdiction']['name_ar']],
                'due_on' => $row['due_on'],
                // Something was handed over and nobody has read it yet, which is not the same as nothing.
                'waiting_to_be_read' => (int) $row['evidence_awaiting'],
                'record' => ['kind' => 'legal_obligation', 'id' => (int) $row['id']],
                'rule_version_id' => $version === null ? null : (int) $version,
            ];
        }

        return [$gaps, array_values(array_unique(array_filter($versions)))];
    }

    /** @return list<array<string, mixed>> */
    private function registrations(LegalEntity $entity, string $today, RegistrationDisclosure $taxes): array
    {
        $rows = LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->where(static fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->with('jurisdiction')
            ->orderBy('kind')->orderBy('id')
            ->get();
        $held = LegalDocument::query()
            ->where('legal_entity_id', $entity->id)
            ->whereKey($rows->pluck('evidence_document_id')->filter()->all())
            ->where('state', LegalDocument::ACTIVE)
            ->whereNull('bytes_discarded_at')
            ->pluck('id')->map(intval(...))->all();

        return $rows
            ->reject(static fn (LegalEntityRegistration $row): bool => in_array((int) $row->evidence_document_id, $held, true))
            ->map(static function (LegalEntityRegistration $row) use ($taxes): array {
                $called = $taxes->opens((int) $row->legal_entity_id, (string) $row->kind)
                    ? InputWords::registrations([$row->kind])
                    : array_combine(['en', 'ar'], RegistrationDisclosure::called());
                $place = $row->jurisdiction;

                return [
                    'kind' => self::REGISTRATION,
                    'what' => ['en' => 'The certificate or licence itself', 'ar' => 'الشهادة أو الرخصة نفسها'],
                    'for' => ['en' => ucfirst($called['en']), 'ar' => $called['ar']],
                    'place' => $place instanceof Jurisdiction ? ['en' => $place->displayName('en'), 'ar' => $place->displayName('ar')] : null,
                    'due_on' => null,
                    'waiting_to_be_read' => 0,
                    'record' => ['kind' => 'legal_registration', 'id' => (int) $row->id],
                    'rule_version_id' => null,
                ];
            })->values()->all();
    }

    /** @return list<string> what the parts of the center that ask for papers ask of a reader between them */
    public static function permissions(): array
    {
        return array_values(array_unique(array_map(static fn (ComplianceModule $module): string => $module->permission, self::askingForPapers())));
    }

    /** @return array<array-key, ComplianceModule> */
    private static function askingForPapers(): array
    {
        return array_filter(ComplianceModuleRegistry::every(), static fn (ComplianceModule $module): bool => RequiredVersusHeld::answeringKind($module) !== null);
    }

    /**
     * What an approved rule asks for by name, of the modules this reader may open.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{en: string, ar: string}>}
     */
    private function required(LegalEntity $entity, User $reader): array
    {
        $gaps = [];
        $notKnown = [];
        $states = RequiredVersusHeld::stateLabels();

        foreach (self::askingForPapers() as $module) {
            if (! $reader->hasPermission($module->permission)) {
                continue;
            }

            foreach ($this->required->of($entity, $module) as $line) {
                if ($line['state'] === RequiredVersusHeld::UNKNOWN) {
                    $notKnown[$module->key.'|'.$line['because']] = [
                        'en' => $module->label.': '.($line['because_label'] ?? $states[RequiredVersusHeld::UNKNOWN]['en']),
                        'ar' => $module->labelAr.': '.($line['because_label_ar'] ?? $states[RequiredVersusHeld::UNKNOWN]['ar']),
                    ];
                } elseif ($line['state'] !== RequiredVersusHeld::HELD) {
                    $gaps[] = [
                        'kind' => self::REQUIRED,
                        'what' => [
                            'en' => $line['label'].' ('.mb_strtolower($states[$line['state']]['en']).')',
                            'ar' => $line['label_ar'].' ('.$states[$line['state']]['ar'].')',
                        ],
                        'for' => ['en' => $module->label, 'ar' => $module->labelAr],
                        'place' => $line['jurisdiction'] === null ? null : ['en' => $line['jurisdiction']['name'], 'ar' => $line['jurisdiction']['name_ar'] ?? $line['jurisdiction']['name']],
                        'due_on' => null,
                        'waiting_to_be_read' => 0,
                        'record' => ['kind' => 'compliance_requirement', 'id' => (int) $line['requirement_id']],
                        'rule_version_id' => null,
                    ];
                }
            }
        }

        return [$gaps, array_values($notKnown)];
    }

    /**
     * @param  list<array<string, mixed>>  $items  of `MissingFacts`
     * @return list<array<string, mixed>>
     */
    private function facts(array $items): array
    {
        return array_map(static fn (array $item): array => [
            'kind' => self::FACT,
            'what' => [
                'en' => $item['called']['en'] ?? (string) $item['why']['en'],
                'ar' => $item['called']['ar'] ?? $item['called']['en'] ?? (string) $item['why']['ar'],
            ],
            'for' => [
                'en' => implode(', ', array_unique(array_map(static fn (array $one): string => (string) $one['title']['en'], array_slice($item['obligations'], 0, 5)))),
                'ar' => implode('، ', array_unique(array_map(static fn (array $one): string => (string) ($one['title']['ar'] ?? $one['title']['en']), array_slice($item['obligations'], 0, 5)))),
            ],
            'place' => null,
            'due_on' => null,
            'waiting_to_be_read' => 0,
            'why' => ['en' => $item['why']['en'], 'ar' => $item['why']['ar']],
            'what_settles_it' => ['en' => $item['remediation']['en'], 'ar' => $item['remediation']['ar']],
            'holds_up' => count($item['obligations']),
            'record' => ['kind' => 'legal_obligation', 'id' => (int) $item['obligations'][0]['id']],
            'rule_version_id' => null,
        ], $items);
    }

    /**
     * @param  array{en: string, ar?: ?string}  $title
     * @return array{en: string, ar: string}
     */
    private static function period(array $title, string $period): array
    {
        $of = $period === '' ? '' : ' ('.$period.')';

        return ['en' => $title['en'].$of, 'ar' => ($title['ar'] ?? $title['en']).$of];
    }
}
