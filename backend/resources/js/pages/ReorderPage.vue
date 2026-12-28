<script setup>
/*
 * Smart Reorder — V3 §33 and §34.
 *
 * §58: *"Never automatically create purchase orders."* Nothing on this screen writes to Odoo and
 * nothing here can. What it does is record what somebody decided against the recommendation they were
 * looking at (`BuyingDecision.vue`), and ask a second person where the business wants two.
 *
 * The default list is the configured low-stock watch list, and its limitation is on the screen:
 * a product nobody set a threshold for never appears, which is exactly the thing §34 argues a
 * computed reorder point should replace. Saying so is the difference between an empty list that
 * means "nothing to order" and one that means "nobody has told us what to watch".
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BuyingDecision from '../components/planning/BuyingDecision.vue';
import LegalDialog from '../components/legal/LegalDialog.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import MoneyText from '../components/MoneyText.vue';
import ResourceState from '../components/ResourceState.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MetricNotes from '../components/MetricNotes.vue';
import { reorder as api } from '../api/endpoints.js';
import { useDialog } from '../composables/useDialog.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { formatDate } from '../lib/format.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const route = useRoute();
const router = useRouter();

const risk = ref('all');
/** The one product somebody came for, from a request about it. It need not be on the watch list. */
const only = computed(() => (/^\d+$/.test(route.query.product ?? '') ? Number(route.query.product) : null));
const showAll = () => router.replace({ query: { ...route.query, product: undefined } });

const list = useResource((signal) =>
    api.list(
        {
            products: only.value === null ? undefined : [only.value],
            risk: risk.value === 'all' ? undefined : [risk.value],
            currency: filters.currency ?? undefined,
        },
        signal,
    ),
);
/** The one form of the page. The list is read again once it is done. */
const dialog = useDialog(() => list.load());

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

/*
 * Whether a card has to say which company it is about.
 *
 * Every card is keyed by `company_id` AND `product_id` and none of them named the company — so
 * two companies short of the same item produced two cards that looked identical, and a reader
 * recording "ordered" on one of them could not tell which business they had just ordered for.
 *
 * The decision comes from `useCompanyChips` rather than from these rows. Deriving it here, from
 * the companies the current recommendations happen to mention, would make the chip appear and
 * disappear as the risk filter changed the set — and would answer the question differently from
 * every other screen that asks it.
 */
const { showCompanyChips } = useCompanyChips();

/*
 * `ReorderRecommendation::RISKS`, in its order: worst first, and the refusal last rather than
 * first. A tab is offered only where something is in that risk — `by_risk` carries a zero for
 * every class, so filtering on "the key exists" offered a tab for an empty one and hid the tab
 * for the class everything was in.
 */
const RISKS = ['out_of_stock', 'critical', 'at_risk', 'adequate', 'not_assessable'];

/** How many there are of each, kept while another list is fetched: the tab somebody pressed stays where it is. */
const counts = ref({});
watch(meta, (now) => { if (now) counts.value = now.by_risk ?? {}; });

const riskOptions = computed(() => {
    const present = RISKS.filter((key) => Number(counts.value[key] ?? 0) > 0);

    return [
        { value: 'all', label: t('reorder.risk.all') },
        ...present.map((key) => ({ value: key, label: t(`reorder.risk.${key}`, {}, key) })),
    ];
});

const RISK_TONE = {
    out_of_stock: 'danger',
    critical: 'danger',
    at_risk: 'warning',
    adequate: 'positive',
    not_assessable: 'neutral',
};

function bilingual(block) {
    if (!block) return null;
    return locale.value === 'ar' ? (block.ar ?? block.en) : block.en;
}

function reason(row) {
    return locale.value === 'ar' ? (row.reason_ar ?? row.reason) : row.reason;
}

