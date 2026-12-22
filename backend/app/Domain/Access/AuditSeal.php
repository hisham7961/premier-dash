<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AuditLog;

/**
 * The mark that shows whether something written to the audit trail still says what was written.
 *
 * A keyed digest. Whoever can write to the database and does not hold this application's key can
 * change an entry and cannot make the mark that would go with the change.
 *
 * It is a check on the database and not on the application: anybody who holds the key can make
 * both. `premier.audit.seal_key` lets the key be kept away from everything else.
 */
final class AuditSeal
{
    private const PURPOSE = 'premier.audit-trail';

    /**
     * The mark for an entry about to be written.
     *
     * The account and the company are written into the mark as well as covered by it. Removing
     * either clears its key from the entry, and that is not the same thing as somebody changing who
     * did it.
     */
    public static function ofEntry(AuditLog $entry): string
    {
        $who = (string) ($entry->getAttributes()['user_id'] ?? '');
        $company = (string) ($entry->getAttributes()['company_id'] ?? '');

        return "{$who}/{$company}/".self::of(self::text($entry, $who, $company));
    }

    /** Whether an entry is the one that was marked. Null when it was marked with a key no longer held. */
    public static function holdsFor(AuditLog $entry): ?bool
    {
        $parts = explode('/', (string) $entry->getAttributes()['seal'], 3);

        if (count($parts) !== 3) {
            return false;
        }

        [$who, $company, $mark] = $parts;

        foreach (['user_id' => $who, 'company_id' => $company] as $key => $written) {
            $now = $entry->getAttributes()[$key] ?? null;

            if ($now !== null && (string) $now !== $written) {
                return false;
            }
        }

        return self::matches(self::text($entry, $who, $company), $mark);
    }

    /** What an entry written before there were marks is known by inside a sealed batch. */
    public static function digestOf(AuditLog $entry): string
    {
        // Without the two keys a removal clears, since nothing recorded what they were.
        return hash('sha256', self::text($entry, '', ''));
    }

    public static function of(string $text): string
    {
        $keys = self::keys();
        $id = array_key_first($keys);

        return $id.':'.hash_hmac('sha256', $text, $keys[$id]);
    }

    /** Null when the text was marked with a key this application no longer holds. */
    public static function matches(string $text, string $mark): ?bool
    {
        [$id, $digest] = array_pad(explode(':', $mark, 2), 2, '');
        $key = self::keys()[$id] ?? null;

        return $key === null ? null : hash_equals(hash_hmac('sha256', $text, $key), $digest);
    }

    /**
     * Every column a reader is shown, in one spelling.
     *
     * The two documents are read back out of `jsonb`, which keeps neither the order of the keys nor
     * the way a number was written, so both are put in one order and one spelling first.
     */
    private static function text(AuditLog $entry, string $who, string $company): string
    {
        $written = $entry->getAttributes();

        return json_encode([
            'action' => (string) ($written['action'] ?? ''),
            'actor' => [(string) ($written['actor_type'] ?? 'user'), $written['actor_label'] ?? null, $who],
            'at' => $entry->created_at?->format('Y-m-d H:i:s'),
            'company' => $company,
            'from' => [$written['ip'] ?? null, $written['user_agent'] ?? null],
            'legal_entity' => (string) ($written['legal_entity_id'] ?? ''),
            'subject' => [$written['subject_type'] ?? null, $written['subject_id'] ?? null],
            'what' => [self::settled($written['changes'] ?? null), self::settled($written['context'] ?? null)],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function settled(mixed $document): mixed
    {
        return self::ordered(is_string($document) ? json_decode($document, true, 512, JSON_THROW_ON_ERROR) : $document);
    }

    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::ordered(...), $value);
    }

    /**
     * The key in use first, then every one an older mark may have been made with.
     *
     * @return non-empty-array<string, string>
     */
    private static function keys(): array
    {
        $secrets = [
            config('premier.audit.seal_key'),
            config('app.key'),
            ...(array) config('premier.audit.previous_seal_keys'),
            ...(array) config('app.previous_keys'),
        ];

        $keys = [];

        foreach (array_unique(array_filter($secrets, static fn (mixed $secret): bool => is_string($secret) && $secret !== '')) as $secret) {
            // A key of its own for this purpose, so a mark says nothing about the key it came from.
            $key = hash_hkdf('sha256', $secret, 32, self::PURPOSE);
            $keys[substr(hash('sha256', $key), 0, 8)] = $key;
        }

        return $keys !== [] ? $keys : throw new \LogicException('The audit trail cannot be sealed without an application key.');
    }
}
