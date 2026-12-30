<script setup>
/*
 * The products whose missing registration or licence matters first, and why each stands where it does.
 *
 * The order is the server's, from what the books sell and have to buy. A reader who may not see that
 * gets the list in its plain order, and which permission it takes. Two Odoo accounts are two lists:
 * a place among the sales of both would be a figure of neither.
 *
 * A product is one line: how much of the sales hangs on it as a length under its name, against the largest of its account, why it
 * stands there in words, and at the end of the line what is missing, market by market. What has no file at all wants no such
 * column and stands two beside each other.
 */
import { computed, ref } from 'vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { productFiles as api } from '../../../api/endpoints.js';
import { useCompanyResource, useLegalView } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { useTerminologyStore } from '../../../stores/terminology.js';
import { isolateFigures } from '../../figureText.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { lackState, lackedPaper, orderOf, standsFor } from '../../../lib/legalProducts.js';
import { soldTo } from '../../../lib/productTrade.js';

const props = defineProps({
    /** The entity whose books and files are read. Without one it is every company in view. */
    entityId: { type: Number, default: null },
});

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();

const { view, viewed } = useLegalView(['place', 'day']);
/** How many of each list are asked for: what the server shows first, and then all it gives. */
const limit = ref(null);
const question = computed(() => ({
    ...view.value,
    ...(props.entityId === null ? {} : { legal_entity_id: props.entityId }),
}));
const first = useCompanyResource(
    (signal) => api.priorities({ ...question.value, ...(limit.value === null ? {} : { limit: limit.value }) }, signal),
    () => JSON.stringify(question.value),
);

const accounts = computed(() => first.data.value?.data ?? []);
const most = computed(() => first.data.value?.meta.most ?? 0);
/* A year of sales is behind the order, so it is kept until something it rests on changes. */
const workedOut = computed(() => {
    const at = first.data.value?.meta.worked_out_at;

    return at && accounts.value.length > 0 ? isolateFigures(t('legal.frame.workedOutAt', { when: formatDateTime(at, locale.value) })) : null;
});
/** What a file lacks, and what sells with no file at all: the second is neither lacking nor in order. */
const listsOf = (account) => [
    { key: 'open', title: t('legal.products.first.open'), note: null, none: t('legal.products.first.openNone'), ...account.on_file },
    account.without_a_file && {
        key: 'unopened', title: t('legal.products.first.unopened'), note: t('legal.products.first.unopenedNote'), none: t('legal.products.first.unopenedNone'), ...account.without_a_file,
    },
].filter(Boolean);
const thereIsMore = computed(() => accounts.value.some((account) => listsOf(account).some(({ rows, total }) => rows.length < Math.min(total, most.value))));

function showMore() {
    limit.value = most.value;
    first.load();
}

/** How long the line of a product is beside the one that sells most of those in sight. */
const shareOf = (row) => Number(row.sales?.share ?? 0);
const lengthOf = (row, account) => (shareOf(row) / Math.max(...listsOf(account).flatMap(({ rows }) => rows.map(shareOf)))) * 100;

/** What the order rests on, and what of it this reader is not shown. */
const notes = (account) => {
    const { sales, purchases } = account;

    return [...new Set([
        sales.withheld === null && t('legal.products.first.period', { from: formatDate(sales.from, locale.value), to: formatDate(sales.to, locale.value) }),
        sales.read_from && t('legal.products.first.readFrom', { on: formatDate(sales.read_from, locale.value) }),
        saidIn(sales.withheld, locale.value),
        saidIn(purchases.withheld, locale.value),
        account.without_a_file === null && t('legal.products.first.unopenedWithheld'),
    ].filter(Boolean))];
};

/** Said once there is nothing more to ask for. */
const leftOut = ({ rows, total }) => (rows.length >= most.value && total > rows.length
    ? t('legal.products.first.most', { n: formatNumber(rows.length, { locale: locale.value }), total: formatNumber(total, { locale: locale.value }) })
    : null);
</script>

