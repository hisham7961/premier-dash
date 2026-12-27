<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Support\KeptFile;
use App\Domain\Support\SealBroken;
use App\Models\AiAttachment;
use App\Models\ReportExport;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Everything the platform encrypts before it stores it, and how it is brought under a new key.
 *
 * After `APP_KEY` changes, whatever was stored before still opens for as long as the old key is
 * listed in `APP_PREVIOUS_KEYS`. This closes it again under the new one, after which the old key
 * can be taken off the server.
 *
 * It reads the rows of every company, because a key belongs to none of them. A value is opened only
 * to be closed again, and nothing leaves here but how many there were.
 */
final class EncryptedAtRest
{
    /**
     * Columns whose whole value is one sealed text.
     *
     * @var array<string, list<string>>
     */
    public const COLUMNS = [
        'account_recoveries' => ['identity_checked', 'reason', 'new_secret'],
        'compliance_notices' => ['recipient', 'body'],
        'compliance_records' => ['personal_data'],
        'compliance_requirements' => ['counterparty'],
        'connect_deliveries' => ['sealed'],
        'connect_hooks' => ['sealed', 'sealed_before'],
        'connect_secrets' => ['sealed'],
        'fabric_ledger_entries' => ['about'],
        'fabric_movements' => ['about'],
        'fabric_person_keys' => ['secret'],
        'legal_obligation_contributions' => ['inputs_sealed'],
        'odoo_connections' => ['api_key_encrypted'],
        'platform_integrations' => ['secret_encrypted'],
        'product_adverse_event_changes' => ['reason'],
        'product_adverse_events' => ['reporter_name', 'reporter_contact', 'patient_description', 'narrative', 'assessment'],
        'research_adapters' => ['secret'],
        'users' => ['two_factor_secret', 'two_factor_recovery_codes'],
    ];

    /** The settings marked secret, whose value is sealed inside a document. */
    public const SETTINGS = 'app_settings';

    /** The files that arrived, on the disk. */
    public const FILES = 'ai_attachments';

    /** The files the platform made, on the disk. */
    public const MADE = 'report_exports';

    /** Sealed files in the platform's own folders that no row names. */
    public const IN_NO_RECORD = 'files in no record';

    /**
     * What was read when something was decided. The database never lets it be changed, so it stays
     * under the key it was written with. Without that key the decision stands and can no longer be
     * worked out again.
     *
     * @var array<string, list<string>>
     */
    public const KEPT_AS_WRITTEN = ['legal_obligation_evaluations' => ['inputs_sealed']];

    /**
     * What this says to the database while it writes. A row that is kept as it was written takes the
     * same words under another key from here, and no other change from anybody.
     */
    private const SEALING_AGAIN = 'premier.sealing_again';

    /** Under the key in use already. */
    public const CURRENT = 'current';

    /** Under an older key that is still listed. */
    public const OLDER = 'older';

    /** Opened by no key this application holds, or not the file that was recorded. Left as it is. */
    public const UNREADABLE = 'unreadable';

    /** Read, and could not be written again. Left as it is. */
    public const UNWRITTEN = 'unwritten';

    private readonly Encrypter $current;

    public function __construct(private readonly UnsealedFiles $unsealed)
    {
        // Without the previous keys, so that opening something with it says which key it is under.
        $this->current = new Encrypter(Crypt::getKey(), (string) config('app.cipher'));
    }

    /**
     * What is under which key, by the table it is in.
     *
     * With `$write`, whatever was under an older key is under the one in use afterwards. It can be
     * stopped at any moment and started again: each row and each file is finished by itself.
     *
     * @return array<string, array{current: int, older: int, unreadable: int, unwritten: int}>
     */
    public function run(bool $write): array
    {
        $found = [];

        foreach (self::COLUMNS as $table => $columns) {
            $found[$table] = $this->rows($table, $columns, fn (int $id): array => $this->row($table, $columns, $id, $write));
        }

        $found[self::SETTINGS] = $this->rows(self::SETTINGS, ['value'], fn (int $id): array => $this->setting($id, $write));
        $found[self::FILES] = $this->rows(self::FILES, ['path'], fn (int $id): array => $this->file($id, $write));
        $found[self::MADE] = $this->rows(self::MADE, ['file_path'], fn (int $id): array => $this->made($id, $write));
        $found[self::IN_NO_RECORD] = $this->inNoRecord($write);

        return $found;
    }

