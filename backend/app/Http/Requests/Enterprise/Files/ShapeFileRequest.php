<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Files;

use Illuminate\Foundation\Http\FormRequest;

/** What the columns of a table mean. Whether that can be is judged by the shape itself, which knows every field. */
final class ShapeFileRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'], 'kind' => ['required', 'string', 'max:40'], 'instead' => ['nullable', 'integer', 'min:1'], 'given' => ['nullable', 'array', 'max:40'], 'given.*' => ['nullable', 'string', 'max:200'],
            'shape' => ['required', 'array:version,dataset,headings,columns,children,key,days,amounts,currency,zone,headings_at,sheet,letters'], 'shape.headings' => ['required', 'array', 'max:200'], 'shape.headings.*' => ['string', 'max:500'],
            'shape.columns' => ['present', 'array', 'max:200'], 'shape.columns.*' => ['array:from,words,else,minus,last,in,out,is,asked,sum'], 'shape.children' => ['nullable', 'array', 'max:40'], 'shape.key' => ['nullable', 'array:from,asked'],
        ];
    }

    /** @return array<string, mixed> */
    public function told(): array
    {
        return $this->validated('given') === null ? [] : ['given' => $this->validated('given')];
    }
}
