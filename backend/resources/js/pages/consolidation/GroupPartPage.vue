<script setup>
/*
 * The posted entries behind one part of a line, as Odoo has them: in the currency of the company they are in, and of the days that part is
 * of. What they come to leads, and beside it the way that amount went into the report: at which rate, and which share of it.
 */
import { computed, watch } from 'vue';
import OpenableName from '../../components/OpenableName.vue';
import DataTable from '../../components/DataTable.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import MoneyText from '../../components/MoneyText.vue';
import FigureText from '../../components/ui/FigureText.vue';
import RowLine from '../../components/layout/RowLine.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiIcon from '../../components/UiIcon.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { formatDate, formatDateRange, formatFacts } from '../../lib/format.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { id: group } = useGroup();
const report = useRecordId('report');
const part = useRecordId('part');
const { asked, set } = useAddressFilters(['page']);

const isNarrow = useNarrow('row');
const word = (key, params) => t(`consolidation.part.${key}`, params);

const listed = useResource((signal) => api.entries(group.value, report.value, part.value, asked.value, signal));
watch(asked, () => listed.load(), { immediate: true });
const meta = computed(() => listed.data.value.meta);
const of = computed(() => meta.value.part);
/** An amount the report worked out by itself has nothing behind it, which is an answer and no fault. */
const hasNone = computed(() => listed.error.value?.status === 422);

const span = computed(() => (meta.value.from === null
    ? word('upTo', { on: formatDate(meta.value.to, locale.value) })
    : formatDateRange(meta.value.from, meta.value.to, locale.value)));
const amount = (metric) => (isAvailable(metric) ? figure(formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value }), metric.currency) : null);
/** How the amount went into the report. A rate of one changes nothing, and is not said. */
const way = computed(() => [
    { key: 'rate', label: word('rate'), value: Number(of.value.rate) === 1 && !of.value.basis ? null : of.value.rate, note: said(of.value.basis, locale.value) },
    { key: 'share', label: word('share'), value: of.value.share ? formatPercent(of.value.share, { locale: locale.value, decimals: decimalsOf(of.value.share, 0) }) : null },
].filter(({ value, note }) => value || note));

/** One currency, the whole of it, and not a cent moved: what the report took is what the books say. */
const isAsBooked = computed(() => isAvailable(of.value.amount) && isAvailable(meta.value.net) && of.value.amount.currency === meta.value.net.currency
    && of.value.amount.value === meta.value.net.value && Number(of.value.share) === 100 && way.value.every(({ key }) => key === 'share'));
const wholeShare = computed(() => way.value.find(({ key }) => key === 'share')?.value);

const columns = computed(() => [
    { key: 'on', label: word('on'), nowrap: true },
    { key: 'entry', label: word('entry'), primary: true },
    { key: 'partner', label: word('partner') },
    { key: 'debit', label: word('debit'), numeric: true },
    { key: 'credit', label: word('credit'), numeric: true },
]);

/** On a phone an entry is one row: the side it is on in a word, before its amount. */
const sidesOf = (row) => ['debit', 'credit'].filter((side) => decimalSign(row[side].amount) !== 0);

const title = computed(() => (listed.data.value && of.value.account ? formatFacts([of.value.account.code, of.value.account.name].map(asWritten), locale.value) : word('title')));
const subtitle = computed(() => (listed.data.value ? formatFacts([said(meta.value.report.kind, locale.value), formatDateRange(meta.value.report.period.from, meta.value.report.period.to, locale.value)], locale.value) : null));
</script>

