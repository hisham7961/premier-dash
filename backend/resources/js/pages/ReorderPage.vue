<script setup>
/*
 * Reorder suggestions (T3 register, worked through).
 *
 * **The question.** Of everything running down, what is worth ordering now — and what did I decide about it?
 *
 * **What leads.** How many suggestions there are, and on the signal how many are worth ordering now. Both are the
 * server's own counts (`meta.recommendations`, `meta.actionable`), and the signal one is a filter the endpoint
 * already takes (`actionable_only`), so pressing it narrows the list rather than only colouring it.
 *
 * **What moves.** Twenty cards of identical shape, each carrying a chip, a figure, a reason, five labelled pairs,
 * its warnings and a form, become lines: the product, the quantity suggested, and under them what is not ordinary —
 * the risk where it is not the usual one, the day it runs out, which company it is for. The one chosen is read in
 * full beside the list, where the figures, the warnings and the decision stand with room around them. A reader who
 * used to scroll past nineteen forms to reach the twentieth now sees nineteen lines.
 *
 * The risk word is said once under the count where the rows agree on it, and printed on a row only where that row
 * is not the usual one (`lib/sameForAll`). The three paragraphs at the foot keep every word; they stand under one
 * mark, because they are the same for every suggestion and they are not the answer to the page's question.
 *
 * §58: *"Never automatically create purchase orders."* Nothing on this screen writes to Odoo and nothing here can.
 * What it does is record what somebody decided against the recommendation they were looking at
 * (`BuyingDecision.vue`), and ask a second person where the business wants two.
 *
 * The default list is the configured low-stock watch list, and its limitation is on the screen: a product nobody set
 * a threshold for never appears, which is exactly the thing §34 argues a computed reorder point should replace.
 * Saying so is the difference between an empty list that means "nothing to order" and one that means "nobody has
 * told us what to watch".
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BuyingDecision from '../components/planning/BuyingDecision.vue';
import CompanyChip from '../components/CompanyChip.vue';
import FigureText from '../components/ui/FigureText.vue';
import LegalDialog from '../components/legal/LegalDialog.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import Piece from '../components/layout/Piece.vue';
import RecordFacts from '../components/records/RecordFacts.vue';
import Register from '../components/layout/Register.vue';
import ReorderLimits from '../components/planning/ReorderLimits.vue';
import ResourceState from '../components/ResourceState.vue';
import RowLine from '../components/layout/RowLine.vue';
import Slabs from '../components/records/Slabs.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import { reorder as api } from '../api/endpoints.js';
import { theUsual } from '../lib/sameForAll.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useDialog } from '../composables/useDialog.js';
import { useFilterStore } from '../stores/filters.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useI18n } from '../i18n/index.js';
import { useResource } from '../composables/useResource.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { formatDate, formatNumber, quantityDecimals } from '../lib/format.js';
import { isolate } from '../components/figureText.js';

const { t, tn, locale } = useI18n();
/* What this business calls a product — V3 §15 — so the register's rows are headed as the catalogue's are. */
const terminology = useTerminologyStore();
terminology.load();
const filters = useFilterStore();
const route = useRoute();
const router = useRouter();

/*
 * `ReorderRecommendation::RISKS`, in its order: worst first, and the refusal last rather than first. A lens is
 * offered only where something is in that risk — `by_risk` carries a zero for every class, so narrowing on "the key
 * exists" offered a lens for an empty one and hid the lens for the class everything was in.
 */
const RISKS = ['out_of_stock', 'critical', 'at_risk', 'adequate', 'not_assessable'];

/* The narrowing in hand: `all`, `actionable`, or one of the risks. Each is a filter the endpoint already takes. */
const on = ref('all');
const isNarrow = useNarrow();
const chosen = ref(null);

/** The one product somebody came for, from a request about it. It need not be on the watch list. */
const only = computed(() => (/^\d+$/.test(route.query.product ?? '') ? Number(route.query.product) : null));
const showAll = () => router.replace({ query: { ...route.query, product: undefined } });

const list = useResource((signal) =>
    api.list(
        {
            products: only.value === null ? undefined : [only.value],
            risk: RISKS.includes(on.value) ? [on.value] : undefined,
            actionable_only: on.value === 'actionable' ? 1 : undefined,
            currency: filters.currency ?? undefined,
        },
        signal,
    ),
);
/** The one form of the page. The list is read again once it is done. */
const dialog = useDialog(() => list.load());

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const keyOf = (row) => `${row.company_id}-${row.product_id}`;

/*
 * Whether a row has to say which company it is about.
 *
 * Every row is keyed by `company_id` AND `product_id` and none of them named the company — so two companies short of
 * the same item produced two lines that looked identical, and a reader recording "ordered" on one of them could not
 * tell which business they had just ordered for.
 *
 * The decision comes from `useCompanyChips` rather than from these rows. Deriving it here, from the companies the
 * current recommendations happen to mention, would make the chip appear and disappear as the lens changed the set —
 * and would answer the question differently from every other screen that asks it.
 */
