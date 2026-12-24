<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Domain\Legal\Work\TaskSubjects;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

/** What a module that has nothing to do with the law would register: work on a product, for whoever sees the stock. */
final class WorkOnAProduct implements TaskSubject
{
    public const REVIEW = 'shelf.review';

    public const STEP = 'shelf.step';

    public static function register(): void
    {
        app(TaskSubjects::class)->register(
            Product::class, self::class,
            new TaskKind(self::REVIEW, 'Look at the shelf', 'مراجعة الرف', permission: Permissions::INVENTORY_VIEW, givenWith: Permissions::SALES_VIEW),
            new TaskKind(
                self::STEP, 'A step of a plan', 'خطوة من خطة', permission: Permissions::INVENTORY_VIEW, givenWith: Permissions::SALES_VIEW,
                severalAtOnce: true, namesSomebody: true, closesOnEvidence: true,
            ),
        );
    }

    public function scope(Model $record): array
    {
        return ['company_id' => $record->getAttribute('company_id')];
    }

    public function title(Model $record): array
    {
        return ['en' => 'Shelf of '.$record->getAttribute('name'), 'ar' => 'رف '.$record->getAttribute('name')];
    }
}
