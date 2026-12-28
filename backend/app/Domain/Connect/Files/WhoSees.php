<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Models\ConnectImport;
use App\Models\User;

/**
 * Who is told what a file holds. That one came is for whoever may bring one, what was found in it for those who may read
 * what it is about, and its lines as they stand, with whatever somebody wrote in them, for fewer again.
 */
final class WhoSees
{
    private const BANK = 'bank_account';

    /** What was found in it: its days, its account, its first lines without what is sealed. */
    public static function whatItIsAbout(User $reader, ConnectImport $import): bool
    {
        return $import->dataset === null || self::holds($reader, $import, [Datasets::get($import->dataset)->permission]);
    }

    /**
     * Its lines as they stand: whoever brought it, who had them in hand, and those who may read everything that can be in
     * them. A file of a bank account is one of a bank whatever it was taken for, and one of which nobody said yet what it
     * is about can hold anything.
     */
    public static function itsLines(User $reader, ConnectImport $import): bool
    {
        if ((int) $import->brought_by === (int) $reader->id) {
            return true;
        }

        $about = array_filter([$import->dataset, $import->connectSource?->kind === self::BANK ? 'movements' : null]);
        $needs = [];

        foreach ($about === [] ? array_keys(Datasets::all()) : $about as $key) {
            $dataset = Datasets::get($key);
            $needs[$dataset->permission] = true;

            if (array_any($dataset->fields, static fn (Field $one): bool => $one->type === 'private')) {
                $needs[P::ENTERPRISE_VIEW_BANK_DETAILS] = true;
            }
        }

        return self::holds($reader, $import, array_keys($needs));
    }

    /** Whether they may say what it is about. A statement says so itself; of a table it is said by whoever sees its lines. */
    public static function maySayWhatItIs(User $reader, ConnectImport $import): bool
    {
        return Format::isAStatement($import->format) ? self::whatItIsAbout($reader, $import) : self::itsLines($reader, $import);
    }

    /** @param  list<string>  $needs */
    private static function holds(User $reader, ConnectImport $import, array $needs): bool
    {
        return array_all($needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($reader, $one, (int) $import->legal_entity_id));
    }
}
