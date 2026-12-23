<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;

/**
 * What an answer about the law stands on, collected while it is being made and kept with it.
 *
 * Each legal tool hands over its own disclosure: what it read, under which rule version, how fresh,
 * and what is missing. They are kept as fields, so a client can draw them beside the model's words
 * and nobody has to trust that the words repeat them.
 *
 * It also has the last word on the words. A sentence that settles a question of law is let through
 * only where a reading that stands behind it was made. Where every reading refused, or nothing was
 * read at all, the application's own sentence takes the place of the model's, on the screen and in
 * the stored turn alike, so that the next question is not asked on top of it.
 */
final class LegalBasis
{
    /** Longer lists are cut and say so: a citation nobody scrolls to is not one. */
    private const MOST_CITED = 60;

    private const MOST_READINGS = 10;

    /** @var array<string, array{en: string, ar: string}> */
    public const TITLES = [
        'legal_standing' => ['en' => 'Standing', 'ar' => 'الموقف القانوني'],
        'legal_obligations' => ['en' => 'Obligations', 'ar' => 'الالتزامات'],
        'legal_documents' => ['en' => 'Documents on file', 'ar' => 'المستندات المحفوظة'],
        'legal_missing_documents' => ['en' => 'What is missing', 'ar' => 'ما ينقص'],
        'legal_law' => ['en' => 'The rules in force', 'ar' => 'القواعد السارية'],
        'legal_contract_review' => ['en' => 'Clauses found in the contract', 'ar' => 'البنود التي وُجدت في العقد'],
        'legal_contract_draft' => ['en' => 'Drafts that can be begun', 'ar' => 'مسودات يمكن البدء بها'],
        'legal_expansion' => ['en' => 'What a market asks for', 'ar' => 'ما يطلبه السوق'],
        'legal_risks' => ['en' => 'Risks on the register', 'ar' => 'المخاطر المسجّلة'],
        'legal_remediation_proposals' => ['en' => 'Proposed next steps', 'ar' => 'خطوات مقترحة'],
        'legal_tax_due' => ['en' => 'Tax due and expected', 'ar' => 'الضريبة المستحقة والمتوقعة'],
        'legal_workpaper_pack' => ['en' => 'Workpapers', 'ar' => 'أوراق العمل'],
    ];

    /** @var array<string, array<string, mixed>> the last reading of each tool, by its key */
    private array $readings = [];

    /** @var array<string, array<string, mixed>> the last table of each tool, by its key */
    private array $tables = [];

    /** Everything the legal tools handed over, as text: what a citation in the answer is looked up in. */
    private string $given = '';

    private bool $touched = false;

    /** Whether a tool belongs to the legal centre. */
    public static function covers(string $tool): bool
    {
        return isset(self::TITLES[$tool]);
    }

    public function take(string $tool, ToolResult $result): void
    {
        if (! self::covers($tool)) {
            return;
        }

        $this->touched = true;
        $payload = $result->data;
        $this->given .= "\n".json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if (is_array($payload['columns'] ?? null)) {
            $this->tables[$tool] = $payload;
        }

        $disclosure = is_array($payload['disclosure'] ?? null) ? $payload['disclosure'] : null;
        $state = $payload['grounding']['state'] ?? null;
        $evidence = array_values((array) ($disclosure['evidence'] ?? $result->sources));

        // The one asked again is the refined question, and the answer was written from that.
        unset($this->readings[$tool]);
        $this->readings[$tool] = [
            'tool' => $tool,
            'title' => self::TITLES[$tool],
            // A tool that settles nothing about the law says nothing about grounding, and what it read
            // is then a reason to doubt a claim, never a reason to believe one.
            'grounding' => [
                'state' => self::settledBy($state, $disclosure),
                'reason' => is_string($payload['grounding']['reason'] ?? null) ? $payload['grounding']['reason'] : null,
            ],
            'disclosure' => $disclosure === null ? null : ['evidence' => array_slice($evidence, 0, self::MOST_CITED)] + array_diff_key($disclosure, ['statement' => true]),
            'evidence_total' => count($evidence),
        ];
    }

    /**
     * How far a reading settles anything. One that leaves out what it rests on, or how fresh that is,
     * settles nothing, whatever it says of itself.
     *
     * @param  array<string, mixed>|null  $disclosure
     */
    private static function settledBy(mixed $state, ?array $disclosure): string
    {
        return match (true) {
            ! in_array($state, GroundingGate::STATES, true) => GroundingGate::UNCERTAIN,
            $state === GroundingGate::GROUNDED && ($disclosure['complete'] ?? false) !== true => GroundingGate::UNCERTAIN,
            default => $state,
        };
    }

    public function touched(): bool
    {
        return $this->touched;
    }

    /**
     * The payload of every legal tool that measured something, in the order they were last asked.
     *
     * @return list<array{title: array{en: string, ar: string}, payload: array<string, mixed>}>
     */
    public function tables(): array
    {
        return array_map(
            static fn (string $tool, array $payload): array => ['title' => self::TITLES[$tool], 'payload' => $payload],
            array_keys($this->tables),
            array_values($this->tables),
        );
    }

