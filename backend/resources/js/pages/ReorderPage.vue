<script setup>
/*
 * Smart Reorder — V3 §33 and §34.
 *
 * §58: *"Never automatically create purchase orders."* Nothing on this screen writes to Odoo and
 * nothing here can. What it does is record what the owner decided — ordered, deferred, declined —
 * against the recommendation they were looking at, and against the quantity that recommendation
 * suggested at the time. A decision taken against a suggestion of 400 is not evidence about a
 * later suggestion of 900, so the server says when the figure has moved since and this page shows
 * that beside the decision rather than quietly refreshing it.
 *
 * The default list is the configured low-stock watch list, and its limitation is on the screen:
 * a product nobody set a threshold for never appears, which is exactly the thing §34 argues a
 * computed reorder point should replace. Saying so is the difference between an empty list that
 * means "nothing to order" and one that means "nobody has told us what to watch".
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MetricNotes from '../components/MetricNotes.vue';
import { reorder as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { formatDate } from '../lib/format.js';
import { reasonOf } from '../lib/refusals.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const ui = useUiStore();

const risk = ref('all');
const saving = ref(null);

const list = useResource((signal) =>
    api.list(
        {
            risk: risk.value === 'all' ? undefined : risk.value,
            currency: filters.currency ?? undefined,
        },
        signal,
    ),
);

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

const riskOptions = computed(() => {
    const counts = meta.value?.by_risk ?? {};
    const present = RISKS.filter((key) => Number(counts[key] ?? 0) > 0);

    return [
        { value: 'all', label: t('reorder.risk.all') },
        ...present.map((key) => ({ value: key, label: t(`reorder.risk.${key}`, {}, key) })),
    ];
});

/*
 * `ReorderDecision::STATUSES` less `cleared`, which withdraws a decision rather than taking one
 * and so belongs beside the decision it withdraws, not in a row of three buttons.
 */
const DECISIONS = ['approved', 'ordered', 'rejected'];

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

/*
 * Record a decision. The quantity sent is the one the reader is looking at, so a later
 * recommendation cannot be mistaken for the one they acted on.
 */
async function decide(row, decision) {
    saving.value = `${row.company_id}:${row.product_id}:${decision}`;

    try {
        await api.decide({
            company_id: row.company_id,
            product_id: row.product_id,
            decision,
            quantity: row.suggested_quantity?.value ?? row.suggested_quantity,
        });
        ui.toast(t(`reorder.recorded.${decision}`), 'success');
        await list.load();
    } catch (cause) {
        ui.toast(reasonOf(cause, t('reorder.decisionFailed')), 'danger');
    } finally {
        saving.value = null;
    }
}

onMounted(() => list.load());
watch(risk, () => list.load());
watch(() => filters.currency, () => list.load());
</script>

<template>
    <PageBody>
        <PageHeader :title="t('reorder.title')" :subtitle="t('reorder.subtitle')" />

        <SegmentedTabs v-if="riskOptions.length > 1" v-model="risk" :options="riskOptions" :aria-label="t('reorder.riskLabel')" />

        <StateBlock v-if="list.state.value !== 'ready'" :state="list.state.value" :rows="4" @retry="list.load()" />

        <template v-else>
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
                            <h3 class="card__name">{{ row.product }}</h3>
                            <CompanyChip v-if="showCompanyChips" :company-id="row.company_id" />
                        </div>

                        <!-- The figure the screen is about, set alone. -->
                        <p class="card__quantity">
                            <span dir="ltr">{{ row.suggested_quantity?.value ?? row.suggested_quantity ?? '—' }}</span>
                            <span v-if="row.suggested_quantity != null" class="card__unit">{{ row.unit }}</span>
                        </p>

                        <p class="card__reason">{{ reason(row) }}</p>

                        <dl class="card__figures">
                            <div class="card__pair">
                                <dt>{{ t('reorder.onHand') }}</dt>
                                <dd dir="ltr">{{ row.on_hand?.value ?? row.on_hand ?? '—' }}</dd>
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
                                <dd dir="ltr">{{ row.reorder_point?.value ?? row.reorder_point ?? '—' }}</dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('reorder.depletes') }}</dt>
                                <dd dir="ltr">{{ row.depletion_date ? formatDate(row.depletion_date, locale) : '—' }}</dd>
                            </div>
                            <div v-if="row.estimated_cost" class="card__pair">
                                <dt>{{ t('reorder.estimatedCost') }}</dt>
                                <dd><MoneyText :value="row.estimated_cost?.value ?? row.estimated_cost" :currency="row.cost_currency" /></dd>
                            </div>
                        </dl>

                        <ul v-if="row.warnings?.length" class="card__warnings">
                            <li v-for="(warning, index) in row.warnings" :key="index">{{ bilingual(warning) }}</li>
                        </ul>

                        <!-- The decision the owner took, and whether the figure has moved since. -->
                        <p v-if="row.decision" class="card__decision">
                            <StatusChip tone="info" :label="t(`reorder.decision.${row.decision.decision}`, {}, row.decision.decision)" />
                            <span dir="ltr">{{ formatDate(row.decision.decided_on ?? row.decision.created_at, locale) }}</span>
                            <StatusChip v-if="row.decision_moved" tone="warning" :label="t('reorder.movedSince')" />
                        </p>

                        <div class="card__actions">
                            <UiButton
                                v-for="decision in DECISIONS"
                                :key="decision"
                                variant="ghost"
                                size="sm"
                                :disabled="saving === `${row.company_id}:${row.product_id}:${decision}`"
                                @click="decide(row, decision)"
                            >
                                {{ t(`reorder.record.${decision}`) }}
                            </UiButton>
                        </div>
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
        </template>
    </PageBody>
</template>

<style scoped>
.ledger {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1.25rem;
    margin: 0.75rem 0 1rem;
    font-size: 0.875rem;
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.cards {
    list-style: none;
    margin: 0 0 1.25rem;
    padding: 0;
    display: grid;
    gap: 0.75rem;
}

.card__top {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    flex-wrap: wrap;
}

.card__name {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
}

.card__quantity {
    display: flex;
    align-items: baseline;
    gap: 0.375rem;
    margin: 0.625rem 0 0;
    font-size: 2rem;
    font-weight: 650;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.card__unit {
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--text-muted);
}

.card__reason {
    margin: 0.375rem 0 0;
    font-size: 0.875rem;
    line-height: 1.7;
    color: var(--text-muted);
}

.card__figures {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
    gap: 0.625rem 1.25rem;
    margin: 0.875rem 0 0;
}

.card__pair dt {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.card__pair dd {
    margin: 0.125rem 0 0;
    font-size: 0.9375rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.card__warnings {
    list-style: none;
    margin: 0.75rem 0 0;
    padding: 0;
    display: grid;
    gap: 0.25rem;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--warning-text);
}

.card__decision {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    margin: 0.75rem 0 0;
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.card__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
    margin-block-start: 0.75rem;
}

.definition {
    margin: 0.5rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--text-muted);
}
</style>
