<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Profile\ExistingCompanies;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Give the companies that were already here a legal record each.
 *
 * Without `--write` it says what it would do and writes nothing. `--undo` takes away what it made
 * where nobody has worked on it since, and names what it left.
 */
final class BringInExistingCompanies extends Command
{
    protected $signature = 'premier:bring-in-companies
        {--write : Make the records. Without this nothing is written}
        {--undo : Take away the ones it made that nobody has worked on}
        {--by= : The email of the person it is done for. The first owner if left out}';

    protected $description = 'Give each company already here a legal record of its own, with its link to Odoo waiting to be confirmed';

    private const SAID = [
        ExistingCompanies::NEW => 'would get a record',
        ExistingCompanies::ALREADY_THERE => 'has one',
        ExistingCompanies::NO_COUNTRY => 'left alone: Odoo does not say which country it is in',
        ExistingCompanies::SAME_NUMBER => 'left alone: it has the same tax number as another, and a person has to say whether they are one company',
        ExistingCompanies::TAKEN_APART => 'left alone: somebody ended its link before',
    ];

    public function handle(LegalEntityContext $context, ExistingCompanies $companies, AuditLogger $audit): int
    {
        $by = $this->option('by') === null
            ? User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->first()
            : User::query()->where('email', (string) $this->option('by'))->first();

        if (! $by instanceof User || ! $by->is_active || ! $by->hasPermission(Permissions::LEGAL_MANAGE_ENTITIES)) {
            $this->error('Name somebody with an active account who may manage legal entities, with --by.');

            return self::FAILURE;
        }

        // Every company here, whoever is asked for: this is about the installation and not about
        // what one person can open.
        return $context->runUnscoped(fn (): int => $this->option('undo') === true
            ? $this->undo($companies, $audit, $by)
            : $this->bringIn($companies, $audit, $by));
    }

    private function bringIn(ExistingCompanies $companies, AuditLogger $audit, User $by): int
    {
        foreach ($companies->plan() as ['company' => $company, 'outcome' => $outcome, 'with' => $with]) {
            $this->line(sprintf('%s: %s%s.', $company->name, self::SAID[$outcome], $with === [] ? '' : ' ('.implode(', ', $with).')'));
        }

        if ($this->option('write') !== true) {
            $this->info('Nothing was written. Run it again with --write to make the records.');

            return self::SUCCESS;
        }

        $made = $companies->bringIn($by);

        foreach ($made as $entity) {
            $audit->log('legal.entity.brought_in', $entity, [], ['country_code' => $entity->country_code], $by);
        }

        $this->info(sprintf('%d records made. Each one\'s link to Odoo waits for somebody to confirm it.', count($made)));

        return self::SUCCESS;
    }

    private function undo(ExistingCompanies $companies, AuditLogger $audit, User $by): int
    {
        $done = $companies->takeAway();

        foreach ($done['gone'] as $entity) {
            $audit->log('legal.entity.brought_in_undone', null, [], ['legal_entity_id' => $entity], $by);
        }

        $this->info(sprintf('%d records taken away.', count($done['gone'])));

        foreach ($done['kept'] as $name) {
            $this->line($name.': kept, because somebody has worked on it.');
        }

        return self::SUCCESS;
    }
}
