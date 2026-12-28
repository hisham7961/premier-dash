<script setup>
/*
 * The sources something rests on: how each stands, for which days, when it was last heard, how much of the whole there
 * is and what is missing. A share stands only where somebody knows what the whole is.
 */
import { computed } from 'vue';
import StatusChip from '../StatusChip.vue';
import { isolate, isolateFigures } from '../figureText.js';
import { formatDateTime } from '../../lib/format.js';
import { formatPercent } from '../../lib/money.js';
import { CARRIES, chipOf } from '../../lib/enterprise/tones.js';
import { daysOf, sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    sources: { type: Array, required: true },
    /** `[{ id, name }]`, where there are several and each source says whose it is. */
    companies: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();

const lines = computed(() => props.sources.map((one, at) => ({
    ...one,
    id: `${one.company} ${one.dataset} ${one.source ?? ''} ${at}`,
    title: sentenceOf(one.name, locale.value),
    whose: props.companies.length > 1 ? props.companies.find(({ id }) => id === one.company) : null,
    says: [
        one.from || one.to ? t('enterprise.ground.covers', { days: daysOf({ start: one.from ?? one.to, end: one.to ?? one.from }, locale.value) }) : null,
        one.seen_at ? t('enterprise.ground.seenAt', { at: formatDateTime(one.seen_at, locale.value) }) : null,
        one.share === null ? null : t('enterprise.ground.shareOfAll', { share: isolate(formatPercent(one.share, { locale: locale.value, decimals: 1 })) }),
    ].filter(Boolean),
    why: sentenceOf(one.why, locale.value),
})));
</script>

<template>
  <ul class="sources">
    <li v-for="one in lines" :key="one.id" class="source">
      <p class="source__name"><span>{{ isolateFigures(one.title) }}</span><span v-if="one.whose" class="source__whose"><bdi>{{ (locale === 'ar' && one.whose.name_ar) || one.whose.name }}</bdi></span></p>
      <StatusChip :tone="chipOf(CARRIES[one.state])" :label="t(`enterprise.ground.covered.${one.state}`)" />
      <p v-if="one.says.length > 0" class="source__says"><span v-for="line in one.says" :key="line" class="figures">{{ isolateFigures(line) }}</span></p>
      <p v-if="one.why" class="source__why">{{ isolateFigures(one.why) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.sources { margin: 0; padding: 0; list-style: none; }
.source { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.source + .source { border-block-start: 1px solid var(--border); }
.source__name { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin: 0; font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.source__whose { font-weight: 400; color: var(--text-muted); }
.source__says, .source__why { grid-column: 1 / -1; margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.source__says { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.source__why { color: var(--text); }
</style>
