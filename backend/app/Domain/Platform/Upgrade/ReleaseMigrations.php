<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\File;

/** Which changes to the schema this release brings, and which of them have no way back. */
final class ReleaseMigrations
{
    private readonly Migrator $migrator;

    public function __construct()
    {
        $this->migrator = app('migrator');
    }

    /** @return list<string> in the order they run */
    public function pending(): array
    {
        return array_keys(array_diff_key($this->files(), array_flip($this->onRecord())));
    }

    /**
     * On record in the database and not in this release, which is then the older of the two.
     *
     * @return list<string>
     */
    public function newerThanThisRelease(): array
    {
        return array_values(array_diff($this->onRecord(), array_keys($this->files())));
    }

    public function isFirstInstallation(): bool
    {
        return $this->onRecord() === [];
    }

    /**
     * Of these, the ones whose way back does nothing: what they did stays done.
     *
     * Read from the file rather than kept in a list, so that a new one cannot be forgotten.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function thatStay(array $names): array
    {
        $files = $this->files();

        return array_values(array_filter($names, static fn (string $name): bool => self::doesNothing(File::get($files[$name]))));
    }

    private static function doesNothing(string $source): bool
    {
        $code = implode('', array_map(
            static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
            token_get_all($source),
        ));

        return ! str_contains($code, 'function down(') || preg_match('/function down\(\)\s*:\s*void\s*\{\s*\}/', $code) === 1;
    }

    /** @return array<string, string> */
    private function files(): array
    {
        return $this->migrator->getMigrationFiles([...$this->migrator->paths(), database_path('migrations')]);
    }

    /** @return list<string> */
    private function onRecord(): array
    {
        return $this->migrator->repositoryExists() ? array_values($this->migrator->getRepository()->getRan()) : [];
    }
}
