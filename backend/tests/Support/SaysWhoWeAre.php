<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Profile\Books\FactsFromTheBooks;
use App\Domain\Strategy\Profile\Books\Looked;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Profile\WorkingProfile;
use App\Models\ProductBrand;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** What a person does with the profile of the company, by the addresses they do it at, and what the books and a public page say beside it. */
trait SaysWhoWeAre
{
    use StrategyWorld;

    /** @param  array<string, mixed>  $body */
    private function go(string $how, string $where, array $body = [], ?User $as = null): TestResponse
    {
        return $this->callAs($as ?? $this->insider, $how, "/api/v1/strategy/companies/{$this->ours->id}/{$where}", $body);
    }

    private function makeAVersion(): void
    {
        $this->go('POST', 'profile/versions', ['seal' => $this->go('GET', 'profile/draft')->json('data.seal')])->assertCreated();
    }

    /** @return array<string, list<Statement>> */
    private function working(): array
    {
        return $this->unattended($this->ours, fn (): array => app(WorkingProfile::class)->of($this->ours));
    }

    private function bring(string $kind, string $csv, ?User $as = null): TestResponse
    {
        return $this->go('POST', 'evidence-imports', ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('t'.md5($csv).'.csv', $csv)], $as);
    }

    private function take(int $import): TestResponse
    {
        return $this->go('POST', "evidence-imports/{$import}/take")->assertOk();
    }

    /**
     * @param  list<string>  $needs
     * @return array{0: StrategyProfileFact|null, 1: string}
     */
    private function theBooksSay(string $section, string $key, mixed $value, string $on = '2027-06-14', array $needs = []): array
    {
        return $this->unattended($this->ours, fn (): array => app(FactBook::class)->propose($this->ours, new FactDraft($section, $key, $value, Origin::BOOKS, 'books:'.$key, $on, needs: $needs)));
    }

    private function decide(StrategyProfileFact $fact, bool $itIsSo): void
    {
        self::assertSame([], $this->unattended($this->ours, fn (): array => app(FactBook::class)->decide($this->ours, $fact, $itIsSo, $this->insider)));
    }

    /** One of each is sold, the first for 1000 and each one after it for 1 less. @param  list<string>  $names */
    private function sell(array $names): void
    {
        $books = $this->mirror('ours');
        $of = ProductBrand::query()->firstOrCreate(['name' => 'Dune Rose'], ['slug' => 'dune-rose']);
        $customer = $books->partner('Invented customer', ['country_code' => 'KW', 'is_supplier' => false]);
        $lines = [];
        foreach ($names as $at => $name) {
            $product = $books->product($name);
            DB::table('products')->where('odoo_connection_id', $books->company->odoo_connection_id)->where('odoo_id', $product)->update(['default_code' => 'C-'.$at, 'product_brand_id' => $of->id, 'uom_name' => 'Units']);
            $lines[] = ['product' => $product, 'subtotal' => (string) (1000 - $at).'.000', 'ordered' => '1'];
        }
        $books->order('S/1', '2027-05-10', $lines, ['partner' => $customer]);
        DB::statement('UPDATE sales_order_items i SET product_id = p.id, product_brand_id = p.product_brand_id FROM products p WHERE p.odoo_connection_id = i.odoo_connection_id AND p.odoo_id = i.product_odoo_id');
    }

    private function askTheBooks(): Looked
    {
        return $this->unattended($this->ours, fn () => app(FactsFromTheBooks::class)->look($this->ours));
    }
}
