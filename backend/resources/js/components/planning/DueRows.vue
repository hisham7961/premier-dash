<script setup>
/*
 * Payments that are expected and stand on no bill, each on the day it falls due: a leaf of the calendar, what it is, and its amount with a
 * hatched bar for its size among the others, because none of it has happened. What is counted of it is said only where that is not all of it.
 *
 *     <DueRows :label="…" :items="[{ key, on, name, also, says: ['…'], metric, counted, to }]" :notes="[…]" />
 *
 * `also` is what is not usual about its day. `counted` is the figure a statement takes of it: left out where every amount is counted whole, null where none of it is. Why an amount is
 * missing stands once under the rows it is missing from.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import RowLine from '../layout/RowLine.vue';
import Share from '../records/Share.vue';
import { figureNotes } from '../../lib/figureNotes.js';
import { formatDate, formatList } from '../../lib/format.js';
import { inView } from '../../lib/share.js';
import { isAvailable } from '../../lib/metric.js';
import { nameIn } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    notes: { type: Array, default: () => [] },
    hue: { type: String, default: 'coral' },
});

const { t, locale } = useI18n();
const size = computed(() => inView(props.items, ({ metric }) => (isAvailable(metric) ? metric.value : null), ({ metric }) => metric?.currency));
/** Both withheld for one reason: the row says it of the amount, and the part of it adds nothing. */
const isWithheld = ({ metric, counted }) => [metric, counted].every((one) => one?.state === 'unavailable') && metric.reason === counted.reason;
/** What is taken of it, where that is another figure than its own. */
const isPart = ({ metric, counted }) => counted !== undefined && !isWithheld({ metric, counted }) && !(isAvailable(counted) && isAvailable(metric) && counted.value === metric.value && counted.currency === metric.currency);
const missing = computed(() => {
    const without = props.items.filter(({ metric }) => metric?.state === 'unavailable');

    return figureNotes(without.map((item) => ({ label: item.named ?? item.name, metric: item.metric })), { t, locale: locale.value })
        .map(({ text, labels }) => (labels.length === props.items.length ? text : `${formatList(labels.map(nameIn), locale.value)}: ${text}`));
});
const all = computed(() => [...missing.value, ...props.notes.filter(Boolean)]);
</script>

<template>
  <div class="due">
    <ul :aria-label="label">
      <li v-for="item in items" :key="item.key">
        <RowLine :name="item.name" :day="item.on" :when="item.on ? formatDate(item.on, locale) : null">
          <span class="due__figure"><Share :of="size(item)" :hue="hue" is-open><FigureText :metric="item.metric" /></Share></span>
          <template #under>
            <span v-if="item.also" class="due__also">{{ item.also }}</span>
            <span v-for="one in (item.says ?? []).filter(Boolean)" :key="one">{{ one }}</span>
          </template>
          <template v-if="isPart(item)" #beside><small class="due__part">{{ item.counted ? t('cashFlow.tax.counted') : t('cashFlow.supposed.notCounted') }} <FigureText v-if="item.counted" :metric="item.counted" /></small></template>
        </RowLine>
        <OpenableLink v-if="item.to" class="due__to" :to="item.to">{{ t('cashFlow.due.open') }}<span class="sr-only">{{ ' ' }}{{ item.named ?? item.name }}</span></OpenableLink>
      </li>
    </ul>
    <NoteLine v-if="all.length > 0" :notes="all" />
  </div>
</template>

<style scoped>
.due { container-type: inline-size; display: grid; gap: var(--space-3); }
.due ul { margin: 0; padding: 0; list-style: none; }
.due li { padding-block: var(--space-3); }
/* Every bar is as long as the next one can be, so that their ends are compared by eye. */
.due__figure { display: grid; justify-items: end; inline-size: 216px; }
.due__figure :deep(.share) { justify-items: end; max-inline-size: none; }
.due__figure :deep(.share__bed) { inline-size: 100%; }
/* Where the piece is narrow, in a hand or as one of two beside each other, the name has the row and the amount stands under it. */
@container (max-width: 500px) {
    .due :deep(.line) { grid-template-columns: minmax(0, 1fr); }
    .due :deep(.line--day) { grid-template-columns: 52px minmax(0, 1fr); }
    .due :deep(.line__leaf) { grid-row-end: span 3; align-self: start; }
    .due :deep(.line > :not(.line__leaf)) { grid-column: -2 / -1; }
    .due :deep(.line__figure) { text-align: start; }
    .due__figure { justify-items: stretch; inline-size: 100%; }
    .due__figure :deep(.share) { justify-items: start; }
    .due__figure :deep(.share__bed) { direction: inherit; }
}
.due__also { color: var(--text); font-weight: var(--weight-word); }
.due__part { font-size: var(--type-1); color: var(--text-3); }
.due__to { font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; text-underline-offset: 4px; }
</style>
