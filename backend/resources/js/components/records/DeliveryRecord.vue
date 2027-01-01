<script setup>
/*
 * One movement of goods, read in full. The same part is the record's own page (`/deliveries/:id`) and what stands
 * beside the register when a row is opened there.
 *
 * A movement has no money on it, so nothing here pretends to a figure: what leads is the day it was scheduled for —
 * the only date a pending movement has — and where it stands. Lateness is the server's own count of days and stands
 * at that day rather than in a banner above the record: it is said of the day and is no place on the way.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import DataTable from '../DataTable.vue';
import UiIcon from '../UiIcon.vue';
import RecordFacts from './RecordFacts.vue';
import Share from './Share.vue';
import Way from './Way.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StateBlock from '../StateBlock.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    shipment: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const terminology = useTerminologyStore();
terminology.load();

const lines = computed(() => props.shipment.lines ?? []);

/* V3 §22's source company and source connection, in the margin where a record says where it is filed. */
const sourceFacts = computed(() => {
    const source = props.shipment?.source;
    if (!source) return [];

    const names = (source.companies ?? []).map((company) => company.name);
    const rows = names.length
        ? [{ key: 'company', label: t(names.length > 1 ? 'recordSource.companies' : 'recordSource.company'), value: formatList(names, locale.value) }]
        : [];

    if (source.connection && !source.connection_matches_company) {
        rows.push({ key: 'connection', label: t('recordSource.connection'), value: source.connection.name });
    }

    return rows;
});

/** What decides about a movement is a day: how late it is, or the day it was carried out, or the one it is booked for. The others stand beside it. */
const day = computed(() => {
    if (props.shipment.is_late) return { key: 'late', label: null, said: tn('deliveries.daysLate', props.shipment.days_late ?? 0) };
    const key = props.shipment.completed_at ? 'completed' : 'scheduled';

    return { key, label: t(`deliveries.${key}`), said: formatDateTime(props.shipment[`${key}_at`], locale.value) ?? '\u2014' };
});
const told = computed(() => [
    { key: 'scheduled', label: t('deliveries.scheduled'), value: formatDateTime(props.shipment.scheduled_at, locale.value) },
    { key: 'completed', label: t('deliveries.completed'), value: props.shipment.completed_at ? formatDateTime(props.shipment.completed_at, locale.value) : t('deliveries.notYet') },
].filter(({ key }) => key !== day.value.key));

/** What has been carried out is in order; what has not is goods to be watched, and what is late is at risk. */
const hue = computed(() => (props.shipment.is_late ? 'coral' : (props.shipment.state === 'done' ? 'teal' : 'amber')));
const doneOf = (row) => (moved(row) && Number(row.quantity_demanded) > 0 ? Number(row.quantity_done) / Number(row.quantity_demanded) : null);

const facts = computed(() => [
    ...sourceFacts.value,
    props.shipment.order ? { key: 'order', label: t(props.shipment.order.kind === 'purchase' ? 'deliveries.purchaseOrder' : 'deliveries.salesOrder'), value: props.shipment.order.number } : null,
    // Where the order itself stands above, the word it came under is the same number once more.
    props.shipment.source_document !== props.shipment.order?.number ? { key: 'source', label: t('deliveries.source'), value: props.shipment.source_document } : null,
    { key: 'read', label: t('record.lastRead'), value: props.shipment.synced_at ? formatDate(props.shipment.synced_at, locale.value) : null },
].filter(Boolean));

const opens = useOpenable();

const orderTo = computed(() => {
    const order = props.shipment.order;
    if (!order) return null;
    return opens(order.kind === 'purchase' ? `/purchase-orders/${order.id}` : `/orders/${order.id}`);
});

/*
 * Where it stands: the states a movement goes through in Odoo, and the one it is in now lit. Odoo has two words for the second, which are one
 * place on the way. One that was called off has no way on, and says only that. Which kind of movement it is stands in the head, and that it is
 * late stands at the day it was due.
 */
const PLACES = [['draft'], ['confirmed', 'waiting'], ['assigned'], ['done']];
const steps = computed(() => {
    const { state } = props.shipment;
    const at = PLACES.findIndex((words) => words.includes(state));
    if (at < 0) return [{ key: 'state', label: t(`deliveries.states.${state}`, {}, state ?? '—'), at: 'off' }];

    return PLACES.map((words, n) => ({
        key: words[0],
        icon: words[0] === 'done' ? 'deliveries' : null,
        label: t(`deliveries.states.${n === at ? state : words[0]}`),
        at: n < at || state === 'done' ? 'done' : (n === at ? 'here' : 'none'),
    }));
});

