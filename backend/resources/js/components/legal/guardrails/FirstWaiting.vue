<script setup>
/*
 * The operation that has waited longest and that this reader may answer: whose it is, since when, what holds it, and the answer.
 * It stands beside the gate on the signal, because it is somebody else's work standing still.
 */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    hold: { type: Object, required: true },
    /** It is about the legal entity the page is on; otherwise its own is named. */
    here: { type: Boolean, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['answer']);

const { t, locale } = useI18n();
const { next, operation, pick, word } = useGuardrailWords();
const nameOf = (thing) => inLocale(thing, 'name', locale.value);
</script>

<template>
  <Tile rank="signal" :title="t(here ? 'legal.guardrail.waitingHere' : 'legal.guardrail.waitingElsewhere')" :grips="grips">
    <div class="first">
      <router-link :to="{ name: 'legal.guardrail-decision', params: { decision: hold.id } }" class="first__name">{{ pick(hold.what) || operation(hold.operation) }}</router-link>
      <p v-if="hold.what">{{ operation(hold.operation) }}</p>
      <p v-if="!here"><bdi>{{ nameOf(hold.entity) }}</bdi></p>
      <p><bdi>{{ hold.actor?.name ?? word('made_by', hold.made_by) }}</bdi></p>
      <p>{{ isolateFigures(t('legal.guardrail.since', { at: formatDateTime(hold.decided_at, locale) })) }}</p>
      <p v-if="next(hold)">{{ isolateFigures(next(hold)) }}</p>
      <p class="first__reason">{{ isolateFigures(pick({ en: hold.reason_en, ar: hold.reason_ar })) }}</p>
    </div>
    <div class="first__act"><UiButton variant="primary" @click="emit('answer')">{{ t('legal.guardrail.answer') }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.first { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.first p { margin: 0; overflow-wrap: anywhere; }
.first .first__reason { margin-block-start: var(--space-3); }
.first__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.first__name:hover { text-decoration: underline; text-underline-offset: 4px; }
.first__act { margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
