<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Capabilities\TellsWhatIsThere;
use App\Domain\Legal\Discovery\LawAllowances;
use App\Domain\Legal\Fetch\Search\FindsOfficialPages;
use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\NoTaxonomyValidator;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalAccountingImport;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFormDefinition;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxonomy;
use App\Models\OdooConnection;
use App\Models\SanctionsListVersion;
use InvalidArgumentException;

/**
 * Which of the things the compliance centre stands on this installation has, read off what is on
 * record and never off a setting somebody could tick.
 *
 * One of a kind is enough to say that the kind is there. Whether it is there for a particular place
 * is what the page about that place says.
 */
final class WhatIsThere implements TellsWhatIsThere
{
    private const SOURCES = [
        Prerequisite::CORPORATE_REGISTER => ComplianceModuleRegistry::SOURCE_CORPORATE_REGISTER,
        Prerequisite::EINVOICING_NETWORK => ComplianceModuleRegistry::SOURCE_EINVOICING_NETWORK,
        Prerequisite::IP_OFFICE => ComplianceModuleRegistry::SOURCE_IP_OFFICE,
        Prerequisite::INSURER_RECORDS => ComplianceModuleRegistry::SOURCE_INSURER_RECORDS,
        Prerequisite::PAYROLL_SYSTEM => ComplianceModuleRegistry::SOURCE_PAYROLL_SYSTEM,
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(
        private readonly FilingConnectors $connectors,
        private readonly TaxonomyValidator $validator,
        private readonly FindsOfficialPages $web,
        private readonly LawAllowances $allowances,
    ) {}

    public function has(string $prerequisite): bool
    {
        return $this->known[$prerequisite] ??= isset(self::SOURCES[$prerequisite])
            ? ExternalSourceRegistry::for(self::SOURCES[$prerequisite])->isConfigured()
            : $this->look($prerequisite);
    }

    private function look(string $prerequisite): bool
    {
        return match ($prerequisite) {
            Prerequisite::OFFICIAL_TEXTS => LegalSourceVersion::query()->where('status', LegalSourceVersion::ACCEPTED)->exists(),
            Prerequisite::APPROVED_RULES => LegalRuleVersion::query()->where('status', LegalRuleVersion::ACTIVE)
                ->whereHas('rule', static fn ($rule) => $rule
                    ->whereIn('country_pack_id', CountryPack::query()->real()->select('id'))
                    ->whereIn('country_pack_id', CountryPackVersion::query()->where('status', CountryPackVersion::ACTIVE)->select('country_pack_id')))
                ->exists(),
            Prerequisite::OFFICIAL_FORMS => LegalFormDefinition::query()->real()->approved()->exists() || LegalTaxonomy::query()->real()->approved()->exists(),
            Prerequisite::PERMISSION_TO_READ => LegalSource::query()->where('fetch_allowed', true)->exists(),
            Prerequisite::AUTHORITY_CONNECTION => LegalFilingEndpoint::query()->where('environment', LegalFilingEndpoint::LIVE)->get()
                ->contains(fn (LegalFilingEndpoint $endpoint): bool => $this->connectors->stateOf($endpoint) === FilingConnectors::CONNECTED),
            Prerequisite::SANCTIONS_LISTS => SanctionsListVersion::query()->exists(),
            Prerequisite::TAXONOMY_VALIDATOR => ! $this->validator instanceof NoTaxonomyValidator,
            Prerequisite::LANGUAGE_MODEL => AiGateway::enabled(),
            Prerequisite::WEB_SEARCH => $this->web->whyNot($this->allowances->toAskOnly()) === null,
            // Own entries are looked for among the companies of whoever reads this, so that it tells nobody
            // that somebody else's have been brought in. A word that nothing was booked is no book.
            Prerequisite::BOOKS => $this->has(Prerequisite::ODOO_ACCOUNT)
                || LegalAccountingImport::query()->counts()->where('kind', '<>', LegalAccountingImport::NOTHING_BOOKED)->exists(),
            Prerequisite::ODOO_ACCOUNT => OdooConnection::query()->where('is_active', true)->whereNotNull('initial_sync_completed_at')->exists(),
            // The platform reads no mailbox: there is nothing to look at, and nothing to switch on.
            Prerequisite::MAIL_SERVICE => false,
            // Nor does it send any, and it asks no professional body whom that body licensed.
            Prerequisite::OUTGOING_MAIL, Prerequisite::PROFESSIONAL_REGISTER => false,
            default => throw new InvalidArgumentException($prerequisite.' is given each time, so an installation cannot have it.'),
        };
    }
}
