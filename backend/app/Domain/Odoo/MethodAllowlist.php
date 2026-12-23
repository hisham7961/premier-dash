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
     * Methods that only read. Verified against the Odoo 19 ORM surface, and the grouped read of 20.0
     * against its published source.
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
        // What `read_group` was up to 19.0. In 20.0 that name asks another question, which answers rows
        // without names.
        'formatted_read_group',
        'search_fetch',
        // Odoo 18 replaced check_access_rights/check_access_rule with has_access,
        // check_access and _filtered_access. Two names stay listed: has_access is what this
        // codebase calls, and check_access_rights is kept only so a pre-18 database still
        // answers. Neither writes.
        //
        // `check_access` is deliberately NOT listed. On 18 and 19 it is `@api.private`, so a
        // remote call to it is refused whatever the access rights are — and the refusal looked
        // exactly like a real "no", which made the read-only verification report "read-only"
        // for a key it had never managed to ask about. A name that cannot be called remotely
        // does not belong on a remote allowlist.
        'has_access',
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
     * Layer 3: scan a request body for a nested method call, at any depth.
     *
     * Layer 1 checks the method on the envelope. This checks what the body would make Odoo do
     * once it gets there, which is a different question: `search_read` is a perfectly allowed
     * method, and a context that carries `force_method: action_confirm` is not.
     *
     * Only keys that name a method are inspected, never arbitrary values. That distinction is
     * the whole design: `['state', '=', 'cancel']` is an ordinary filter for cancelled orders,
     * and a scan that flagged every string matching a mutating method name would reject it.
     * Keys are what carry intent; values are data.
     */
    public static function assertBodyIsClean(string $model, string $method, array $payload): void
    {
        self::walk($payload, $model, $method);
    }

    /**
     * @param  array<array-key, mixed>  $node
     */
    private static function walk(array $node, string $model, string $method, string $path = ''): void
    {
        foreach ($node as $key => $value) {
            $here = $path === '' ? (string) $key : $path.'.'.$key;

            if (is_string($key) && self::keyNamesAMethod($key) && is_string($value) && ! self::isAllowed($value)) {
                throw new ForbiddenOdooMethod(
                    "Refused {$model}.{$method}: request body carries a nested method "
                    ."'{$value}' at '{$here}'."
                );
            }

            if (is_array($value)) {
                self::walk($value, $model, $method, $here);
            }
        }
    }

    /**
     * Whether a key is the kind that names a method to run, rather than data to match on.
     */
    private static function keyNamesAMethod(string $key): bool
    {
        $key = strtolower($key);

        if (in_array($key, ['method', 'func', 'call', 'action', 'callback', 'procedure'], true)) {
            return true;
        }

        // force_method, _method, default_method, on_method, and so on.
        return str_ends_with($key, '_method')
            || str_ends_with($key, '_call')
            || str_ends_with($key, '_action');
    }
}
