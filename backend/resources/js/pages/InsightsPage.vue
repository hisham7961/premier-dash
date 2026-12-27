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
import FirstFew from '../components/FirstFew.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import { decisions as decisionsApi, insights as insightsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useUiStore } from '../stores/ui.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';
import { formatDate } from '../lib/format.js';
import DirectionMark from '../components/ui/DirectionMark.vue';

const { t, tn, locale, direction } = useI18n();
const filters = useFilterStore();
const router = useRouter();
const auth = useAuthStore();

// What a link names is what the page shows, its days and its books: when it opens, and when it stands already.
const follow = ({ query }) => filters.follow(query, auth.companies, auth.can('reports.view_combined'));
follow(useRoute());
onBeforeRouteUpdate(follow);
const ui = useUiStore();

const filterOpen = ref(false);
const openMethod = ref(null);

/*
 * §39's three decisions. A dismissal hides the finding from the default list, so the list can
 * be asked to show them again — otherwise an owner has no way back to what they have been
 * hiding from themselves, and the server offers the parameter for exactly that reason.
 */
const includeDismissed = ref(false);
const deciding = ref(null);

const { data, state, load } = useResource((signal) =>
    insightsApi.list(
        {
            ...filters.query,
            currency: filters.currency ?? undefined,
            include_dismissed: includeDismissed.value ? 1 : undefined,
        },
        signal,
    ),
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
 * — 'unusually_low', which is not a word in either dictionary and would print as itself. So are
 * the names of how a figure was worked out, 'records_only' among them, which the method says in a
 * sentence. They stay in the payload for an export or an API reader, which is what they are for.
 */
const PLUMBING = ['customer_id', 'metric', 'grain', 'sort', 'view', 'direction', 'basis', 'scenario', 'chain', 'spread_basis'];

function shown(figures) {
    return Object.entries(figures ?? {}).filter(
        ([key, value]) => value !== null && typeof value !== 'object' && !PLUMBING.includes(key),
    );
}

/** A day is written as every other day of the page is, a severity in its word, and whatever else came stands as it came. */
const written = (value) => (/^\d{4}-\d{2}-\d{2}$/.test(value) ? formatDate(value, locale.value) : t(`quality.severity.${value}`, {}, value));

const opens = useOpenable();
/** Drill down to exactly the view the figures came from, period and all. */
function look(where) {
    if (!opens(where?.route)) return;
    router.push({ path: where.route, query: { ...filters.query, ...(where.query ?? {}) } });
}

/** Open the report this finding came out of, with the query the detector used. */
function openReport(report) {
    if (!report?.id) return;
    router.push({ path: '/reports', query: { report: report.id, ...(report.query ?? {}) } });
}

/*
 * File a decision about one finding — §39.
 *
 * The identity goes to the server as its parts: kind, subject, period and companies. The
 * server hashes them itself and refuses a kind no detector produces or a company outside the
 * resolved scope, so the client cannot file a decision against something it was never shown.
 *
 * A follow-up asks for a date. Declining the prompt files it without one, which is a
 * follow-up with no due date rather than a cancelled decision — `DecisionBook` sorts those
 * after the dated ones rather than treating them as overdue.
 */
async function decide(item, nextState) {
    const already = item.decision?.state === nextState;
    deciding.value = `${item.kind}-${item.subject ?? ''}-${nextState}`;

    try {
        if (already) {
            // The same button again withdraws the decision. `undo` needs the stored row's id,
            // which the list does not carry, so the workspace is asked for it.
            const workspace = await decisionsApi.list({});
            const row = (workspace?.data ?? []).find(
                (candidate) => candidate.fingerprint === item.fingerprint,
            );

            if (row) await decisionsApi.undo(row.id);
            ui.toast(t('insights.decision.withdrawn'), 'info');
        } else {
            let followUp;
            if (nextState === 'follow_up') {
                const answer = window.prompt(t('insights.decision.whenPrompt'), '');
                followUp = /^\d{4}-\d{2}-\d{2}$/.test((answer ?? '').trim()) ? answer.trim() : undefined;
            }

            await decisionsApi.record({
                kind: item.kind,
                subject: item.subject ?? undefined,
                state: nextState,
                period_start: item.period?.start,
                period_end: item.period?.end,
                companies: (item.companies ?? []).map((company) => company.id),
                follow_up_on: followUp,
            });
            ui.toast(t(`insights.decision.filed.${nextState}`), 'success');
        }

        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        deciding.value = null;
    }
}

const dismissedCount = computed(() => Number(meta.value?.dismissed ?? 0));

onMounted(load);
watch(() => filters.analyticsQuery, load, { deep: true });
watch(includeDismissed, load);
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
                <button
                    v-if="dismissedCount || includeDismissed"
                    type="button"
                    class="ledger__toggle"
                    @click="includeDismissed = !includeDismissed"
                >
                    {{ includeDismissed
                        ? t('insights.hideDismissed')
                        : tn('insights.showDismissed', dismissedCount, { n: dismissedCount }) }}
                </button>
            </p>

            <StateBlock
                v-if="quiet"
                state="empty"
                :title="unavailable.length ? t('insights.quietPartialTitle') : t('insights.quietTitle')"
                :body="tn('insights.quietBody', completed, { n: completed })"
            />

            <FirstFew v-if="items.length" v-slot="{ rows: shownItems }" :rows="items" :most="6">
            <ol class="findings">
                <li v-for="(item, index) in shownItems" :key="item.kind + index" class="finding">
                    <UiCard padded>
                        <div class="finding__top">
                            <StatusChip :tone="tone[item.severity]" :label="t(`insights.severity.${item.severity}`)" />
                            <span class="finding__kind">{{ label(item.kind) }}</span>
                        </div>

                        <h3 class="finding__title">
                            <span class="finding__arrow" :class="`finding__arrow--${item.direction}`" aria-hidden="true">
                                <DirectionMark :direction="item.direction" />
                            </span>
                            {{ prose(item.title) }}
                        </h3>

                        <p class="finding__body">{{ prose(item.body) }}</p>

                        <dl v-if="shown(item.figures).length" class="figures">
                            <div v-for="[key, value] in shown(item.figures)" :key="key" class="figures__pair">
                                <dt>{{ t(`insights.figure.${key}`, {}, key) }}</dt>
                                <dd dir="auto">{{ written(value) }}</dd>
                            </div>
                        </dl>

                        <!-- §39's "possible management action": a next step, never a cause.
                             Written by the detector that measured the thing. -->
                        <p v-if="item.action" class="finding__action">
                            <span class="finding__action-label">{{ t('insights.action') }}</span>
                            {{ prose(item.action) }}
                        </p>

                        <!-- §39's "data quality limitations", from the detector that knows
                             them. An empty list means it claims none, so nothing prints. -->
                        <ul v-if="item.limitations?.length" class="limits">
                            <li v-for="(said, i) in item.limitations" :key="i">{{ prose(said) }}</li>
                        </ul>

                        <div class="finding__actions">
                            <UiButton v-if="opens(item.where?.route)" variant="ghost" size="sm" @click="look(item.where)">
                                {{ t('insights.look') }}
                            </UiButton>
                            <UiButton v-if="item.report && opens('/reports')" variant="ghost" size="sm" @click="openReport(item.report)">
                                {{ item.report.label }}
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

                        <!-- §39's dismiss, save and follow-up. Separated from the reading
                             actions above by a rule: those open something, these record what
                             the owner decided. A pressed decision says so and pressing it
                             again withdraws it. -->
                        <div class="decide">
                            <UiButton
                                v-for="choice in ['saved', 'follow_up', 'dismissed']"
                                :key="choice"
                                size="sm"
                                :variant="item.decision?.state === choice ? 'primary' : 'ghost'"
                                :loading="deciding === `${item.kind}-${item.subject ?? ''}-${choice}`"
                                @click="decide(item, choice)"
                            >
                                {{ t(`insights.decision.${choice}`) }}
                            </UiButton>

                            <span v-if="item.decision" class="decide__state facts-line">
                                <span>{{ t(`insights.decision.is.${item.decision.state}`) }}</span>
                                <span v-if="item.decision.follow_up_on">{{ formatDate(item.decision.follow_up_on, locale) }}</span>
                            </span>
                        </div>
                    </UiCard>
                </li>
            </ol>
            </FirstFew>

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
    gap: var(--space-1) var(--space-4);
    margin: 0 0 var(--space-4);
    color: var(--text-muted);
    font-size: var(--type-1);
    font-variant-numeric: tabular-nums;
}

