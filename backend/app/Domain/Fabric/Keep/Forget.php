<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Keep;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\ForgetsAPerson;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Fabric\Intake\Tables;
use App\Domain\Support\CanonicalJson;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Somebody asks a company to be forgotten. Whatever stands for them, in facts and in every state that was told, becomes
 * one digest that was made of nothing, so the orders stay and nobody can be found by them.
 *
 * The trail says that it was done, by whom and how many rows it met, and not for whom. There is no list of the forgotten,
 * so a later order makes a new customer; the old ones stay nobody's when their source is read again.
 */
final readonly class Forget
{
    /** @param  iterable<ForgetsAPerson>  $others */
    public function __construct(private Persons $persons, private Tables $tables, private LegalEntityContext $entities, private AuditLogger $audit, private iterable $others = []) {}

    /**
     * @param  string  $kind  as `Persons::digest` takes it
     * @return int rows of facts and records that spoke of them
     */
    public function person(LegalEntity $company, string $kind, string $value, User $by): int
    {
        if (! $by->hasPermission(P::ENTERPRISE_ADMINISTER) || ! $this->entities->allows((int) $company->id)) {
            throw new AuthorizationException;
        }

        $id = (int) $company->id;

        return $this->entities->runOnly($id, fn (): int => DB::transaction(function () use ($company, $id, $kind, $value, $by): int {
            $sources = ConnectSource::query()->orderBy('id')->pluck('id')->map(intval(...))->all();
            // A dash or a nought is nobody, and must not be taken for everybody of whom nothing else is known.
            $digest = $this->persons->digest($id, $kind, $value) ?? throw new InvalidArgumentException('Nobody is told by this.');
            // A number of a shop is somebody else in every shop, and any of them may be meant.
            $digests = $digest[0] === 'n' ? array_map(fn (int $source): string => $this->persons->ofSource($id, $source, $digest), $sources) : [$digest];
            $instead = 'x'.bin2hex(random_bytes(32));
            $met = 0;

            foreach (Datasets::all() as $set) {
                if (($field = $set->person()) === null) {
                    continue;
                }

                // Nobody brings them in again while this goes on.
                foreach ($sources as $source) {
                    $this->tables->takeTurns($source, $set->key);
                }

                $met += DB::update("update {$set->table()} set \"{$field}\" = ? where legal_entity_id = ? and \"{$field}\" = any (?::text[])", [$instead, $id, '{'.implode(',', $digests).'}']);
                $met += $this->records($id, $set->key, $field, $digests, $instead);
            }

            foreach ($this->others as $other) {
                $met += $other->forget($id, $digests, $instead);
            }

            $this->audit->log('enterprise.facts.person_forgotten', $company, [], ['legal_entity_id' => $id, 'rows' => $met], $by);

            return $met;
        }, 3));
    }

    /** @param  list<string>  $digests */
    private function records(int $company, string $dataset, string $field, array $digests, string $instead): int
    {
        $met = 0;
        DB::statement("set local premier.fabric_forgets = 'yes'");

        while (($records = DB::select('select id, body, digest, is_gone from fabric_records where legal_entity_id = ? and dataset = ? and person = any (?::text[]) order by id limit 500', [$company, $dataset, '{'.implode(',', $digests).'}'])) !== []) {
            foreach ($records as $record) {
                $body = (array) json_decode($record->body, true);

                if (isset($body[$field])) {
                    $body[$field] = $instead;
                }

                DB::update('update fabric_records set person = ?, body = ?, digest = ? where id = ? and legal_entity_id = ?',
                    [$instead, json_encode((object) $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $record->is_gone ? $record->digest : CanonicalJson::digest($body), $record->id, $company]);
                $met++;
            }
        }

        DB::statement('set local premier.fabric_forgets to default');

        return $met;
    }
}
