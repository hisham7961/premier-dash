<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\AssetBook;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Models\AiAttachment;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyBrandRole;
use App\Models\StrategyEvidenceImport;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\StrategyRegisterChange;
use App\Models\User;

final class Know implements OneOfEach
{
    public function models(): array
    {
        return [
            'statement about a company' => StrategyProfileFact::class,
            'brand of a company' => StrategyBrand::class,
            'what a company is to a brand' => StrategyBrandRole::class,
            'offer of a company' => StrategyOffer::class,
            'address of a company' => StrategyAsset::class,
            'change in a register of a company' => StrategyRegisterChange::class,
            'table a company brought' => StrategyEvidenceImport::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            app(FactBook::class)->propose($company, new FactDraft('markets', 'market:KW', ['country' => 'KW', 'state' => 'present'], Origin::BOOKS, 'invented', '2027-06-01'));
            [$brand] = app(BrandBook::class)->enter($company, ['name' => 'Invented brand'], Origin::PERSON, $by);
            StrategyBrandRole::query()->create(['legal_entity_id' => $company->id, 'strategy_brand_id' => $brand->id, 'role' => 'reseller', 'stated_by' => $by->id]);
            app(OfferBook::class)->enter($company, ['kind' => 'product', 'name' => 'Invented product'], Origin::PERSON, $by);
            app(AssetBook::class)->enter($company, ['kind' => 'website', 'address' => 'https://invented.example.test/'], Origin::PERSON, $by);
            // The file itself is gone and its row stays, as when its time to be kept is over.
            $file = AiAttachment::query()->forceCreate([
                'legal_entity_id' => $company->id, 'user_id' => $by->id, 'original_name' => 'invented.csv', 'path' => null, 'mime' => 'text/csv',
                'extension' => 'csv', 'kind' => 'text', 'bytes' => 1, 'sha256' => hash('sha256', 'invented'.$company->id), 'company_ids' => [], 'state' => AiAttachment::EXTRACTED,
            ]);
            StrategyEvidenceImport::query()->create([
                'legal_entity_id' => $company->id, 'kind' => 'offers', 'ai_attachment_id' => $file->id, 'file_name' => 'invented.csv', 'file_sha256' => $file->sha256, 'brought_by' => $by->id,
            ]);
        });
    }
}
