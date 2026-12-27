<script setup>
/*
 * The products whose missing registration or licence matters first, and why each stands where it does.
 *
 * The order is the server's, from what the books sell and have to buy. A reader who may not see that
 * gets the list in its plain order, and which permission it takes. Two Odoo accounts are two lists:
 * a place among the sales of both would be a figure of neither.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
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

const known = (account) => account.sales.withheld === null || account.purchases.withheld === null;
const columns = (account, list) => [
    { key: 'name', label: terminology.term('product', t('legal.products.product')), primary: true },
    ...(known(account) ? [{ key: 'why', label: t('legal.products.first.why'), prose: true }] : []),
    ...(list.key === 'open' ? [{ key: 'open', label: t('legal.products.first.lacks'), prose: true }] : []),
];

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
  <PageSection v-if="first.state.value !== 'off'" :title="t('legal.products.first.title')" :subtitle="t('legal.products.first.note')">
    <template v-if="$slots.actions" #actions><slot name="actions" /></template>
    <ResourceState :resource="first" :rows="5">
      <NothingYet v-if="accounts.length === 0" :text="t('legal.products.first.noBooks')" />

      <div v-else class="accounts">
        <div v-for="account in accounts" :key="account.id">
          <h3 v-if="accounts.length > 1" class="account"><bdi>{{ account.name }}</bdi> <span class="quiet"><bdi>{{ formatList(account.companies, locale) }}</bdi></span></h3>
          <p class="order">{{ t(orderOf(account)) }}</p>

          <section v-for="list in listsOf(account)" :key="list.key" class="list">
            <component :is="accounts.length > 1 ? 'h4' : 'h3'">{{ list.title }}</component>
            <p v-if="list.note" class="order">{{ list.note }}</p>
            <div v-if="list.rows.length > 0" class="framed">
              <DataTable :columns="columns(account, list)" :rows="list.rows" :row-to="(row) => `/legal/products/${row.id}`">
                <template #cell-name="{ row }">
                  <router-link :to="`/legal/products/${row.id}`" class="record" @click.stop><bdi>{{ row.name }}</bdi></router-link>
                  <span v-if="row.reference" class="code"><bdi>{{ row.reference }}</bdi></span>
                </template>
                <template #cell-why="{ row }">
                  <div>
                    <template v-for="(part, place) in standsFor(row, account, { t, locale })" :key="place">
                      <p v-if="part.company" class="code"><bdi>{{ part.company }}</bdi></p>
                      <p v-for="line in part.lines" :key="line" class="line">{{ isolateFigures(line) }}</p>
                    </template>
                  </div>
                </template>
                <template #cell-open="{ row }">
                  <div class="lacks">
                    <div v-for="lack in row.lacks" :key="`${lack.file_id ?? lack.market.code}-${lack.what}`" class="lack">
                      <router-link :to="lack.file_id ? `/legal/products/files/${lack.file_id}` : `/legal/products/${row.id}`" class="record" @click.stop>{{ soldTo(lack.market, locale) }}</router-link>
                      <span>{{ lackedPaper(lack, t) }}</span>
                      <StatusChip v-bind="lackState(lack, t)" />
                      <span v-if="lack.expires_on" class="quiet">{{ isolateFigures(t('legal.products.first.until', { on: formatDate(lack.expires_on, locale) })) }}</span>
                      <span v-if="lack.rule" class="code">{{ inLocale(lack.rule, 'title', locale) }}</span>
                    </div>
                  </div>
                </template>
              </DataTable>
            </div>
            <NothingYet v-else :text="viewed ? t('legal.view.nothing') : list.none" />
            <p v-if="leftOut(list)" class="more">{{ isolateFigures(leftOut(list)) }}</p>
          </section>

          <ListNotes :notes="notes(account)" />
        </div>
        <div v-if="thereIsMore"><UiButton size="sm" :loading="first.isLoading.value" @click="showMore">{{ t('legal.products.first.more') }}</UiButton></div>
        <p v-if="workedOut" class="more">{{ workedOut }}</p>
      </div>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.accounts { display: grid; gap: var(--space-5); }
.account { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.list { margin-block-start: var(--space-3); }
.list h3, .list h4 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.order, .more { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.list .order { margin-block-end: var(--space-2); }
.more { margin-block-start: var(--space-2); }
.record { color: var(--text); font-weight: 500; text-decoration: none; }
.record:hover { color: var(--brand-ink); text-decoration: underline; }
.code { display: block; margin: 0; font-size: var(--type-0); color: var(--text-muted); }
.quiet { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lacks { display: grid; gap: var(--space-2); }
.lack { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.lack .code { flex-basis: 100%; }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
