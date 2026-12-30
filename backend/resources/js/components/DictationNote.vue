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
    <UiButton variant="ghost" type="button" @click="cancel">{{ t('assistant.recordingCancel') }}</UiButton>
    <UiButton variant="primary" type="button" @click="stop">{{ t('assistant.recordingStop') }}</UiButton>
  </div>
  <p v-else-if="transcribing" class="listening" role="status" aria-live="polite">{{ t('assistant.transcribing') }}</p>
  <p v-else-if="transcribed" class="listening" :class="{ 'listening--heard': heardOther !== '' }">
    <template v-if="heardOther !== ''">{{ t('assistant.transcribedOther', { language: heardOther }) }}</template>
    {{ t('assistant.transcribed') }}
  </p>
</template>

<style scoped>
/* Every recorder a reader has used is red while it listens: the dot and the meter are, and the words are words. */
.listening {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-3);
    margin: 0;
    padding: var(--space-2) var(--space-4);
    border-radius: var(--corner-inner);
    background: var(--up);
    color: var(--text);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.listening--heard { color: var(--watch); }
.listening__dot { width: 10px; height: 10px; border-radius: var(--corner-pill); background: var(--critical); animation: listening-pulse 1.1s ease-in-out infinite; }
.listening__label { font-weight: var(--weight-word); }
.listening__clock { font-variant-numeric: tabular-nums; }

/* Scaled rather than resized: it runs on every frame while the microphone is live. */
.listening__meter { flex: 1; min-width: 40px; height: 4px; border-radius: var(--corner-pill); background: var(--line); overflow: hidden; }
/* `transform-origin` has no logical keyword, so the side it fills from is written for each direction. */
.listening__fill { display: block; width: 100%; height: 100%; border-radius: var(--corner-pill); background: var(--critical); transform-origin: left center; transition: transform var(--time-quick) linear; }
[dir='rtl'] .listening__fill { transform-origin: right center; }

@keyframes listening-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.25; }
}

/* The dot stays and stops moving: it still has to say that it records. */
@media (prefers-reduced-motion: reduce) {
    .listening__dot { animation: none; }
    .listening__fill { transition: none; }
}
</style>
