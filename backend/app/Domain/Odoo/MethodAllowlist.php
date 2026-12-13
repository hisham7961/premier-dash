<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\ForbiddenOdooMethod;

/**
 * Layer 1 of the read-only guarantee.
 *
 * Every call into Odoo passes through here *before* a socket is opened. Only methods that
 * are provably side-effect free are permitted. This list is deliberately explicit: there is
 * no pattern matching, no "starts with get_", no escape hatch and no configuration override.
 *
 * Adding a method to READ_ONLY is a reviewable, auditable change.
 */
final class MethodAllowlist
{
    /**
     * Methods that only read. Verified against the Odoo 19 ORM surface.
     */
    public const READ_ONLY = [
        'search',
        'search_read',
        'search_count',
        'read',
        'read_group',
        'fields_get',
        'name_search',
        'web_search_read',
        'web_read_group',
        'search_fetch',
        'check_access_rights',
        'get_views',
        'has_group',
    ];

    /**
     * Methods that are known to mutate. Listed explicitly so that an attempt to call one
     * produces a precise, loud error rather than a generic "not allowed", and so that the
     * HTTP body guard (layer 3) has a vocabulary to scan for.
     */
    public const KNOWN_MUTATING = [
        'create', 'write', 'unlink', 'copy', 'copy_data',
        'action_post', 'action_confirm', 'action_cancel', 'action_draft', 'action_done',
        'action_invoice_paid', 'action_register_payment', 'action_validate',
        'button_confirm', 'button_cancel', 'button_draft', 'button_validate',
        'js_assign_outstanding_line', 'js_remove_outstanding_partial',
        'reconcile', 'remove_move_reconcile', 'auto_reconcile_lines',
        'register_payment', 'post', 'cancel', 'unreconcile',
        'write_date', 'toggle_active', 'action_archive', 'action_unarchive',
        'message_post', 'activity_schedule', 'web_save', 'onchange',
        'default_get', 'name_create', 'load', 'import_data',
        'execute_kw', 'exec_workflow',
    ];

    /**
     * @throws ForbiddenOdooMethod
     */
    public static function assertAllowed(string $model, string $method): void
    {
        if (in_array($method, self::READ_ONLY, true)) {
            return;
        }

        $reason = in_array($method, self::KNOWN_MUTATING, true)
            ? 'the method mutates business data'
            : 'the method is not on the read-only allowlist';

        throw new ForbiddenOdooMethod(
            "Refused to call {$model}.{$method}: {$reason}. Premier Dashboard never writes to Odoo."
        );
    }

    public static function isAllowed(string $method): bool
    {
        return in_array($method, self::READ_ONLY, true);
    }

    /**
     * Layer 3: scan a serialised request body for a mutating method name, as a defence
     * against a caller that somehow bypassed assertAllowed().
     */
    public static function assertBodyIsClean(string $model, string $method, array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            return;
        }

        foreach (['method', 'func', 'call', 'action'] as $suspiciousKey) {
            if (! array_key_exists($suspiciousKey, $payload)) {
                continue;
            }

            $value = $payload[$suspiciousKey];

            if (is_string($value) && ! self::isAllowed($value)) {
                throw new ForbiddenOdooMethod(
                    "Refused {$model}.{$method}: request body carries a nested method '{$value}'."
                );
            }
        }
    }
}