.ledger__part--urgent {
    color: var(--danger-text);
    font-weight: 500;
}

.ledger__toggle {
    background: none;
    border: 0;
    padding: 0;
    color: var(--brand-ink);
    font: inherit;
    cursor: pointer;
    text-decoration: underline;
}

.finding__action {
    margin-block: var(--space-2) 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--brand-300);
    line-height: var(--leading-body);
}
.finding__action-label {
    color: var(--text-muted);
    font-size: var(--type-0);
    display: block;
}

.limits {
    margin-block: var(--space-2) 0;
    padding-inline-start: var(--space-4);
    color: var(--text-subtle);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}

.decide {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-2);
    margin-block-start: var(--space-2);
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
}
.decide__state {
    color: var(--text-muted);
    font-size: var(--type-0);
}

.findings {
    list-style: none;
    margin: 0 0 var(--space-5);
    padding: 0;
    display: grid;
    gap: var(--space-3);
}

.finding__top {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin-bottom: var(--space-2);
}

.finding__kind {
    color: var(--text-muted);
    font-size: var(--type-0);
}

.finding__title {
    margin: 0 0 var(--space-2);
    font-size: var(--type-3);
    line-height: var(--leading-head);
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
}

.finding__arrow {
    font-size: var(--type-0);
}

.finding__arrow--up {
    color: var(--positive-text);
}

.finding__arrow--down {
    color: var(--danger-text);
}

.finding__body {
    margin: 0 0 var(--space-3);
    color: var(--text-muted);
    line-height: var(--leading-body);
    font-variant-numeric: tabular-nums;
}

.figures {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-5);
    margin: 0 0 var(--space-3);
    padding: var(--space-3) 0 0;
    border-top: 1px solid var(--border);
}

.figures__pair {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}

.figures dt {
    font-size: var(--type-0);
    color: var(--text-muted);
}

.figures dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}

.finding__actions {
    display: flex;
    gap: var(--space-1);
}

.method {
    margin: var(--space-2) 0 0;
    padding: var(--space-3) var(--space-3);
    border-inline-start: 2px solid var(--border);
    color: var(--text-muted);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}

.gaps {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}

.gaps__item {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    font-size: var(--type-1);
}

.gaps__item strong {
    font-weight: 500;
}

.gaps__item span {
    color: var(--text-muted);
}

.gaps__item--muted strong {
    color: var(--text-muted);
    font-weight: 500;
}
</style>