    /** The weakest thing the answer may lean on, or `refused` where nothing was read. */
    public function standing(): string
    {
        $states = array_map(static fn (array $reading): string => $reading['grounding']['state'], array_values($this->readings));

        return match (true) {
            $states === [], array_unique($states) === [GroundingGate::REFUSED] => GroundingGate::REFUSED,
            array_unique($states) === [GroundingGate::GROUNDED] => GroundingGate::GROUNDED,
            default => GroundingGate::UNCERTAIN,
        };
    }

    /**
     * What becomes of the model's words, and how many of its claims were let through with a doubt beside
     * them.
     *
     * @param  bool  $isLegal  whether the legal specialist answered, or a legal tool ran for another one
     * @return array{text: ?string, withdrawn: bool, unsettled: int, notes: list<array{en: string, ar: string}>}
     */
    public function weigh(?string $text, bool $isLegal, bool $arabic): array
    {
        $claims = LegalClaims::in($text);
        $invented = LegalClaims::unresolvedCitations($text, $this->given);
        $forms = LegalClaims::unknownForms($text, $this->given);
        $standing = $this->standing();

        if ($isLegal && ($invented !== [] || $forms !== [] || ($claims !== [] && $standing === GroundingGate::REFUSED))) {
            $why = match (true) {
                $invented !== [] => self::citedNothing(),
                $forms !== [] => self::noSuchForm(),
                default => self::nothingBehindIt(),
            };

            return ['text' => $why[$arabic ? 'ar' : 'en'], 'withdrawn' => true, 'unsettled' => 0, 'notes' => []];
        }

        $notes = [];
        $unsettled = $this->touched && $standing === GroundingGate::GROUNDED ? [] : $claims;

        if ($unsettled !== []) {
            $notes[] = self::notSettled($unsettled);
        }

        if ([...$invented, ...$forms] !== []) {
            $notes[] = [
                'en' => 'No record here holds these: '.implode(', ', [...$invented, ...$forms]).'. The answer cites them from the model’s own memory.',
                'ar' => 'لا يوجد في السجلات ما يطابق: '.implode('، ', [...$invented, ...$forms]).'. وقد ذكرها الجواب من ذاكرة النموذج.',
            ];
        }

        return ['text' => $text, 'withdrawn' => false, 'unsettled' => count($unsettled), 'notes' => $notes];
    }

    /**
     * What is stored with the answer and drawn beside it.
     *
     * What a model wrote about the law is a draft whatever it rests on, and is kept as one: nobody who
     * answers for the position has read it. Where its words were withdrawn there is no draft left, since
     * the sentence in their place is the application's own.
     *
     * @param  int  $unsettled  how many of its claims no approved rule and evidence settle
     * @return array{draft: bool, standing: string, withdrawn: bool, unsettled: int, readings: list<array<string, mixed>>, readings_left_out: int, statement: array{en: string, ar: string}}
     */
    public function toArray(bool $withdrawn, int $unsettled = 0): array
    {
        return [
            'draft' => ! $withdrawn,
            'standing' => $this->standing(),
            'withdrawn' => $withdrawn,
            'unsettled' => $unsettled,
            'readings' => array_slice(array_values($this->readings), 0, self::MOST_READINGS),
            'readings_left_out' => max(0, count($this->readings) - self::MOST_READINGS),
            'statement' => LegalDisclosure::statement(),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function nothingBehindIt(): array
    {
        return [
            'en' => 'No approved rule behind this question could be read, so nothing is stated about what the law requires. '
                .'What was read, and what is missing, is shown with this answer.',
            'ar' => 'تعذّرت قراءة قاعدة معتمدة وراء هذا السؤال، فلا يُقرَّر هنا شيء عمّا يطلبه القانون. '
                .'ويظهر مع هذا الجواب ما قُرئ وما ينقص.',
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function citedNothing(): array
    {
        return [
            'en' => 'The answer that came back cited a law or an article that no record here holds, so it is not shown. '
                .'What was read is shown below.',
            'ar' => 'استند الجواب الذي ورد إلى قانون أو مادة لا يوجد لها سجل هنا، فلم يُعرض. ويظهر أدناه ما قُرئ.',
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function noSuchForm(): array
    {
        return [
            'en' => 'The answer that came back named a form that no approved rule here names, so it is not shown. '
                .'What was read is shown below.',
            'ar' => 'ذكر الجواب الذي ورد نموذجاً لا تسمّيه أي قاعدة معتمدة هنا، فلم يُعرض. ويظهر أدناه ما قُرئ.',
        ];
    }

    /**
     * @param  list<string>  $claims
     * @return array{en: string, ar: string}
     */
    private static function notSettled(array $claims): array
    {
        $quoted = array_map(static fn (string $claim): string => mb_strimwidth($claim, 0, 220, '…'), array_slice($claims, 0, 4));

        return [
            'en' => 'Not settled by an approved rule and the evidence on file: “'.implode('” “', $quoted).'”',
            'ar' => 'لم يُحسم هذا بقاعدة معتمدة ودليل محفوظ: «'.implode('» «', $quoted).'»',
        ];
    }
}