onMounted(() => list.load());
// Another list: the last one does not stand under its name while it is fetched.
watch([risk, only, () => filters.currency], () => {
    list.clear();
    list.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('reorder.title')" :subtitle="t('reorder.subtitle')" />

        <p v-if="only !== null" class="only">
            {{ t('reorder.onlyThis') }}
            <UiButton size="sm" variant="ghost" @click="showAll">{{ t('reorder.showAll') }}</UiButton>
        </p>
        <SegmentedTabs v-else-if="riskOptions.length > 1" v-model="risk" :options="riskOptions" :aria-label="t('reorder.riskLabel')" />

        <ResourceState :resource="list">
            <!-- What was asked and what came back, before the list. An empty list means nothing
                 until a reader knows how many products were looked at. -->
            <p v-if="meta" class="ledger">
                <span>{{ t('reorder.asked', { n: meta.products_asked }) }}</span>
                <span>{{ t('reorder.found', { n: meta.recommendations }) }}</span>
                <span v-if="meta.actionable">{{ t('reorder.actionable', { n: meta.actionable }) }}</span>
                <span v-if="meta.horizon">{{ t('reorder.horizon', { n: meta.horizon }) }}</span>
            </p>

            <StateBlock
                v-if="!rows.length"
                state="empty"
                :title="t('reorder.emptyTitle')"
                :body="t('reorder.emptyBody')"
            />

            <ol v-else class="cards">
                <li v-for="row in rows" :key="`${row.company_id}-${row.product_id}`">
                    <UiCard padded>
                        <div class="card__top">
                            <StatusChip :tone="RISK_TONE[row.risk] ?? 'neutral'" :label="t(`reorder.risk.${row.risk}`, {}, row.risk)" />
                            <h3 class="card__name"><bdi>{{ row.product }}</bdi></h3>
                            <CompanyChip v-if="showCompanyChips" :company-id="row.company_id" />
                        </div>

                        <!-- The figure the screen is about, set alone. -->
                        <p class="card__quantity">
                            <span dir="ltr">{{ row.suggested_quantity ?? '—' }}</span>
                            <span v-if="row.suggested_quantity != null" class="card__unit">{{ row.unit }}</span>
                        </p>

                        <p class="card__reason">{{ reason(row) }}</p>

                        <dl class="card__figures">
                            <div class="card__pair">
                                <dt>{{ t('reorder.onHand') }}</dt>
                                <dd dir="ltr">{{ row.on_hand ?? '—' }}</dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('reorder.coverDays') }}</dt>
                                <!-- A cover of zero days and a cover nobody could work out are
                                     different claims. The engine answers 0 for both; only the
                                     first is a figure. -->
                                <dd dir="ltr">{{ row.risk === 'not_assessable' ? '—' : (row.cover_days ?? '—') }}</dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('reorder.reorderPoint') }}</dt>
                                <dd dir="ltr">{{ row.reorder_point ?? '—' }}</dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('reorder.depletes') }}</dt>
                                <dd dir="ltr">{{ row.depletion_date ? formatDate(row.depletion_date, locale) : '—' }}</dd>
                            </div>
                            <div v-if="row.estimated_cost" class="card__pair">
                                <dt>{{ t('reorder.estimatedCost') }}</dt>
                                <dd><MoneyText :value="row.estimated_cost" :currency="row.cost_currency" /></dd>
                            </div>
                        </dl>

                        <ul v-if="row.warnings?.length" class="card__warnings">
                            <li v-for="(warning, index) in row.warnings" :key="index">{{ bilingual(warning) }}</li>
                        </ul>

                        <BuyingDecision
                            :row="row"
                            :may-decide="meta?.can_decide === true"
                            :takes-two="meta?.needs_somebody_else === true"
                            :dialog="dialog"
                            @changed="list.load()"
                        />
                    </UiCard>
                </li>
            </ol>

            <!-- Where the default list comes from, and the budget caveat the engine publishes. -->
            <UiCard v-if="meta" :title="t('reorder.limitationsTitle')" padded>
                <p class="definition">{{ t('reorder.watchListNote') }}</p>
                <p class="definition">
                    {{ locale === 'ar' ? meta.budgets_are_not_enforced_ar : meta.budgets_are_not_enforced }}
                </p>
                <p class="definition">{{ t('reorder.neverOrders') }}</p>
                <!--
                    What "on hand" on every card above is. The engine reads the same quants the
                    stock screens do, and the owner's note of this round was that the inventory
                    screen's figure does not say which of three quantities it is. This card is
                    where this screen's caveats already live, so the definitions go here rather
                    than under each of twenty cards.
                -->
                <MetricNotes
                    :metrics="['stock_quantity', 'reserved_quantity', 'available_quantity']"
                    :summary="t('stock.whatTheseMean')"
                />
            </UiCard>
        </ResourceState>

        <LegalDialog :dialog="dialog" />
    </PageBody>
</template>

<style scoped>
.only {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-1) var(--space-3);
    margin: 0;
    font-size: var(--type-1);
    color: var(--text-muted);
}

.ledger {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin: var(--space-3) 0 var(--space-4);
    font-size: var(--type-1);
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.cards {
    list-style: none;
    margin: 0 0 var(--space-4);
    padding: 0;
    display: grid;
    gap: var(--space-3);
}

.card__top {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}

.card__name {
    margin: 0;
    font-size: var(--type-2);
    font-weight: 500;
}

.card__quantity {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    margin: var(--space-2) 0 0;
    font-size: var(--type-5);
    font-weight: 500;
    line-height: var(--leading-tight);
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.card__unit {
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}

.card__reason {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.card__figures {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
    gap: var(--space-2) var(--space-4);
    margin: var(--space-3) 0 0;
}

.card__pair dt {
    font-size: var(--type-0);
    color: var(--text-muted);
}

.card__pair dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-2);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.card__warnings {
    list-style: none;
    margin: var(--space-3) 0 0;
    padding: 0;
    display: grid;
    gap: var(--space-1);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--warning-text);
}

.definition {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
</style>
