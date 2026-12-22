<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\OutsideAdvisers;
use App\Domain\Legal\Advisers\EngagementTerms;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * An engagement as somebody typed it: who, and on what terms.
 *
 * Read by the page that engages an adviser, and before it by the guardrail in front of that page, so
 * that what a policy lets through is the engagement that is then written.
 */
final class AskedEngagement
{
    public const RULES = [
        'adviser_id' => ['required_without:signs_in_as', 'integer'],
        'signs_in_as' => ['required_without:adviser_id', 'string', 'max:190'],
        'discipline' => ['required', 'string', 'max:16'],
        'purpose' => ['required', 'string', 'max:500'],
        'from' => ['required', 'date_format:Y-m-d'],
        'until' => ['required', 'date_format:Y-m-d'],
        'areas' => ['required', 'array', 'max:20'],
        'areas.*' => ['string', 'max:32'],
        'opens' => ['sometimes', 'array', 'max:10'],
        'opens.*' => ['string', 'max:32'],
        'copies' => ['sometimes', 'boolean'],
    ];

    /** @param  array<string, mixed>  $asked  what those rules let through */
    public static function adviser(array $asked, User $by): ?User
    {
        return OutsideAdvisers::find($by, isset($asked['adviser_id']) ? (int) $asked['adviser_id'] : null, $asked['signs_in_as'] ?? null);
    }

    /** @return array{0: User, 1: EngagementTerms}|null nothing where the page itself would refuse it as typed */
    public static function in(Request $request, User $by): ?array
    {
        $typed = Validator::make($request->all(), self::RULES);

        if ($typed->fails()) {
            return null;
        }

        $asked = ['copies' => $request->boolean('copies')] + $typed->validated();
        $adviser = self::adviser($asked, $by);

        return $adviser === null ? null : [$adviser, EngagementTerms::from($adviser, $asked)];
    }
}
