<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * The operations a guardrail may watch, hold or refuse. All of them, and nothing else.
 *
 * Every entry is something this platform does to its own records: writing a file from figures it
 * already holds, recording a decision, moving a period of its own from one state to the next. None
 * reaches the accounting system, a bank or an authority, because this platform cannot. A policy that
 * names anything else is refused by name rather than saved and ignored: a guardrail that looked as
 * though it stopped a sale and did not would be worse than none.
 *
 * `scope` says whose operation it is, `touches` which records it reads or writes, and `effect` what
 * changes outside this platform, which is always nothing. `GuardrailBoundaryTest` holds that, and
 * holds every route that carries a guard to an entry here.
 *
 * `subject` says what one attempt is about, so that an override covers the report somebody was
 * refused and not every report there is.
 */
final class GuardedOperation
{
    /** A report or a table written to a file for somebody to take away. */
    public const EXPORT = 'export.produce';

    /** A decision on an approval about one company or one legal person. */
    public const APPROVAL = 'approval.grant';

    /** A draft marked final. */
    public const DRAFT = 'draft.finalise';

    /** The assistant reading the business's figures or registers for somebody. */
    public const TOOL_CALL = 'assistant.tool_call';

    /** A set of books moved forward towards its close. */
    public const CLOSING = 'closing.advance';

    /** A signed-off set of books opened again. */
    public const REOPENING = 'closing.reopen';

    /** Nothing leaves. The only value an entry may carry, and a test says so. */
    public const EFFECT_NONE = 'none';

    public const PER_COMPANY = 'company';

    public const PER_ENTITY = 'legal_entity';

    /** Whichever of the two the record names. */
    public const PER_RECORD = 'record';

    /**
     * `reads_accounts` marks the ones that rest on figures arriving from outside, for which a feed
     * that has stopped is a reason to look twice.
     *
     * @return array<string, array{scope: string, touches: list<string>, effect: string, reads_accounts: bool, subject: string, summary: list<string>}>
     */
    public static function catalogue(): array
    {
        return [
            self::EXPORT => [
                'scope' => self::PER_COMPANY,
                'touches' => ['report_figures', 'export_file'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => true,
                'subject' => 'report',
                'summary' => ['report', 'format', 'from', 'to'],
            ],
            self::APPROVAL => [
                'scope' => self::PER_RECORD,
                'touches' => ['approval_record'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => false,
                'subject' => 'approval',
                'summary' => ['approval', 'approved_operation'],
            ],
            self::DRAFT => [
                'scope' => self::PER_ENTITY,
                'touches' => ['draft_record'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => false,
                'subject' => 'draft',
                'summary' => ['draft', 'state'],
            ],
            self::TOOL_CALL => [
                'scope' => self::PER_COMPANY,
                'touches' => ['assistant_reading'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => true,
                'subject' => 'tool',
                'summary' => ['tool'],
            ],
            self::CLOSING => [
                'scope' => self::PER_COMPANY,
                'touches' => ['closing_period'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => true,
                'subject' => 'closing_period',
                'summary' => ['closing_period', 'state'],
            ],
            self::REOPENING => [
                'scope' => self::PER_COMPANY,
                'touches' => ['closing_period'],
                'effect' => self::EFFECT_NONE,
                'reads_accounts' => false,
                'subject' => 'closing_period',
                'summary' => ['closing_period'],
            ],
        ];
    }

    /**
     * The first word of an operation that belongs to somebody else's system.
     *
     * Only used to say the more useful of two sentences. Anything not in the catalogue is refused
     * whether or not it is named here.
     *
     * @var list<string>
     */
    private const OUTSIDE = [
        'odoo', 'sale', 'sales', 'invoice', 'bill', 'purchase', 'payment', 'bank', 'stock', 'inventory',
        'customs', 'shipping', 'payroll', 'authority', 'filing', 'tax_portal', 'email', 'message', 'webhook',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $operation): bool
    {
        return isset(self::catalogue()[$operation]);
    }

    /**
     * Why a policy may not name this operation, or null where it may.
     */
    public static function refusal(string $operation): ?string
    {
        if (self::exists($operation)) {
            return null;
        }

        $first = strtolower((string) strtok($operation, '.:/ '));

        return in_array($first, self::OUTSIDE, true)
            ? 'operation_is_outside_this_platform'
            : 'operation_is_not_one_a_guardrail_may_cover';
    }

    public static function readsAccounts(string $operation): bool
    {
        return self::catalogue()[$operation]['reads_accounts'] ?? false;
    }

    /**
     * What a decision may repeat about an attempt.
     *
     * An allowlist, because everything else in a request is somebody's business: a filter can name a
     * customer and a note can say anything.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, string|int|bool|null>
     */
    public static function summarise(string $operation, array $given): array
    {
        $allowed = self::catalogue()[$operation]['summary'] ?? [];
        $kept = [];

        foreach ($allowed as $key) {
            $value = $given[$key] ?? null;

            if (is_int($value) || is_bool($value)) {
                $kept[$key] = $value;
            } elseif (is_string($value) && $value !== '') {
                $kept[$key] = mb_substr($value, 0, 120);
            }
        }

        return $kept;
    }
}
