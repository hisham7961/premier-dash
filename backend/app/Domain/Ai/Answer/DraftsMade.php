<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Models\AiMessage;
use App\Models\LegalContractText;
use App\Models\StrategyDecision;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPlan;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The drafts that came of what an answer offered. An offer is taken once: whoever asks for the same one again,
 * after a reload, on another device or before the first is ready, is led to the draft that is there.
 */
final readonly class DraftsMade
{
    /** By the last part of the address it is made at: what it is, and the page it opens on. */
    private const KINDS = [
        'plans' => [StrategyPlan::class, '/strategy/plans'],
        'opportunities' => [StrategyOpportunity::class, '/strategy/pipeline'],
        'decisions' => [StrategyDecision::class, '/strategy/decisions'],
        'contract-texts' => [LegalContractText::class, '/legal/documents/contracts'],
    ];

    /**
     * The answer that offered this to this reader, or null: nobody takes up what somebody else was offered.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function answerThatOffered(User $reader, int $id, string $path, array $parameters): ?AiMessage
    {
        $answer = AiMessage::query()->where('role', AiMessage::ASSISTANT)->whereHas('conversation', static fn ($of) => $of->where('user_id', $reader->id))->find($id);
        $key = self::keyOf($path, $parameters);

        foreach ($answer?->blocks ?? [] as $block) {
            if (($block['type'] ?? null) === Block::OFFER && self::keyOf($block['path'], $block['parameters']) === $key) {
                return $answer;
            }
        }

        return null;
    }

    /**
     * One and the same offer is the same address with the same content, in whatever order that is written.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function keyOf(string $path, array $parameters): string
    {
        return hash('sha256', $path.' '.json_encode(Arr::sortRecursive($parameters), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array{id: int, legal_entity_id: int}|null the draft that came of it, where it is still there */
    public function of(AiMessage $answer, string $path, array $parameters): ?array
    {
        $made = ($answer->drafts_made ?? [])[self::keyOf($path, $parameters)] ?? null;
        [$kind] = self::KINDS[self::kindOf($path)] ?? [null];

        return $made !== null && $kind !== null && DB::table((new $kind)->getTable())->where('id', $made['id'])->where('legal_entity_id', $made['legal_entity_id'])->exists() ? $made : null;
    }

    public function remember(AiMessage $answer, string $path, array $parameters, int $id, int $company): void
    {
        $answer->forceFill(['drafts_made' => [...$answer->drafts_made ?? [], self::keyOf($path, $parameters) => ['id' => $id, 'legal_entity_id' => $company]]])->save();
    }

    /**
     * What an answer holds, each offer with where the draft stands that came of it.
     *
     * @return list<array<string, mixed>>
     */
    public function shownIn(AiMessage $answer): array
    {
        return array_map(function (array $block) use ($answer): array {
            if (($block['type'] ?? null) !== Block::OFFER) {
                return $block;
            }

            $made = $this->of($answer, $block['path'], $block['parameters']);

            return [...$block, 'made' => $made === null ? null : self::KINDS[self::kindOf($block['path'])][1]."/{$made['id']}?entity={$made['legal_entity_id']}"];
        }, $answer->blocks ?? []);
    }

    private static function kindOf(string $path): string
    {
        return (string) substr((string) strrchr($path, '/'), 1);
    }
}
