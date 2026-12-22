<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

interface SaysWhatIsAsked
{
    /** @param array<string, mixed> $asked what was signed, less the papers this reader is not told of */
    public function say(Approval $request, array $asked, Said $said): void;
}
