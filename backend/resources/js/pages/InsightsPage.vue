<script setup>
/*
 * The Insights Centre — ما يستحق الانتباه.
 *
 * Everything here was computed on the server by a detector, from figures the metric registry
 * measured. No model wrote any of it, which is why each card can show the arithmetic: the
 * figures it was built from, and the method that decided it was worth saying.
 *
 * The screen's hardest job is the empty state. An empty list reads as "all is well", so this
 * page never shows one on its own: it says how many checks ran, lists the ones that could not,
 * and names the ones this reader's permissions do not open. "Nothing found" and "we did not
 * look" are different sentences and both are written here.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import { insights as insightsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';

const { t, tn, locale, direction } = useI18n();
const filters = useFilterStore();
const router = useRouter();

const filterOpen = ref(false);
const openMethod = ref(null);

const { data, state, load } = useResource((signal) =>
    insightsApi.list({ ...filters.query, currency: filters.currency ?? undefined }, signal),
);

const items = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);
const counts = computed(() => meta.value?.counts ?? { urgent: 0, notable: 0, informational: 0 });

/** Checks that ran and found nothing is the reassuring case; it needs saying out loud. */
const ran = computed(() => meta.value?.ran?.length ?? 0);

/** Checks that could not run, as [key, reason] pairs. */
const unavailable = computed(() => Object.entries(meta.value?.unavailable ?? {}));

const withheld = computed(() => meta.value?.withheld ?? []);

/*
 * Checks that ran to completion: the ones entitled to speak for the period. A check listed
 * in `unavailable` started and could not finish, so it proves nothing either way.
 */
const completed = computed(() => Math.max(ran.value - unavailable.value.length, 0));

/*
 * Nothing found is a finding, and it is said whenever anything finished — not only when
 * everything did. Suppressing it in the mixed case left the screen silent about the four
 * checks that came back clean and loud about the two that could not run, which reads as a
 * failure when it is mostly reassurance.
 */
const quiet = computed(() => items.value.length === 0 && completed.value > 0);

const tone = {
    urgent: 'danger',
    notable: 'warning',
    informational: 'info',
};

function arrow(direction) {
    if (direction === 'up') return '▲';
    if (direction === 'down') return '▼';
    return '•';
}

function label(kind) {
    return t(`insights.kind.${kind}`, {}, kind);
}

/*
 * A sentence the server composed, with its figures fenced off.
 *
 * The detectors isolate the money they write and do not isolate the percentages, so in
 * Arabic "من 40.8%" is painted "من %40.8" — the sign at the wrong end of the number, in a
 * card whose own figure row, which has `dir="ltr"`, shows the same value the right way
 * round. This puts the same U+2066/U+2069 pair the server uses around whatever arrived
 * without one; a figure that already has it is left exactly as it came.
 *
 * Only in a right-to-left layout, which is the only place the reordering happens. In
 * English the characters would be invisible to the eye and present in anything a reader
 * copies out of the page, which is a cost with nothing bought by it.
 */
function prose(text) {
    return direction.value === 'rtl' ? isolateFigures(text) : text;
}

/*
 * Figures carry the identifiers a drilldown needs, and one value the card already says in
 * prose, as well as the numbers a reader reads. Neither belongs in this list of rows: the
 * identifiers belong in the link, and `direction` is the enum behind the title and the arrow
 * — 'unusually_low', which is not a word in either dictionary and would print as itself. It
 * stays in the payload for an export or an API reader, which is what it was added for.
 */
const PLUMBING = ['customer_id', 'metric', 'grain', 'sort', 'view', 'direction'];

function shown(figures) {
    return Object.entries(figures ?? {}).filter(
        ([key, value]) => value !== null && typeof value !== 'object' && !PLUMBING.includes(key),
    );
}

/** Drill down to exactly the view the figures came from, period and all. */
function look(where) {
    if (!where?.route) return;
    router.push({ path: where.route, query: { ...filters.query, ...(where.query ?? {}) } });
}

