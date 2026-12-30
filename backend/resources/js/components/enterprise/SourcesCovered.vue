<script setup>
/*
 * The sources something rests on: how each stands, for which days, when it was last heard, how much of the whole there
 * is and what is missing. A share stands only where somebody knows what the whole is. Those that stand alike stand together.
 */
import { computed } from 'vue';
import StatusChip from '../StatusChip.vue';
import { isolate, isolateFigures } from '../figureText.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';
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

const nameOfCompany = (one) => (locale.value === 'ar' && one?.name_ar) || one?.name || null;
/** Of one company every source is that company's, and the page says whose it is: its name does not stand behind each of them. */
const ownName = (one) => {
    const name = sentenceOf(one.name, locale.value) ?? '';
    const whose = props.companies.length === 1 ? nameOfCompany(props.companies[0]) : null;
    const end = whose && [`, ${whose}`, `، ${whose}`].find((tail) => name.endsWith(tail));

    return end ? name.slice(0, -end.length) : name;
};
/** Those that stand alike and for the same reason are one matter: how they stand and why is said once, and then who they are. */
const groups = computed(() => {
    const all = new Map();
    props.sources.forEach((one, at) => {
        const why = sentenceOf(one.why, locale.value);
        const key = `${one.state} ${why ?? ''}`;
        const line = {
            id: `${one.company} ${one.dataset} ${one.source ?? ''} ${at}`, name: ownName(one), whose: props.companies.length > 1 ? nameOfCompany(props.companies.find(({ id }) => id === one.company)) : null,
            says: [
                one.from || one.to ? t('enterprise.ground.covers', { days: daysOf({ start: one.from ?? one.to, end: one.to ?? one.from }, locale.value) }) : null,
                one.seen_at ? t('enterprise.ground.seenAt', { at: formatDateTime(one.seen_at, locale.value) }) : null,
                one.share === null ? null : t('enterprise.ground.shareOfAll', { share: isolate(formatPercent(one.share, { locale: locale.value, decimals: 1 })) }),
            ].filter(Boolean),
        };
        all.set(key, { key, state: one.state, why, lines: [...(all.get(key)?.lines ?? []), line] });
    });

    // What is missing or old comes before what is all there: it is why somebody looks here.
    const weight = ({ state }) => ['act', 'watch', 'unknown', 'good'].indexOf(CARRIES[state] ?? 'unknown');

    return [...all.values()].sort((one, other) => weight(one) - weight(other));
});
</script>

<template>
  <ul class="sources">
    <li v-for="group in groups" :key="group.key" class="source" :class="{ 'source--many': group.lines.length > 2 }">
      <p class="source__head"><StatusChip :tone="chipOf(CARRIES[group.state])" :label="t(`enterprise.ground.covered.${group.state}`)" /><b v-if="group.lines.length > 1" class="num">{{ formatNumber(group.lines.length, { locale }) }}</b><span v-if="group.why">{{ isolateFigures(group.why) }}</span></p>
      <ul class="source__names">
        <li v-for="one in group.lines" :key="one.id">
          <p class="source__name"><span>{{ isolateFigures(one.name) }}</span><span v-if="one.whose" class="source__whose"><bdi>{{ one.whose }}</bdi></span></p>
          <p v-if="one.says.length > 0" class="source__says"><span v-for="line in one.says" :key="line" class="figures">{{ isolateFigures(line) }}</span></p>
        </li>
      </ul>
    </li>
  </ul>
</template>

<style scoped>
.sources, .source__names { margin: 0; padding: 0; list-style: none; }
/* Where there is room the kinds of standing stand beside each other; one that holds many has the width. */
.sources { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: var(--space-5); }
.source--many { grid-column: 1 / -1; }
.source { font-size: var(--type-1); line-height: var(--leading-body); }
.source p { margin: 0; }
.source__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); color: var(--text-2); }
.source__head b { font-weight: var(--weight-figure); color: var(--text); }
.source__names { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: var(--space-3) var(--space-5); margin-block-start: var(--space-3); }
.source__name { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.source__whose { font-weight: var(--weight-text); color: var(--text-3); }
.source__says { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); color: var(--text-3); font-size: var(--type-0); }
</style>
