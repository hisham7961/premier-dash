<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListApprovalsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in([Approval::PENDING, ...Approval::DECIDED])],
            'operation' => ['nullable', Rule::in(ApprovalOperation::keys())],
            'of' => ['nullable', Rule::in(['workforce', 'strategy', 'law', 'business', 'enterprise'])],
            'for' => ['nullable', Rule::in(['me'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
