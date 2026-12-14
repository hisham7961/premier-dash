<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * A deterministic stand-in for a model, for development, demos and the test suite.
 *
 * The brief allows this and fences it in the same sentence: *"Demo mode may use explicitly
 * labeled deterministic mock AI responses. Never silently substitute mock answers in
 * production."* Both halves are built in here.
 *
 * **It is labelled.** Every answer begins with a marker, in both languages, that says it was
 * not produced by a model. A screen cannot show one of these as a real answer by forgetting to
 * check a flag, because the label is in the text.
 *
 * **It cannot be substituted silently.** It is reached only by routing to a provider whose kind
 * is `mock` — a provider somebody added, approved and enabled. There is no fallback path from
 * a failed real model to this one, which is the substitution the brief is warning about.
 *
 * And it invents no figures. Asked something it has no fixture for, it says so. A mock that
 * makes up plausible revenue is worse than no mock at all: the number looks right, reads right,
 * and is nothing.
 */
final class MockChat implements ChatClient
{
    public const LABEL_EN = '[Mock answer — no model was called.]';

    public const LABEL_AR = '[جواب تجريبي — لم يُستدعَ أي نموذج.]';

    /** @var array<string, string> Keyed by a phrase in the question. */
    private array $fixtures;

    /** @param array<string, string> $fixtures */
    public function __construct(array $fixtures = [])
    {
        $this->fixtures = $fixtures;
    }

    public function complete(string $model, array $messages, array $options = []): AiAnswer
    {
        $question = $this->lastUserMessage($messages);
        $arabic = $this->looksArabic($question);
        $label = $arabic ? self::LABEL_AR : self::LABEL_EN;

        foreach ($this->fixtures as $phrase => $answer) {
            if ($phrase !== '' && str_contains(mb_strtolower($question), mb_strtolower($phrase))) {
                return $this->answer($label.' '.$answer, $model);
            }
        }

        return $this->answer(
            $label.' '.($arabic
                ? 'لا جواب مُهيّأ لهذا السؤال في وضع التجربة.'
                : 'There is no prepared answer for that question in demo mode.'),
            $model,
        );
    }

    private function answer(string $content, string $model): AiAnswer
    {
        return new AiAnswer(
            content: $content,
            finishReason: 'stop',
            // Deliberately counted, so a conversation's token figures are not null in
            // development and every reader of them is exercised. The cost is a measured zero:
            // nothing was called, so nothing was spent — which is a different fact from a cost
            // nobody reported, and is recorded as the measurement it is.
            promptTokens: 0,
            completionTokens: mb_strlen($content),
            totalTokens: mb_strlen($content),
            cost: '0',
            model: $model,
            callId: 'mock-'.substr(hash('sha256', $content), 0, 12),
        );
    }

    /** @param list<array<string, mixed>> $messages */
    private function lastUserMessage(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') === 'user') {
                return is_string($message['content'] ?? null) ? $message['content'] : '';
            }
        }

        return '';
    }

    private function looksArabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }
}