<template>
  <GroupPage :title="title" :subtitle="subtitle">
    <StateBlock v-if="hasNone" state="empty" :title="word('none')" :body="refusalsOf(listed.error.value, t, locale)[0]" />
    <GroupRecord v-else :resource="listed">
      <LeadArea :label="word('lead')" :period="span" :metric="meta.net" :finding="of.company?.name">
        <p v-if="!meta.agrees && isAvailable(of.local)" class="moved">{{ isolateFigures(word('moved', { amount: amount(of.local) })) }}</p>
        <!-- What goes in as the books have it needs no block of its own beside its amount: a line says so. -->
        <p v-if="isAsBooked" class="whole"><UiIcon name="done" :size="18" /><span><b class="num">{{ wholeShare }}</b> {{ word('asBooked') }}</span></p>
        <template v-if="!isAsBooked" #beside>
          <Tile hue="violet" class="into" :wide="4" :title="word('amount')">
            <dl v-if="way.length > 0" class="way">
              <div v-for="one in way" :key="one.key"><dt>{{ one.label }}</dt><dd><b v-if="one.value" class="num">{{ one.value }}</b><small v-if="one.note">{{ one.note }}</small></dd></div>
            </dl>
            <template #foot><FigureText class="way__sum big" :metric="of.amount" /></template>
          </Tile>
        </template>
      </LeadArea>

      <Sheet :title="t('consolidation.part.entries')"><SheetPart flush>
        <ul v-if="isNarrow && listed.data.value.data.length > 0" class="entries" :aria-label="t('consolidation.part.entries')">
          <li v-for="row in listed.data.value.data" :key="row.id">
            <RowLine :name="row.label ?? row.entry" :when="formatDate(row.on, locale)" :also="row.partner">
              <span v-for="side in sidesOf(row)" :key="side" class="entries__side"><small>{{ word(side) }}</small> <MoneyText :value="row[side].amount" :currency="row[side].currency" :decimals="row[side].decimals" /></span>
              <template #under>
                <OpenableName v-if="row.invoice_id" :to="{ name: 'invoice', params: { id: row.invoice_id } }" class="open"><bdi>{{ row.entry }}</bdi></OpenableName>
                <bdi v-else-if="row.label">{{ row.entry }}</bdi>
              </template>
            </RowLine>
          </li>
        </ul>
        <DataTable v-else :columns="columns" :rows="listed.data.value.data" :empty-text="word('noEntries')">
          <template #cell-on="{ value }"><span class="figures">{{ formatDate(value, locale) }}</span></template>
          <template #cell-entry="{ row }">
            <OpenableName v-if="row.invoice_id" :to="{ name: 'invoice', params: { id: row.invoice_id } }" class="open"><bdi>{{ row.entry }}</bdi></OpenableName>
            <bdi v-else>{{ row.entry }}</bdi>
            <span v-if="row.label" class="aside"><bdi>{{ row.label }}</bdi></span>
          </template>
          <template v-for="side in ['debit', 'credit']" :key="side" #[`cell-${side}`]="{ value }">
            <MoneyText v-if="decimalSign(value.amount) !== 0" :value="value.amount" :currency="value.currency" :decimals="value.decimals" />
            <!-- Something has to stand here: a cell given nothing at all is filled by the table itself, with the answer as it came. -->
            <span v-else />
          </template>
        </DataTable>
      </SheetPart></Sheet>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </GroupRecord>
  </GroupPage>
</template>

<style scoped>
.moved { margin: var(--space-3) 0 0; max-inline-size: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--watch); }
.whole { display: flex; align-items: center; gap: var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.whole b { color: var(--text); font-weight: var(--weight-figure); }
.open { color: inherit; font-weight: var(--weight-name); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.open:hover { text-decoration-color: currentcolor; }
.aside { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.entries { margin: 0; padding: 0 var(--table-inset); list-style: none; }
.entries li { padding-block: var(--space-3); }
.entries__side { display: grid; justify-items: end; }
.entries__side small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }
.into { block-size: 100%; }
.way { display: grid; gap: var(--space-3); margin: 0; }
.way > div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); }
.way dt { font-size: var(--type-1); }
.way dd { display: grid; margin: 0; text-align: end; font-size: var(--type-2); }
.way small { font-size: var(--type-1); }
.way__sum { font-size: var(--type-5); font-weight: var(--weight-lead); }
</style>
