<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal\Concerns;

use App\Models\User;
use Illuminate\Http\Request;

/** Somebody is asked to do something about a report of harm, a recall or a product's file. */
trait GivesWork
{
    /**
     * Whether they may be asked is for the domain to say.
     *
     * @return array{0: array<string, mixed>, 1: User} what has to be done and by when, and who is asked
     */
    private static function workFrom(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'responsible_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $to */
        $to = User::query()->findOrFail((int) $data['responsible_user_id']);

        return [$data, $to];
    }
}