const { showCompanyChips } = useCompanyChips();

/** How many there are of each, kept while another list is fetched: the lens somebody pressed stays where it is. */
const counts = ref({});
watch(meta, (now) => { if (now) counts.value = now.by_risk ?? {}; });

const riskWord = (key) => t(`reorder.risk.${key}`, {}, key);
const lenses = computed(() => [
    { key: 'all', label: t('reorder.risk.all'), held: null },
    ...RISKS.filter((key) => Number(counts.value[key] ?? 0) > 0).map((key) => ({ key, label: riskWord(key), held: null })),
]);

/*
 * The ordinary risk, which carries no word on a row.
 *
 * `adequate` is ordinary by what it means and not by how often it turns up: a suggestion in that class is one
 * nobody has to do anything about. Counting instead (`theUsual`) would print the word on seven rows of twelve and
 * drop it again at thirteen, and a word printed on row after row hides the row that differs — which on this page is
 * the product about to run out among forty that are not. The counted rule still answers where every row agrees on
 * something else, which is what a reader narrowed to one class sees.
 */
const ORDINARY = 'adequate';
/** How near each is to its end, as a slab for every risk there is one of: pressed, the list is narrowed to it, so the bar does not offer the same again. */
const STANDS = { out_of_stock: ['coral', 'full'], critical: ['coral', 'part'], at_risk: ['amber', 'part'], adequate: ['teal', 'full'], not_assessable: ['azure', 'none'] };
const risks = computed(() => RISKS.filter((key) => Number(counts.value[key] ?? 0) > 0).map((key) => ({ key, name: riskWord(key), held: Number(counts.value[key]), hue: STANDS[key][0], at: STANDS[key][1] })));
const risk = computed({ get: () => (STANDS[on.value] ? on.value : null), set: (key) => { on.value = key ?? 'all'; } });
/** The day it runs out, said as such: beside it stands the day it has to be ordered by. */
const runsOut = (row) => (row.depletion_date ? `${t('reorder.depletes')} ${formatDate(row.depletion_date, locale.value)}` : null);
/** Of what is worth ordering now, the one that runs out first, by name. */
const nearest = computed(() => {
    const [row] = rows.value.filter((one) => one.actionable && one.depletion_date).sort((a, b) => a.depletion_date.localeCompare(b.depletion_date));

    return row ? { name: row.product, note: runsOut(row) } : null;
});
const usual = computed(() => (rows.value.some((row) => row.risk === ORDINARY) ? ORDINARY : theUsual(rows.value.map((row) => row.risk))));
const notes = computed(() => [
    usual.value ? t('enterprise.ground.usualRow', { label: t('reorder.riskLabel'), value: riskWord(usual.value) }) : null,
    meta.value ? tn('reorder.askedShort', meta.value.products_asked) : null,
    meta.value?.horizon ? t('reorder.horizon', { n: meta.value.horizon }) : null,
    t('reorder.watchListNote'),
]);

/** What a row says beyond its name and its figure: its risk, where that is not the usual one. By when it has to be ordered stands beside the day it runs out. */
const standingOf = (row) => [row.risk === usual.value ? null : { word: riskWord(row.risk), hue: STANDS[row.risk]?.[0] ?? 'amber' }].filter(Boolean);

function bilingual(block) {
    if (!block) return null;

    return locale.value === 'ar' ? (block.ar ?? block.en) : block.en;
}

function reason(row) {
    return locale.value === 'ar' ? (row.reason_ar ?? row.reason) : row.reason;
}

/** The day after which it comes too late, which the server works out from the wait and the cover. */
const orderBy = (row) => t('reorder.orderBy', { day: formatDate(row.recommended_order_date, locale.value) });
/** What the suggestion rests on. The cost is there only where one is known. */
const factsOf = (row) => [
    { key: 'onHand', label: t('reorder.onHand'), value: counted(row.on_hand) },
    { key: 'cover', label: t('reorder.coverDays'), value: counted(coverOf(row)) },
    { key: 'point', label: t('reorder.reorderPoint'), value: counted(row.reorder_point) },
    { key: 'depletes', label: t('reorder.depletes'), value: row.depletion_date ? formatDate(row.depletion_date, locale.value) : t('metric.unavailable') },
    ...(row.estimated_cost ? [{ key: 'cost', label: t('reorder.estimatedCost'), value: row.estimated_cost }] : []),
];
const counted = (value) => (value === null || value === undefined ? t('metric.unavailable') : isolate(formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) })));

/* A cover of zero days and a cover nobody could work out are different claims. The engine answers 0 for both. */
const coverOf = (row) => (row.risk === 'not_assessable' ? null : row.cover_days);

