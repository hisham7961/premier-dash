<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\ModelRegistry;

/**
 * A fields_get answer shaped like Odoo's, for test providers that stand in for a database
 * exposing every field the registry knows. Tests about a field being ABSENT build their own.
 */
final class FakeFieldsGet
{
    /**
     * @param  list<string>  $without  fields this database does not have
     * @return array<string, array<string, mixed>>
     */
    public static function for(string $model, array $without = []): array
    {
        $fields = [];

        foreach (ModelRegistry::allFields($model) as $name) {
            if (in_array($name, $without, true)) {
                continue;
            }

            $fields[$name] = ['string' => $name, 'type' => 'char', 'required' => false, 'store' => true];
        }

        return $fields;
    }
}