    /**
     * How much of what is kept as it was written is under which key.
     *
     * @return array<string, array{current: int, older: int, unreadable: int, unwritten: int}>
     */
    public function keptAsWritten(): array
    {
        $found = [];

        foreach (self::KEPT_AS_WRITTEN as $table => $columns) {
            $found[$table] = $this->rows($table, $columns, fn (int $id): array => $this->row($table, $columns, $id, false));
        }

        return $found;
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(int): list<string>  $each
     * @return array{current: int, older: int, unreadable: int, unwritten: int}
     */
    private function rows(string $table, array $columns, callable $each): array
    {
        $found = [self::CURRENT => 0, self::OLDER => 0, self::UNREADABLE => 0, self::UNWRITTEN => 0];

        DB::table($table)->select('id')
            ->where(static function ($query) use ($columns): void {
                array_map($query->orWhereNotNull(...), $columns);
            })
            ->chunkById(200, static function ($rows) use (&$found, $each): void {
                foreach ($rows as $row) {
                    foreach ($each((int) $row->id) as $outcome) {
                        $found[$outcome]++;
                    }
                }
            });

        return $found;
    }

    /**
     * One row, held while it is read and written so that a change somebody is making is not undone.
     *
     * Written beside the model, because the record has not changed: not its history, nor the hour it
     * was last touched.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function row(string $table, array $columns, int $id, bool $write): array
    {
        return DB::transaction(function () use ($table, $columns, $id, $write): array {
            $row = (array) DB::table($table)->where('id', $id)->lockForUpdate()->first($columns);
            $outcomes = [];
            $sealed = [];

            foreach (array_filter($row, static fn (mixed $value): bool => $value !== null && $value !== '') as $column => $value) {
                [$outcomes[], $again] = $this->sealedAgain((string) $value);

                if ($again !== null) {
                    $sealed[$column] = $again;
                }
            }

            if ($write && $sealed !== []) {
                DB::select('select set_config(?, ?, true)', [self::SEALING_AGAIN, 'yes']);
                DB::table($table)->where('id', $id)->update($sealed);
                DB::select('select set_config(?, ?, true)', [self::SEALING_AGAIN, '']);
            }

            return $outcomes;
        });
    }

    /** @return list<string> */
    private function setting(int $id, bool $write): array
    {
        return DB::transaction(function () use ($id, $write): array {
            $row = DB::table(self::SETTINGS)->where('id', $id)->lockForUpdate()->first(['value', 'is_secret']);
            $value = json_decode((string) $row?->value, true);

            if (! $row?->is_secret || ! is_string($value['v'] ?? null)) {
                return [];
            }

            [$outcome, $again] = $this->sealedAgain($value['v']);

            if ($write && $again !== null) {
                DB::table(self::SETTINGS)->where('id', $id)->update(['value' => json_encode(['v' => $again] + $value, JSON_THROW_ON_ERROR)]);
            }

            return [$outcome];
        });
    }

    /**
     * One stored original.
     *
     * What lies on the disk says whether it is sealed, and not the row: the row is behind where sealing
     * the older files was cut off, or where a database from before it was put back. It is written down
     * with the rest.
     *
     * The row is held for as long as this takes, so a file whose time to go comes meanwhile is not
     * put back. What is written is written beside the file, read back, and then renamed over it, so
     * the only copy there is is at every moment a whole one.
     *
     * @return list<string>
     */
    private function file(int $id, bool $write): array
    {
        return DB::transaction(function () use ($id, $write): array {
            $file = DB::table(self::FILES)->where('id', $id)->lockForUpdate()->first(['path', 'sha256', 'encryption']);

            if ($file?->path === null) {
                return [];
            }

            $disk = Storage::disk((new AiAttachment)->disk());
            $stored = $disk->get($file->path);
            $said = $file->encryption === AiAttachment::SEALED_WITH_APP_KEY;

            // As it arrived, which is no matter for a key. One that is not there either was never said to be sealed.
            if (! $said && ($stored === null || hash_equals((string) $file->sha256, hash('sha256', $stored)))) {
                return [];
            }

            [$outcome, $again, $plain] = $stored === null ? [self::UNREADABLE, null, null] : $this->sealedAgain($stored);

            if ($plain !== null && ! hash_equals((string) $file->sha256, hash('sha256', $plain))) {
                return [self::UNREADABLE];
            }

            if ($write && $again !== null && ! $this->unsealed->replace($disk, $file->path, $again)) {
                return [self::UNWRITTEN];
            }

            if ($write && ! $said && $plain !== null) {
                DB::table(self::FILES)->where('id', $id)->update(['encryption' => AiAttachment::SEALED_WITH_APP_KEY]);
            }

            return [$outcome];
        });
    }

    /**
     * One file the platform made. It is read to its end under one key and then under the others, a part
     * at a time, because it can be larger than what fits in memory.
     *
     * @return list<string>
     */
    private function made(int $id, bool $write): array
    {
        return DB::transaction(function () use ($id, $write): array {
            $export = ReportExport::query()->whereKey($id)->lockForUpdate()->first();

            if ($export?->file_path === null) {
                return [];
            }

            $said = $export->encryption !== null;

            // The file carries its own mark. The row can be behind it.
            if (! $said && KeptFile::on(ReportExport::disk(), $export->file_path)?->isSealed() !== true) {
                return [];
            }

            $outcome = $this->keptFile((string) $export->file_path, $export->content_sha256, $write);

            if ($write && ! $said && in_array($outcome, [self::CURRENT, self::OLDER], true)) {
                DB::table(self::MADE)->where('id', $id)->update(['encryption' => ReportExport::SEALED_WITH_APP_KEY]);
            }

            return [$outcome];
        });
    }

    /** One sealed file the platform made, wherever it is named. */
    private function keptFile(string $path, ?string $digest, bool $write): string
    {
        $open = static fn (?array $keys): ?KeptFile => KeptFile::on(ReportExport::disk(), $path, true, $keys);

        if ($open([Crypt::getKey()])?->is($digest) === true) {
            return self::CURRENT;
        }

        $file = $open(null);

        if ($file?->is($digest) !== true) {
            return self::UNREADABLE;
        }

        try {
            return ! $write || $file->sealAgain() ? self::OLDER : self::UNWRITTEN;
        } catch (SealBroken) {
            return self::UNREADABLE;
        }
    }

    /**
     * Sealed files that no row names: what a stopped worker left, or what lay there when an older
     * database was put back. Nobody opens one through the platform, and an older key still would.
     *
     * One that is not sealed is no matter for a key; `premier:seal-files` seals it.
     *
     * @return array{current: int, older: int, unreadable: int, unwritten: int}
     */
    private function inNoRecord(bool $write): array
    {
        $found = [self::CURRENT => 0, self::OLDER => 0, self::UNREADABLE => 0, self::UNWRITTEN => 0];
        $disk = Storage::disk((new AiAttachment)->disk());

        foreach ($this->unsealed->arrivedInNoRecord() as $path) {
            $stored = $disk->get($path);

            if ($stored === null || ! Encrypter::appearsEncrypted($stored)) {
                continue;
            }

            [$outcome, $again] = $this->sealedAgain($stored);

            if ($write && $again !== null && ! $this->unsealed->replace($disk, $path, $again)) {
                $outcome = self::UNWRITTEN;
            }

            $found[$outcome]++;
        }

        foreach ($this->unsealed->madeInNoRecord() as $path) {
            if (KeptFile::on(ReportExport::disk(), $path)?->isSealed() === true) {
                $found[$this->keptFile($path, null, $write)]++;
            }
        }

        return $found;
    }

    /** @return array{0: string, 1: ?string, 2: ?string} what it was under, the same thing under the key in use where it was not, and what it says */
    private function sealedAgain(string $sealed): array
    {
        try {
            return [self::CURRENT, null, $this->current->decryptString($sealed)];
        } catch (DecryptException) {
            try {
                $plain = Crypt::decryptString($sealed);
            } catch (DecryptException) {
                return [self::UNREADABLE, null, null];
            }

            return [self::OLDER, $this->current->encryptString($plain), $plain];
        }
    }
}
