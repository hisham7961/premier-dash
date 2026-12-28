<script setup>
/*
 * How a recording stands, under the box its words will land in.
 *
 * While the microphone is live it says so in words, with a clock and a meter that moves: a recording
 * indicator that does not move is indistinguishable from a recording that is not happening. Stopping lives
 * here and nowhere else. After it, the words in the box were not typed by the reader, so they are asked to
 * read them before they send them.
 */
import UiButton from './UiButton.vue';
import { useI18n } from '../i18n/index.js';

const props = defineProps({ dictation: { type: Object, required: true } });
const { listening, transcribing, transcribed, heardOther, level, clock, stop, cancel } = props.dictation;
const { t } = useI18n();
</script>

<template>
  <div v-if="listening" class="listening" role="status" aria-live="polite">
    <span class="listening__dot" aria-hidden="true"></span>
    <span class="listening__label">{{ t('assistant.recording') }}</span>
    <span class="listening__clock" dir="ltr">{{ clock }}</span>
    <span class="listening__meter" aria-hidden="true">
      <span class="listening__fill" :style="{ transform: `scaleX(${Math.max(0.04, level)})` }"></span>
    </span>
    <UiButton variant="ghost" size="sm" type="button" @click="cancel">{{ t('assistant.recordingCancel') }}</UiButton>
    <UiButton size="sm" type="button" @click="stop">{{ t('assistant.recordingStop') }}</UiButton>
  </div>
  <p v-else-if="transcribing" class="listening" role="status" aria-live="polite">{{ t('assistant.transcribing') }}</p>
  <p v-else-if="transcribed" class="listening" :class="{ 'listening--heard': heardOther !== '' }">
    <template v-if="heardOther !== ''">{{ t('assistant.transcribedOther', { language: heardOther }) }}</template>
    {{ t('assistant.transcribed') }}
  </p>
</template>

<style scoped>
/*
 * The recording indicator.
 *
 * Tinted with `--danger` rather than the brand colour, because every recorder the reader has
 * ever used is red while it is listening, and this is the one place in the interface where
 * borrowing a convention is better than being consistent with the rest of it.
 */
.listening {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin: 0;
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--danger);
    border-radius: var(--corner-inner);
    background: var(--danger-tint);
    color: var(--danger-text);
    font-size: var(--type-1);
}

.listening--heard {
    border-color: var(--warning);
    background: var(--warning-tint);
    color: var(--warning-text);
}

.listening__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: var(--corner-pill);
    background: var(--danger);
    animation: listening-pulse 1.1s ease-in-out infinite;
}

.listening__label {
    font-weight: 500;
}

.listening__clock {
    font-variant-numeric: tabular-nums;
}

/*
 * The meter. Scaled rather than resized so it is a compositor transform, not a layout pass:
 * this runs on every animation frame while the microphone is live.
 */
.listening__meter {
    flex: 1;
    min-width: 2.5rem;
    height: 0.25rem;
    border-radius: var(--corner-mark);
    background: color-mix(in srgb, var(--danger) 22%, transparent);
    overflow: hidden;
}

/*
 * `transform-origin` has no logical keyword — `inline-start` is not a value, and a browser
 * that is handed one falls back to the centre, which grows the meter outward from its middle
 * in both directions. So the origin is written for each direction instead, and the Arabic
 * meter fills from the right as the reader expects.
 */
.listening__fill {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: var(--corner-mark);
    background: var(--danger);
    transform-origin: left center;
    transition: transform var(--time-quick) linear;
}

[dir='rtl'] .listening__fill {
    transform-origin: right center;
}

@keyframes listening-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.25; }
}

/*
 * A pulsing dot and a sliding meter are exactly what `prefers-reduced-motion` is for. The
 * indicator still has to say it is recording, so the dot stays and stops moving.
 */
@media (prefers-reduced-motion: reduce) {
    .listening__dot { animation: none; }
    .listening__fill { transition: none; }
}
</style>
