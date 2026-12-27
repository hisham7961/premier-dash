<script setup>
/* A state of the center as a mark and a word, `why` it is so, and nothing by colour alone. One this client does not know is said to be not known. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    state: { type: String, default: null },
    /** Whose state: `figure`, `order`, `deployment`, `office`, `approval`, `knowledge` or `verdict`. */
    of: { type: String, default: 'figure' },
    /** A sentence of the server, `{ text, text_ar }`, or a text. */
    why: { type: [Object, String], default: null },
    /** A state whose word came with the answer: `{ tone, icon, en, ar }`, in the place of `state` and `of`. */
    told: { type: Object, default: null },
});

const { t, locale } = useI18n();
const mark = computed(() => props.told ?? toldAs(props.of, props.state));
const word = computed(() => saidIn(props.told, locale.value) ?? t(props.told ? 'workforce.parts.states.figure.unknown' : `workforce.parts.states.${props.of}.${mark.value.key}`));
const reason = computed(() => (props.why === null || typeof props.why === 'string' ? props.why : saidIn({ en: props.why.text, ar: props.why.text_ar }, locale.value)));
</script>

<template>
  <span class="state">
    <span class="state__mark" :class="`state__mark--${mark.tone}`"><UiIcon :name="mark.icon" :size="14" />{{ word }}</span>{{ ' ' }}
    <span v-if="reason" class="state__why">{{ isolateFigures(reason) }}</span>
  </span>
</template>

<style scoped>
.state { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.state__mark {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    padding: var(--space-1) var(--space-2);
    border-radius: var(--corner-inner);
    font-size: var(--type-0);
    line-height: var(--leading-head);
    font-weight: 500;
}
.state__mark--positive { background: var(--positive-tint); color: var(--positive-text); }
.state__mark--warning { background: var(--warning-tint); color: var(--warning-text); }
.state__mark--danger { background: var(--danger-tint); color: var(--danger-text); }
.state__mark--info { background: var(--info-tint); color: var(--info-text); }
.state__mark--neutral { background: var(--neutral-tint); color: var(--neutral-text); }
.state__why { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