onMounted(() => list.load());
// Another list: the last one does not stand under its name while it is fetched.
watch([on, only, () => filters.currency], () => {
    chosen.value = null;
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

        <!-- The kinds are chosen on the drawing of the answer: where that does not come, the way back to all of them stands here. -->
        <p v-if="on !== 'all' && list.blocked.value" class="only">
            <UiButton size="sm" variant="ghost" @click="on = 'all'">{{ t('reorder.showAll') }}</UiButton>
        </p>

        <ResourceState :resource="list">
            <!-- Nothing is asked for: that is the whole answer, and it is one piece. How many were looked at and how far ahead stands under it. -->
            <Piece v-if="on === 'all' && rows.length === 0" class="none">
                <StateBlock state="empty" :title="t('reorder.emptyTitle')" :body="t('reorder.emptyBody')" :retryable="false" />
                <NoteLine :notes="notes" />
                <ReorderLimits v-if="meta" :meta="meta" />
            </Piece>
            <Register
                v-else
                :label="t('reorder.title')"
                :noun="t('reorder.noun')"
                :held="meta?.recommendations ?? rows.length"
                :notes="notes"
                :exception="{ key: 'actionable', label: t('reorder.worthNow'), held: meta?.actionable ?? 0, lens: 'actionable', first: nearest }"
                :lenses="only === null && risks.length > 1 && isNarrow ? lenses : []"
                :drawn="risks.length > 1 && only === null ? t('reorder.howNear') : null"
                :on="on"
                @lens="on = on === $event ? 'all' : $event"
            >
                <template v-if="risks.length > 1 && only === null" #drawing><Slabs v-model="risk" :label="t('reorder.howNear')" :parts="risks" picks /></template>
                <ListAndReading
                    v-model:chosen="chosen"
                    :items="rows"
                    :label="t('reorder.title')"
                    :key-of="keyOf"
                    :name-of="(row) => row.product"
                >
                    <template #item="{ item }">
                        <RowLine
                            :name="item.product"
                            :name-label="terminology.term('product', t('products.name'))"
                            :when="runsOut(item)"
                            :also="item.recommended_order_date && item.actionable ? orderBy(item) : null"
                            :standing="standingOf(item)"
                            :figure-label="t('reorder.suggested')"
                        >
                            <span class="amount">
                                <FigureText :value="item.suggested_quantity" kind="quantity" />
                                <span v-if="item.suggested_quantity != null" class="amount__unit">{{ item.unit }}</span>
                            </span>
                            <template #under>
                                <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                            </template>
                        </RowLine>
                    </template>

                    <template #nothing>
                        <StateBlock
                            state="empty"
                            :title="on === 'all' ? t('reorder.emptyTitle') : null"
                            :body="on === 'all' ? t('reorder.emptyBody') : t('reorder.nothingHere')"
                            :retryable="false"
                        />
                    </template>

                    <!-- The one being worked through, in full: what it rests on, then the decision. -->
                    <template #reading="{ item }">
                        <Piece hue="amber" class="asks">
                            <h2 class="asks__name"><bdi>{{ item.product }}</bdi></h2>
                            <p class="asks__what">{{ t('reorder.suggested') }}</p>
                            <p class="asks__figure big"><FigureText :value="item.suggested_quantity" kind="quantity" /> <span v-if="item.suggested_quantity != null" class="asks__unit">{{ item.unit }}</span></p>
                            <p v-if="item.recommended_order_date" class="asks__when">{{ orderBy(item) }}</p>
                        </Piece>
                        <Piece class="rests">
                            <p class="asks__why">{{ reason(item) }}</p>
                            <RecordFacts :facts="factsOf(item)">
                                <template #cost><FigureText :value="item.estimated_cost" :currency="item.cost_currency" /></template>
                            </RecordFacts>

                            <ul v-if="item.warnings?.length" class="warnings">
                                <li v-for="(warning, index) in item.warnings" :key="index">{{ bilingual(warning) }}</li>
                            </ul>

                            <BuyingDecision
                                :row="item"
                                :may-decide="meta?.can_decide === true"
                                :takes-two="meta?.needs_somebody_else === true"
                                :dialog="dialog"
                                @changed="list.load()"
                            />
                        </Piece>
                    </template>
                </ListAndReading>

                <template #foot><ReorderLimits v-if="meta" :meta="meta" /></template>
            </Register>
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

/* What is worked with: the quantity and its day on the goods' own block, what it rests on and the decision under it. */
.asks { padding: var(--space-4) var(--space-5) var(--space-5); }
.asks__name { margin: 0 0 var(--space-4); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.asks__what, .asks__when { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.asks__figure { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.asks__unit { font-size: var(--type-2); font-weight: var(--weight-word); }
.rests { margin-block-start: var(--frame-gap); padding: var(--space-4) var(--space-5) var(--space-5); }
.asks__why { margin: 0 0 var(--space-4); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }

/* The figure and the unit it is counted in, kept apart. */
.amount { display: inline-flex; align-items: baseline; gap: var(--space-2); }
.amount__unit { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }

.warnings {
    list-style: none;
    margin: var(--space-4) 0 0;
    padding: 0;
    display: grid;
    gap: var(--space-1);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-2);
}

/* The answer where nothing is asked for: one piece, with what it rests on at its foot. */
.none { display: grid; gap: var(--space-3); padding: var(--space-5); }
</style>
