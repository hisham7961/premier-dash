<script setup>
/*
 * Records under the day they are of: the day is said once for all of its records, the other party comes first and the document under it,
 * and the amount stands at the end in its own currency. What takes money back is marked at its edge and says so.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FigureText from '../../ui/FigureText.vue';
import ListNotes from '../ListNotes.vue';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** What the page is narrowed to, and so is not said again on a row. */
    query: { type: Object, required: true },
    entity: { type: [String, Number], default: null },
    /** The other party is nobody's to see, or is the same on every row. */
    nameless: { type: Boolean, default: false },
});
const { t, locale } = useI18n();

const days = computed(() => [...Map.groupBy(props.rows, ({ on }) => on)].map(([on, records]) => ({ on, records })));
/* Which company it was is worth saying only where the page shows more than one. */
const several = computed(() => new Set(props.rows.map(({ company }) => company.id)).size > 1);
/** The state and the country of the other party, without whichever the page is titled by, and what kind of customer it is. */
const about = (row) => inOneLine([
    props.query.state ? null : row.state,
    row.country && !props.query.country ? saidIn(row.country, locale.value) : null,
    row.customer && !props.query.customer ? t(`legal.crossBorder.dealing.customer.${row.customer}`) : null,
    several.value ? row.company.name : null,
], locale.value);
/* What most of them say of the other party is one line under them, and stands on a row only where it differs. */
const usual = computed(() => theUsual(props.rows.map(about)) || null);
const addressOf = (row) => (row.what === 'document' ? { path: `/legal/cross-border/documents/${row.id}`, query: { entity: props.entity } } : null);
</script>

<template>
  <ol class="ledger">
    <li v-for="day in days" :key="day.on" class="day">
      <h3>{{ formatDate(day.on, locale) }}</h3>
      <ul>
        <li v-for="row in day.records" :key="row.key" :class="{ 'is-back': row.reverses }">
          <div class="who">
            <p v-if="!nameless" class="party"><bdi>{{ row.party ?? t('legal.shared.notRecorded') }}</bdi></p>
            <p v-if="about(row)" :class="{ 'sr-only': about(row) === usual }">{{ about(row) }}</p>
          </div>
          <div class="paper">
            <p class="name"><OpenableName v-if="addressOf(row)" :to="addressOf(row)"><bdi>{{ row.name }}</bdi></OpenableName><bdi v-else>{{ row.name }}</bdi></p>
            <p v-if="row.reference"><bdi>{{ row.reference }}</bdi></p>
            <p v-if="row.reverses" class="back">{{ t('legal.crossBorder.party.reverses') }}</p>
          </div>
          <p class="amount"><FigureText :metric="row.amount" reason /></p>
        </li>
      </ul>
    </li>
  </ol>
  <ListNotes :notes="usual ? [t('legal.frame.sameForMost', { name: t('legal.crossBorder.dealing.otherParty'), value: usual })] : []" />
</template>

<style scoped>
.ledger { container-type: inline-size; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
ul { margin: 0; padding: 0; list-style: none; }
p { margin: 0; color: var(--text-2); }
.day { display: grid; grid-template-columns: 8rem minmax(0, 1fr); gap: 0 var(--space-5); }
.day + .day { border-block-start: 1px solid var(--line); }
h3 { margin: 0; padding-block: var(--space-4); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.day ul li { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(9rem, auto); align-items: start; gap: var(--space-1) var(--space-5); padding-block: var(--space-4); }
.day ul li + li { border-block-start: 1px solid var(--line); }
.party, .name { font-size: var(--type-2); line-height: var(--leading-head); color: var(--text); }
.party { font-weight: var(--weight-name); }
.name :deep(a) { color: inherit; text-underline-offset: 4px; }
.back { color: var(--amber-ink); }
.is-back::before { content: ''; position: absolute; inset-block: var(--space-4); inset-inline-start: calc(-1 * var(--space-4)); inline-size: 4px; border-radius: var(--corner-pill); background: var(--amber); }
.amount { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-align: end; }
@container (max-width: 640px) {
    .day { grid-template-columns: minmax(0, 1fr); }
    h3 { padding-block-end: 0; color: var(--text-2); }
    .day ul li { grid-template-columns: minmax(0, 1fr) auto; }
    .is-back { padding-inline-start: var(--space-4); }
    .is-back::before { inset-inline-start: 0; }
    .paper { grid-row: 2; grid-column: 1 / -1; }
}
</style>
