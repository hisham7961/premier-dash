<script setup>
/* All that waits for this reader's word, by the center it comes from: how many, a dot for each, and since when the oldest of them waits.
 * That these days are the oldest is written once over them, and heard with each. */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The requests as the server gave them. */
    waits: { type: Array, required: true },
    /** As the server counted them: more than were fetched where there are very many. */
    total: { type: Number, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.approvals.${key}`, values);
const HUES = { workforce: 'sky', law: 'graphite', strategy: 'teal', enterprise: 'aqua', business: 'violet' };
const groups = computed(() => Object.entries(Object.groupBy(props.waits, ({ of }) => of)).map(([of, rows]) => ({ of, count: rows.length, oldest: rows.map(({ asked_at: at }) => at).filter(Boolean).sort()[0] ?? null })).sort((one, other) => other.count - one.count));
const beyond = computed(() => Math.max(0, props.total - props.waits.length));
</script>

<template>
  <Tile rank="lead" class="from" :title="word('mine')" :grips="grips">
    <p class="from__all"><span class="big"><FigureText :value="total" kind="count" /></span><small v-if="groups.some(({ oldest }) => oldest)" aria-hidden="true">{{ word('oldestSince') }}</small></p>
    <ul class="from__lanes">
      <li v-for="one in groups" :key="one.of" :class="`hue-${HUES[one.of] ?? 'chalk'}`">
        <p><strong><FigureText :value="one.count" kind="count" /></strong>{{ ' ' }}<span>{{ word(`of.${one.of}`) }}</span><small v-if="one.oldest"><span aria-hidden="true">{{ isolateFigures(formatDate(one.oldest, locale)) }}</span><span class="sr-only">{{ isolateFigures(word('oldest', { day: formatDate(one.oldest, locale) })) }}</span></small></p>
        <DotCount :count="one.count" :hue="HUES[one.of] ?? 'chalk'" :lines="3" />
      </li>
    </ul>
    <p v-if="beyond > 0" class="from__more">{{ tn('workforce.gov.approvals.beyond', beyond) }}</p>
  </Tile>
</template>

<style scoped>
.from__all { display: flex; align-items: flex-end; justify-content: space-between; gap: var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-7); line-height: var(--leading-tight); }
.from__lanes { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.from__lanes li { display: grid; gap: var(--space-2); }
.from__lanes p, .from__more { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.from__lanes strong { font-size: var(--type-4); font-weight: var(--weight-figure); }
.from__all small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.from__lanes small { margin-inline-start: auto; font-size: var(--type-1); color: var(--text-3); }
</style>
