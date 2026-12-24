<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy;

use App\Domain\Strategy\Scoring\ScoreModels;
use App\Models\StrategyScoreModel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;

/** Other weights for a score, and why. Whether they are the parts it has is asked by `ChangeOfWeights`. */
final class ProposeWeightsRequest extends FormRequest
{
    private const DECIMAL = 'regex:/^\d{1,4}(\.\d{1,4})?$/';

    /** A score there is none of is not there, before anything that was sent about it is looked at. */
    public function authorize(ScoreModels $models): bool
    {
        if (! isset($models->all()[(string) $this->route('model')])) {
            throw (new ModelNotFoundException)->setModel(StrategyScoreModel::class);
        }

        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'weights' => ['required', 'array', 'min:1', 'max:40'],
            'weights.*' => ['required', 'string', self::DECIMAL],
            'least_coverage' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
