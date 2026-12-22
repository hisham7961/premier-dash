<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Models\LegalEntityEstablishment;

/**
 * The seven kinds of record an entity's page is made of, kept apart by name.
 *
 * They are easy to take for one another and each answers a different question. A company in the ERP
 * is a set of books and not a legal person. A warehouse in the ERP is where stock is counted and not
 * somewhere the company is established. A branch is a place of the company and never a company of its
 * own. A planned scenario is about something nobody has done.
 */
final class RecordKind
{
    /** The company itself, as the law knows it. */
    public const LEGAL_ENTITY = 'legal_entity';

    /** A set of books in a connected ERP. */
    public const ERP_COMPANY = 'erp_company';

    /** A branch, registered as one. */
    public const BRANCH = 'branch';

    /** Any other place the company operates from. */
    public const ESTABLISHMENT = 'establishment';

    /** Where the ERP counts stock. */
    public const WAREHOUSE = 'warehouse';

    /** A registration with a tax authority. */
    public const TAX_REGISTRATION = 'tax_registration';

    /** A study or a simulation of something the company might do. */
    public const PLANNED_SCENARIO = 'planned_scenario';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::LEGAL_ENTITY, self::ERP_COMPANY, self::BRANCH, self::ESTABLISHMENT,
            self::WAREHOUSE, self::TAX_REGISTRATION, self::PLANNED_SCENARIO,
        ];
    }

    /** A legal place used as a warehouse is still a legal place. The ERP's warehouse is its own kind. */
    public static function ofPlace(LegalEntityEstablishment $place): string
    {
        return $place->kind === 'branch' ? self::BRANCH : self::ESTABLISHMENT;
    }
}
