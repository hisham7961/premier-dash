<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A number larger than any the database can hold names nothing, at every address of the product. */
final class NumbersNoRecordHasTest extends TestCase
{
    use RefreshDatabase;

    private const TOO_LARGE = '99999999999999999999';

    #[Test]
    public function an_address_with_a_number_no_record_can_have_is_answered_as_one_that_is_not_there(): void
    {
        $owner = User::factory()->create(['is_owner' => true])->fresh();
        $wrong = [];
        $asked = 0;

        foreach (Route::getRoutes() as $route) {
            // One that takes only words of a list is not reached by any number.
            $takes = array_filter($route->wheres, static fn (string $pattern): bool => preg_match('~^(?:'.$pattern.')$~', self::TOO_LARGE) !== 1) === [];

            if (! str_starts_with($route->uri(), 'api/v1/') || $route->parameterNames() === [] || ! $takes) {
                continue;
            }

            $verb = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']))[0];
            $address = '/'.preg_replace('/\{[^}]+\}/', self::TOO_LARGE, $route->uri());
            $status = $this->actingAs($owner)->json($verb, $address)->getStatusCode();
            $asked++;

            if ($status !== 404) {
                $wrong[] = "{$verb} {$route->uri()} answers {$status}";
            }
        }

        $this->assertGreaterThan(400, $asked);
        $this->assertSame([], $wrong);
    }

    #[Test]
    public function a_number_the_database_can_hold_is_looked_up_as_before(): void
    {
        $owner = User::factory()->create(['is_owner' => true])->fresh();
        $entity = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Rosalie Trading', 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'active']);

        foreach ([PHP_INT_MAX => 404, $entity->id => 200] as $number => $status) {
            $this->actingAs($owner)->getJson('/api/v1/legal/entities/'.$number)->assertStatus($status);
        }

        $this->actingAs($owner)->getJson('/api/v1/legal/entities/000'.$entity->id)->assertOk();
    }
}
