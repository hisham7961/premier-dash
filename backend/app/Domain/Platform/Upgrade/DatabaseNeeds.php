<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Illuminate\Support\Facades\DB;

/**
 * What the database server has to offer before the schema of this release can be put on it.
 *
 * Asked before anything is changed, because each of these would otherwise be found by the migration
 * that needs it, with everything before it already done.
 */
final class DatabaseNeeds
{
    /** What the migrations install. `btree_gist` keeps two periods of one thing apart, `pg_trgm` searches inside a word. */
    public const EXTENSIONS = ['btree_gist', 'pg_trgm'];

    /** The first that counts two missing values as the same one in a unique index, which some of ours do. */
    public const OLDEST_SERVER = 15;

    /** @return list<Finding> */
    public function findings(): array
    {
        return [$this->server(), $this->tables(), ...$this->addedToTheDatabase(), $this->locks()];
    }

    private function server(): Finding
    {
        $version = (int) DB::scalar("select current_setting('server_version_num')::int");
        $said = 'PostgreSQL '.DB::scalar("select split_part(current_setting('server_version'), ' ', 1)");

        return intdiv($version, 10000) >= self::OLDEST_SERVER
            ? Finding::met($said)
            : Finding::stop($said.' is too old for this release', 'Move the database to PostgreSQL 16 first, from a backup.');
    }

    private function tables(): Finding
    {
        return DB::scalar("select has_schema_privilege(current_schema(), 'CREATE')")
            ? Finding::met('this database user may create tables')
            : Finding::stop(
                'this database user may not create tables here',
                'As the owner of the database: GRANT CREATE ON SCHEMA '.DB::scalar('select current_schema()').' TO '.DB::scalar('select quote_ident(current_user)').';',
            );
    }

    /** @return list<Finding> */
    private function addedToTheDatabase(): array
    {
        $offered = collect(DB::select(
            'select e.name, e.installed_version is not null as installed,
                    (select bool_or(v.trusted) from pg_available_extension_versions v where v.name = e.name) as trusted
               from pg_available_extensions e where e.name = any(string_to_array(?, \',\'))',
            [implode(',', self::EXTENSIONS)],
        ))->keyBy('name');

        // A trusted extension is installed by whoever may create things in the database; any other
        // only by a superuser.
        $superuser = (bool) DB::scalar('select rolsuper from pg_roles where rolname = current_user');
        $mayCreate = (bool) DB::scalar("select has_database_privilege(current_database(), 'CREATE')");

        return array_map(static function (string $name) use ($offered, $superuser, $mayCreate): Finding {
            $extension = $offered->get($name);

            return match (true) {
                $extension === null => Finding::stop(
                    "the server does not have the extension {$name}",
                    'Install the package that carries it, postgresql-contrib on most systems. The image postgres:16-alpine has it.',
                ),
                (bool) $extension->installed => Finding::met("the extension {$name} is installed"),
                $superuser || ($extension->trusted && $mayCreate) => Finding::met("the extension {$name} is not installed, and the migrations install it"),
                default => Finding::stop(
                    "the extension {$name} is not installed, and this database user may not install it",
                    "As a superuser of the database: CREATE EXTENSION {$name};",
                ),
            };
        }, self::EXTENSIONS);
    }

    /**
     * Whether everything there is could be held at once.
     *
     * A backup holds a lock on every table until it is finished, and putting one company back holds
     * them on most tables and their indexes. Room that covers all of them covers both.
     */
    private function locks(): Finding
    {
        $room = (int) DB::scalar("select current_setting('max_locks_per_transaction')::int * (current_setting('max_connections')::int + current_setting('max_prepared_transactions')::int)");
        $there = (int) DB::scalar("select count(*) from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = current_schema() and c.relkind in ('r', 'i', 'S', 'p', 'I', 'v', 'm')");
        $said = sprintf('room for %s locks, for %s tables, indexes and sequences', number_format($room), number_format($there));

        return $room >= $there
            ? Finding::met($said)
            : Finding::stop('only '.$said, 'Set max_locks_per_transaction = '.max(256, (int) ceil(2 * $there / max(1, (int) DB::scalar("select current_setting('max_connections')::int")))).' in the database server and restart it.');
    }
}