<template>
  <Sheet v-if="first.state.value !== 'off'" :class="{ awaited: first.data.value === null && ['idle', 'loading'].includes(first.state.value) }" :title="t('legal.products.first.title')" :notes="[t('legal.products.first.note')]">
    <template v-if="$slots.actions" #acts><slot name="actions" /></template>
    <ResourceState :resource="first" :rows="5">
      <SheetPart v-if="accounts.length === 0"><NothingYet :text="t('legal.products.first.noBooks')" /></SheetPart>

      <template v-for="account in accounts" :key="account.id">
        <h3 v-if="accounts.length > 1" class="account"><bdi>{{ account.name }}</bdi> <span class="quiet"><bdi>{{ formatList(account.companies, locale) }}</bdi></span></h3>
        <SheetPart v-for="list in listsOf(account)" :key="list.key" :title="list.title" :note="list.note ?? t(orderOf(account))" :level="accounts.length > 1 ? 4 : 3">
          <ul v-if="list.rows.length > 0" class="firsts" :class="`firsts--${list.key}`" :aria-label="terminology.term('product', t('legal.products.product'))">
            <li v-for="row in list.rows" :key="row.id">
              <div class="what">
                <p class="what__name"><OpenableName :to="`/legal/products/${row.id}`" class="record"><bdi>{{ row.name }}</bdi></OpenableName><span v-if="row.reference" class="code"><bdi>{{ row.reference }}</bdi></span></p>
                <i v-if="shareOf(row) > 0" class="what__long hue-violet" :style="{ inlineSize: `${lengthOf(row, account)}%` }" aria-hidden="true" />
                <template v-for="(part, place) in standsFor(row, account, { t, locale })" :key="place">
                  <p v-if="part.company" class="code"><bdi>{{ part.company }}</bdi></p>
                  <p v-for="line in part.lines" :key="line" class="line">{{ isolateFigures(line) }}</p>
                </template>
              </div>
              <ul v-if="list.key === 'open'" class="lacks" :aria-label="t('legal.products.first.lacks')">
                <li v-for="lack in row.lacks" :key="`${lack.file_id ?? lack.market.code}-${lack.what}`" class="lack">
                  <OpenableName :to="lack.file_id ? `/legal/products/files/${lack.file_id}` : `/legal/products/${row.id}`" class="record lack__where">{{ soldTo(lack.market, locale) }}</OpenableName>
                  <span class="lack__what">{{ lackedPaper(lack, t) }}</span>
                  <span class="lack__state"><StatusChip v-bind="lackState(lack, t)" /><span v-if="lack.expires_on" class="quiet">{{ isolateFigures(t('legal.products.first.until', { on: formatDate(lack.expires_on, locale) })) }}</span></span>
                  <span v-if="lack.rule" class="code lack__rule">{{ inLocale(lack.rule, 'title', locale) }}</span>
                </li>
              </ul>
            </li>
          </ul>
          <NothingYet v-else :text="viewed ? t('legal.view.nothing') : list.none" />
          <p v-if="leftOut(list)" class="more">{{ isolateFigures(leftOut(list)) }}</p>
        </SheetPart>
        <ListNotes class="told" :notes="notes(account)" />
      </template>
    </ResourceState>
    <template v-if="thereIsMore || workedOut" #foot>
      <div class="foot">
        <UiButton v-if="thereIsMore" size="sm" :loading="first.isLoading.value" @click="showMore">{{ t('legal.products.first.more') }}</UiButton>
        <p v-if="workedOut" class="more">{{ workedOut }}</p>
      </div>
    </template>
  </Sheet>
</template>

<style scoped>
/* While it is awaited it holds the room of its first rows, so that what stands under it does not come into the window and leave it again. */
.awaited { min-block-size: 30rem; }
.account { margin: 0; padding: var(--space-5) var(--table-inset) 0; font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.told { margin: 0; padding: 0 var(--table-inset) var(--space-4); }
.firsts, .lacks { display: grid; margin: 0; padding: 0; list-style: none; }
.firsts { gap: var(--space-5); }
.firsts > li { display: grid; gap: var(--space-3) var(--space-7); min-inline-size: 0; }
.what { min-inline-size: 0; }
.what p { margin: 0; }
.what__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.what__long { display: block; min-inline-size: var(--space-2); block-size: var(--space-2); margin-block: var(--space-2); border-radius: var(--corner-mark); background: var(--hue); }
.record { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.record:hover { text-decoration: underline; }
.code { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.line, .quiet, .more { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.more { margin: 0; }
.quiet { font-weight: var(--weight-text); }
.lacks { gap: var(--space-3); align-content: start; }
.lack { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.lack__where { font-size: var(--type-1); }
.lack__what { grid-column: 1; color: var(--text-2); }
.lack__rule { grid-column: 1; }
.lack__state { grid-area: 1 / 2 / span 3; display: grid; justify-items: end; align-content: start; gap: var(--space-1); }
.foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
@media (min-width: 900px) {
    .firsts--open > li { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .firsts--unopened { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-7); }
}
</style>