onMounted(load);
watch(() => filters.analyticsQuery, load, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('insights.title')"
            :subtitle="t('insights.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        />

        <!-- StateBlock writes its own title and body from `state`, which is how every other
             page spells this. It renders no default slot, so the override that used to sit
             here asked for a phrase no dictionary holds and then threw it away. -->
        <StateBlock v-if="state !== 'ready'" :state="state" :retryable="true" :rows="4" @retry="load" />

        <template v-else>
            <!-- What was looked at. Said before the findings, because it is the frame they sit in. -->
            <p class="ledger">
                <span class="ledger__part">{{ tn('insights.ranChecks', ran, { n: ran }) }}</span>
                <span v-if="counts.urgent" class="ledger__part ledger__part--urgent">
                    {{ tn('insights.urgentCount', counts.urgent, { n: counts.urgent }) }}
                </span>
                <span v-if="counts.notable" class="ledger__part">
                    {{ tn('insights.notableCount', counts.notable, { n: counts.notable }) }}
                </span>
            </p>

            <StateBlock
                v-if="quiet"
                state="empty"
                :title="unavailable.length ? t('insights.quietPartialTitle') : t('insights.quietTitle')"
                :body="tn('insights.quietBody', completed, { n: completed })"
            />

            <ol v-if="items.length" class="findings">
                <li v-for="(item, index) in items" :key="item.kind + index" class="finding">
                    <UiCard padded>
                        <div class="finding__top">
                            <StatusChip :tone="tone[item.severity]" :label="t(`insights.severity.${item.severity}`)" />
                            <span class="finding__kind">{{ label(item.kind) }}</span>
                        </div>

                        <h3 class="finding__title">
                            <span class="finding__arrow" :class="`finding__arrow--${item.direction}`" aria-hidden="true">
                                {{ arrow(item.direction) }}
                            </span>
                            {{ prose(item.title) }}
                        </h3>

                        <p class="finding__body">{{ prose(item.body) }}</p>

                        <dl v-if="shown(item.figures).length" class="figures">
                            <div v-for="[key, value] in shown(item.figures)" :key="key" class="figures__pair">
                                <dt>{{ t(`insights.figure.${key}`, {}, key) }}</dt>
                                <dd dir="ltr">{{ value }}</dd>
                            </div>
                        </dl>

                        <div class="finding__actions">
                            <UiButton v-if="item.where" variant="ghost" size="sm" @click="look(item.where)">
                                {{ t('insights.look') }}
                            </UiButton>
                            <UiButton
                                v-if="item.method"
                                variant="ghost"
                                size="sm"
                                @click="openMethod = openMethod === item.kind ? null : item.kind"
                            >
                                {{ t('insights.how') }}
                            </UiButton>
                        </div>

                        <p v-if="openMethod === item.kind" class="method">{{ prose(item.method) }}</p>
                    </UiCard>
                </li>
            </ol>

            <!-- What could not be checked. Never folded away: its absence is what makes an
                 empty list read as reassurance. -->
            <UiCard v-if="unavailable.length || withheld.length" :title="t('insights.notCheckedTitle')" padded>
                <ul class="gaps">
                    <li v-for="[kind, why] in unavailable" :key="kind" class="gaps__item">
                        <strong>{{ label(kind) }}</strong>
                        <span>{{ prose(locale === 'ar' ? why.said.ar : why.said.en) }}</span>
                    </li>
                    <li v-for="kind in withheld" :key="`w-${kind}`" class="gaps__item gaps__item--muted">
                        <strong>{{ label(kind) }}</strong>
                        <span>{{ t('insights.notPermitted') }}</span>
                    </li>
                </ul>
            </UiCard>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.ledger {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1rem;
    margin: 0 0 1rem;
    color: var(--text-muted);
    font-size: 0.875rem;
    font-variant-numeric: tabular-nums;
}

.ledger__part--urgent {
    color: var(--danger-text);
    font-weight: 600;
}

.findings {
    list-style: none;
    margin: 0 0 1.5rem;
    padding: 0;
    display: grid;
    gap: 0.75rem;
}

.finding__top {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
}

.finding__kind {
    color: var(--text-muted);
    font-size: 0.75rem;
}

.finding__title {
    margin: 0 0 0.375rem;
    font-size: 1.0625rem;
    line-height: 1.45;
    display: flex;
    align-items: baseline;
    gap: 0.5rem;
}

.finding__arrow {
    font-size: 0.75rem;
}

.finding__arrow--up {
    color: var(--positive-text);
}

.finding__arrow--down {
    color: var(--danger-text);
}

.finding__body {
    margin: 0 0 0.75rem;
    color: var(--text-muted);
    line-height: 1.6;
    font-variant-numeric: tabular-nums;
}

.figures {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1.5rem;
    margin: 0 0 0.75rem;
    padding: 0.625rem 0 0;
    border-top: 1px solid var(--border);
}

.figures__pair {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.figures dt {
    font-size: 0.6875rem;
    color: var(--text-muted);
}

.figures dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.finding__actions {
    display: flex;
    gap: 0.25rem;
}

.method {
    margin: 0.625rem 0 0;
    padding: 0.625rem 0.75rem;
    border-inline-start: 2px solid var(--border);
    color: var(--text-muted);
    font-size: 0.8125rem;
    line-height: 1.6;
}

.gaps {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 0.625rem;
}

.gaps__item {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    font-size: 0.875rem;
}

.gaps__item strong {
    font-weight: 600;
}

.gaps__item span {
    color: var(--text-muted);
}

.gaps__item--muted strong {
    color: var(--text-muted);
    font-weight: 500;
}
</style>
