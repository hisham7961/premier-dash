<script setup>
/*
 * One movement of goods, read in full. The same part is the record's own page (`/deliveries/:id`) and what stands
 * beside the register when a row is opened there.
 *
 * A movement has no money on it, so nothing here pretends to a figure: what leads is the day it was scheduled for —
 * the only date a pending movement has — and where it stands. Lateness is the server's own count of days and stands
 * among the steps rather than in a banner above the record, because it is part of where the movement stands and not
 * news about it.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import DataTable from '../DataTable.vue';
import NoteLine from '../ui/NoteLine.vue';
import NoteMark from '../ui/NoteMark.vue';
import Progression from '../ui/Progression.vue';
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

const opens = useOpenable();

/*
 * Where this record is beside its register, the way to its own address is a link like any other: it is drawn only for
 * a reader whose places include that page, and is a line of text for anybody else.
 */
const alone = computed(() => opens(`/deliveries/${props.shipment.id}`));

const orderTo = computed(() => {
    const order = props.shipment.order;
    if (!order) return null;
    return opens(order.kind === 'purchase' ? `/purchase-orders/${order.id}` : `/orders/${order.id}`);
});

/* Where it stands: that it is booked, the day it was due, and whether it has been carried out. */
const steps = computed(() => {
    const shipment = props.shipment;

    return [
        { key: 'kind', label: t(`deliveries.kinds.${shipment.kind}`, {}, shipment.kind ?? '—'), at: 'done' },
        {
            key: 'due',
            label: shipment.is_late ? tn('deliveries.daysLate', shipment.days_late ?? 0) : formatDate(shipment.scheduled_at, locale.value),
            at: shipment.is_late ? 'none' : 'done',
        },
        {
            key: 'state',
            label: t(`deliveries.states.${shipment.state}`, {}, shipment.state ?? '—'),
            at: shipment.state === 'done' ? 'done' : (shipment.state === 'cancel' ? 'off' : 'none'),
        },
    ];
});

const columns = computed(() => [
    { key: 'product', label: terminology.term('product', t('orders.product')), primary: true, prose: true },
    { key: 'quantity_demanded', label: t('deliveries.demanded'), align: 'end', numeric: true },
    { key: 'quantity_done', label: t('deliveries.moved'), align: 'end', numeric: true, sentence: true },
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
    >
      <template #standing><Progression :label="t('record.standing')" :steps="steps" /></template>
      <template #acts>
        <RouterLink v-if="inList && alone" class="ship__alone" :to="alone">{{ t('record.openAlone') }}</RouterLink>
      </template>
    </RecordHead>

    <Sheet :level="inList ? 3 : 2" :notes="shipment.is_late ? [t('deliveries.lateNote')] : []">
      <SheetPart :title="t('deliveries.lines')" :level="inList ? 4 : 3" flush>
        <DataTable v-if="lines.length" :columns="columns" :rows="lines" :empty-text="t('table.noResults')">
          <template #cell-product="{ row }">
            <bdi>{{ row.product ?? '\u2014' }}</bdi>
            <span v-if="row.sku" class="line__sku">{{ row.sku }}</span>
            <span v-if="row.is_return" class="line__word">{{ t('deliveries.return') }}</span>
          </template>
          <template #cell-quantity_demanded="{ row }">{{ formatNumber(row.quantity_demanded, { locale, decimals: 2 }) }}</template>
          <template #cell-quantity_done="{ row }">
            <bdi v-if="moved(row)">{{ formatNumber(row.quantity_done, { locale, decimals: 2 }) }}</bdi>
            <!--
                A dash in a column of quantities is read as a quantity. Where the movement is done but the server did
                not say how much moved, the word says so; where it has not moved yet, the place is left empty — the
                record's own standing says why, and nothing was counted to print.
            -->
            <span v-else-if="row.state === 'done'" class="line__none">{{ t('deliveries.movedUnknown') }}</span>
            <span v-if="short(row)" class="line__word"><NoteMark />{{ t('deliveries.short') }}</span>
            <span v-else-if="over(row)" class="line__word"><NoteMark />{{ t('deliveries.over') }}</span>
          </template>
        </DataTable>
        <div v-else class="ship__none"><StateBlock state="empty" :body="t('deliveries.noLines')" :retryable="false" /></div>
      </SheetPart>

      <template #margin>
        <dl class="facts">
          <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
          <div><dt>{{ t('deliveries.scheduled') }}</dt><dd>{{ formatDateTime(shipment.scheduled_at, locale) }}</dd></div>
          <div><dt>{{ t('deliveries.completed') }}</dt><dd>{{ shipment.completed_at ? formatDateTime(shipment.completed_at, locale) : t('deliveries.notYet') }}</dd></div>
          <div v-if="shipment.source_document"><dt>{{ t('deliveries.source') }}</dt><dd><bdi>{{ shipment.source_document }}</bdi></dd></div>
          <div v-if="shipment.order">
            <dt>{{ t(shipment.order.kind === 'purchase' ? 'deliveries.purchaseOrder' : 'deliveries.salesOrder') }}</dt>
            <dd>
              <RouterLink v-if="orderTo" :to="orderTo"><bdi>{{ shipment.order.number }}</bdi></RouterLink>
              <bdi v-else>{{ shipment.order.number }}</bdi>
            </dd>
          </div>
          <div v-if="shipment.synced_at"><dt>{{ t('record.lastRead') }}</dt><dd>{{ formatDate(shipment.synced_at, locale) }}</dd></div>
        </dl>
        <NoteLine v-if="shipment.is_late" :notes="[tn('deliveries.daysLate', shipment.days_late ?? 0)]" />
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
.ship { display: grid; gap: var(--space-4); min-width: 0; }
.ship__alone { font-size: var(--type-1); }
.ship__none { padding: var(--space-4) var(--table-inset) 0; }
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
.line__sku { display: block; font-family: var(--font-mono); font-size: var(--type-0); color: var(--text-3); margin-top: var(--space-1); }
.line__word { display: block; font-size: var(--type-0); color: var(--text-2); margin-top: var(--space-1); }
.line__none { color: var(--text-3); }
</style>
