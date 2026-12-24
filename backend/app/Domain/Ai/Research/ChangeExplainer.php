<?php

declare(strict_types=1);

namespace App\Domain\Ai\Research;

use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiAnswer;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Models\AiSpend;
use App\Models\LegalChangeSuggestion;
use App\Models\LegalMonitoringRun;
use App\Models\LegalSourceChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Asks a model to say in plain words what changed between two copies of an official text.
 *
 * Nobody is watching when this runs, so three things are asked first: that somebody who may still
 * switch it on did, that a spending limit covers them, and that the money is held before a word is
 * sent. Only the passages that differ go out, and nothing about the business goes with them.
 */
final class ChangeExplainer implements ExplainsChanges
{
    /** Words sent for one change. A longer difference is one to read and not to be told about. */
    private const LETTERS_SENT = 12_000;

    private const LETTERS_KEPT = 700;

    private const TOKENS_BACK = 600;

    /** A model that answered with something unusable twice will not be paid a third time. */
    private const TRIES = 2;

    public function __construct(
        private readonly AiChat $chat,
        private readonly Router $router,
        private readonly BudgetKeeper $budgets,
    ) {}

    /** Money spent at night without a limit is money nobody would notice until the bill. */
    public function canBePaidForBy(User $payer): bool
    {
        return AiGateway::enabled() && $this->budgets->budgetsFor($payer) !== [];
    }

    public function suggest(LegalSourceChange $change): string
    {
        $payer = User::query()->find(PaidResearch::switchedOnBy());

        if (! $payer instanceof User || ! PaidResearch::mayAnswerFor($payer) || ! $this->canBePaidForBy($payer)) {
            return LegalMonitoringRun::RESEARCH_UNAVAILABLE;
        }

        // Several entities can be under one text, and their passes run side by side.
        $lock = Cache::lock('legal-change-suggestion:'.$change->id, 180);

        if (! $lock->get()) {
            return LegalMonitoringRun::RESEARCH_NOT_NEEDED;
        }

        try {
            return $this->ask($change, $payer);
        } finally {
            $lock->release();
        }
    }

    private function ask(LegalSourceChange $change, User $payer): string
    {
        $purpose = 'legal_change:'.$change->id;
        $paidFor = AiSpend::query()->where('purpose', $purpose)->where('state', AiSpend::SETTLED)->count();

        if ($paidFor >= self::TRIES || LegalChangeSuggestion::query()->where('legal_source_change_id', $change->id)->exists()) {
            return LegalMonitoringRun::RESEARCH_NOT_NEEDED;
        }

        $words = self::difference($change);

        if ($words === '') {
            return LegalMonitoringRun::RESEARCH_NOT_NEEDED;
        }

        $messages = [
            ['role' => 'system', 'content' => implode(' ', [
                'You are given the passages that differ between two copies of one official legal text.',
                'Say in at most two plain sentences what the newer copy says that the older one did not.',
                'Describe only the wording. Do not say who must do anything, do not advise, do not state',
                'when it takes effect unless the passages say so, and do not add anything that is not in them.',
                'Answer with one JSON object and nothing else: {"en": "...", "ar": "..."}.',
            ])],
            ['role' => 'user', 'content' => Quoted::envelope('passages that differ', 'Old and new wording, passage by passage.', $words)],
        ];

        try {
            // A copy somebody brought is official because they said so, so it travels as internal
            // material and not as public.
            $choice = $this->router->choose('chat', Classification::INTERNAL);
            $held = $this->budgets->reserve($choice->model, $payer, intdiv(mb_strlen($words), 3) + 300, self::TOKENS_BACK, $purpose, ceiling: $choice->profile->per_request_ceiling);
        } catch (AiGatewayException $e) {
            return $e->failure === AiFailure::BUDGET_EXCEEDED
                ? LegalMonitoringRun::RESEARCH_AT_THE_CEILING
                : LegalMonitoringRun::RESEARCH_UNAVAILABLE;
        }

        if ($choice->isMock()) {
            // A stand-in has nothing to say about a law, and a made-up sentence here would be read as one.
            $this->budgets->release($held);

            return LegalMonitoringRun::RESEARCH_UNAVAILABLE;
        }

        try {
            $answer = $this->chat->complete($choice->model->gateway_name, $messages, ['max_tokens' => self::TOKENS_BACK, 'temperature' => 0]);
        } catch (AiGatewayException $e) {
            $this->budgets->closeAfter($held, $e);

            return LegalMonitoringRun::RESEARCH_UNAVAILABLE;
        }

        $spend = $this->budgets->settle($held, $answer->cost, $answer->promptTokens, $answer->completionTokens, $answer->callId);
        $said = self::read($answer);

        if ($said === null) {
            return LegalMonitoringRun::RESEARCH_UNAVAILABLE;
        }

        LegalChangeSuggestion::query()->create([
            'legal_source_change_id' => $change->id,
            'words' => $said['en'],
            'words_ar' => $said['ar'],
            'model' => $answer->model ?? $choice->model->gateway_name,
            'ai_spend_id' => $spend->id,
            'written_at' => CarbonImmutable::now(),
        ]);

        return LegalMonitoringRun::RESEARCH_DONE;
    }

    private static function difference(LegalSourceChange $change): string
    {
        $said = [];

        foreach ($change->comparison['passages'] ?? [] as $passage) {
            $said[] = trim(implode("\n", array_filter([
                (string) ($passage['label'] ?? ''),
                ($passage['before'] ?? '') === '' ? null : 'OLD: '.$passage['before'],
                ($passage['after'] ?? '') === '' ? null : 'NEW: '.$passage['after'],
            ])));
        }

        return mb_substr(Quoted::defuse(implode("\n\n", array_filter($said)))[0], 0, self::LETTERS_SENT);
    }

    /** @return array{en: string, ar: string}|null null where it did not answer in both languages */
    private static function read(AiAnswer $answer): ?array
    {
        if ($answer->truncated() || $answer->filtered()
            || preg_match('/\{.*\}/su', $answer->content, $found) !== 1) {
            return null;
        }

        $said = json_decode($found[0], true);
        $en = is_array($said) && is_string($said['en'] ?? null) ? trim(strip_tags($said['en'])) : '';
        $ar = is_array($said) && is_string($said['ar'] ?? null) ? trim(strip_tags($said['ar'])) : '';

        if ($en === '' || preg_match('/\p{Arabic}/u', $ar) !== 1) {
            return null;
        }

        return ['en' => mb_substr($en, 0, self::LETTERS_KEPT), 'ar' => mb_substr($ar, 0, self::LETTERS_KEPT)];
    }
}
