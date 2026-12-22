<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use App\Domain\Platform\EncryptedAtRest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** The keys and the disk an installation has to have, beside its database. */
final class InstallationNeeds
{
    /** @return list<Finding> */
    public function findings(): array
    {
        return [$this->applicationKey(), $this->sealKey(), $this->disk()];
    }

    /** A key that opens nothing stored here belongs to another installation, and everything would be sealed with it from now on. */
    private function applicationKey(): Finding
    {
        if ((string) config('app.key') === '') {
            return Finding::stop('APP_KEY is empty', 'Put back the key this installation was using. On a new installation, generate one.');
        }

        foreach (EncryptedAtRest::COLUMNS as $table => $columns) {
            foreach (Schema::hasTable($table) ? $columns : [] as $column) {
                $sealed = Schema::hasColumn($table, $column) ? DB::table($table)->whereNotNull($column)->where($column, '<>', '')->value($column) : null;

                if ($sealed === null) {
                    continue;
                }

                try {
                    Crypt::decryptString((string) $sealed);

                    return Finding::met('APP_KEY opens what is stored here');
                } catch (DecryptException) {
                    return Finding::stop(
                        "APP_KEY does not open what is stored in {$table}",
                        'It is not the key this database was used with. Put that one back, or list it in APP_PREVIOUS_KEYS.',
                    );
                }
            }
        }

        return Finding::met('APP_KEY is set, and nothing is sealed yet to try it on');
    }

    private function sealKey(): Finding
    {
        return (string) config('premier.audit.seal_key') !== ''
            ? Finding::met('AUDIT_SEAL_KEY is set')
            : Finding::care(
                'AUDIT_SEAL_KEY is empty, so the audit trail is marked with a key made from APP_KEY',
                'Generate one with openssl rand -hex 32, and keep a copy where the backups are not. It can be set later: what was marked before stays readable.',
            );
    }

    private function disk(): Finding
    {
        $root = (string) config('filesystems.disks.local.root');

        return File::isDirectory($root) && File::isWritable($root)
            ? Finding::met('the stored files can be written to')
            : Finding::care('the directory of the stored files cannot be written to', "Let the user the application runs as own {$root}, or no paper, receipt or export can be kept.");
    }
}