const columns = computed(() => [
    { key: 'product', label: terminology.term('product', t('orders.product')), primary: true, prose: true },
    { key: 'quantity_demanded', label: t('deliveries.demanded'), align: 'end', numeric: true },
    // Before anything has moved the column would stand empty in every row: that nothing has is said in the head.
    ...(lines.value.some((row) => moved(row) || row.state === 'done') ? [{ key: 'quantity_done', label: t('deliveries.moved'), align: 'end', numeric: true, sentence: true }] : []),
]);

/** Nothing is said to have moved before it has, nor where Odoo does not say how much did. */
const moved = (row) => row.quantity_done !== null && row.quantity_done !== undefined;

/*
 * Both directions are worth a word. A short delivery is something to chase; an over-delivery is a receipt of more than
 * was ordered, which is equally something a reader should notice rather than have to compare two columns to find.
 */
const short = (row) => moved(row) && Number(row.quantity_done) < Number(row.quantity_demanded);
const over = (row) => moved(row) && Number(row.quantity_done) > Number(row.quantity_demanded);
</script>

<template>
  <div class="ship">
    <RecordHead
      :kind="t(`deliveries.kinds.${shipment.kind}`, {}, t('deliveries.number'))"
      :name="shipment.number"
      :under="shipment.partner?.name ?? null"
      :level="inList ? 2 : 1"
      :alone="inList ? `/deliveries/${shipment.id}` : null"
      :figure-label="day.label"
      :told="told"
      :hue="hue"
    >
      <template #figure><bdi class="ship__day">{{ day.said }}</bdi></template>
      <template #standing><Way :label="t('record.standing')" :steps="steps" :hue="hue" /></template>
    </RecordHead>

    <Sheet apart :level="inList ? 3 : 2" :notes="shipment.is_late ? [t('deliveries.lateNote')] : []">
      <SheetPart :title="t('deliveries.lines')" :level="inList ? 3 : 2" flush>
        <DataTable v-if="lines.length" :columns="columns" :rows="lines" :empty-text="t('table.noResults')">
          <template #cell-product="{ row }">
            <bdi>{{ row.product ?? '\u2014' }}</bdi>
            <span v-if="row.sku" class="line__sku">{{ row.sku }}</span>
            <span v-if="row.is_return" class="line__word">{{ t('deliveries.return') }}</span>
          </template>
          <template #cell-quantity_demanded="{ row }">{{ formatNumber(row.quantity_demanded, { locale, decimals: 2 }) }}</template>
          <template #cell-quantity_done="{ row }">
            <div class="line__moved">
            <Share v-if="moved(row)" :of="doneOf(row)" :hue="short(row) ? 'amber' : 'teal'"><bdi>{{ formatNumber(row.quantity_done, { locale, decimals: 2 }) }}</bdi></Share>
            <!--
                A dash in a column of quantities is read as a quantity. Where the movement is done but the server did
                not say how much moved, the word says so; where it has not moved yet, the place is left empty — the
                record's own standing says why, and nothing was counted to print.
            -->
            <span v-else-if="row.state === 'done'" class="line__none">{{ t('deliveries.movedUnknown') }}</span>
                                <span v-else>—</span>
            <span v-if="short(row)" class="line__word line__word--sign"><UiIcon name="info" :size="14" />{{ t('deliveries.short') }}</span>
            <span v-else-if="over(row)" class="line__word line__word--sign"><UiIcon name="info" :size="14" />{{ t('deliveries.over') }}</span>
            </div>
          </template>
        </DataTable>
        <div v-else class="ship__none"><StateBlock state="empty" :body="t('deliveries.noLines')" :retryable="false" /></div>
      </SheetPart>

      <template #margin>
        <SheetPart :title="t('record.filing')" :level="inList ? 3 : 2">
          <RecordFacts :facts="facts">
            <template v-if="orderTo" #order="{ fact }"><RouterLink :to="orderTo"><bdi>{{ fact.value }}</bdi></RouterLink></template>
          </RecordFacts>
        </SheetPart>
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.ship { display: grid; gap: var(--frame-gap); min-width: 0; }
.ship__day { font-size: var(--type-5); line-height: var(--leading-head); }
.ship__none { padding: var(--space-4) var(--table-inset); }
.line__sku { display: block; font-size: var(--type-0); color: var(--text-3); margin-top: var(--space-1); }
.line__word { display: block; font-size: var(--type-0); color: var(--text-2); margin-top: var(--space-1); }
.line__word--sign { display: inline-flex; align-items: center; gap: var(--space-1); direction: inherit; }
.line__moved { display: grid; justify-items: stretch; }
.line__moved .line__word--sign { justify-content: start; }
.line__none { color: var(--text-3); }
/* A day with its hour is longer than a figure: on a phone it goes on in a second line and is no wider than its piece. */
@media (max-width: 640px) { .ship__day { display: block; font-size: var(--type-4); white-space: normal; } .line__moved .line__word--sign { justify-content: end; } }
</style>
