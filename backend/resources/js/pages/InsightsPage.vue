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
import { onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import StateBlock from '../components/StateBlock.vue';
import FindingReading from '../components/insights/FindingReading.vue';
import FigureText from '../components/ui/FigureText.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import Orbit from '../components/marks/Orbit.vue';
import PageComing from '../components/layout/PageComing.vue';
import Tile from '../components/layout/Tile.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { decisions as decisionsApi, insights as insightsApi } from '../api/endpoints.js';
import { useInAddress } from '../composables/useInAddress.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useUiStore } from '../stores/ui.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';
import { formatList } from '../lib/format.js';
import { GROUPS, groupOf } from '../lib/findings.js';

const { t, tn, locale, direction } = useI18n();
const filters = useFilterStore();
const router = useRouter();
const route = useRoute();
const auth = useAuthStore();

// What a link names is what the page shows, its days and its books: when it opens, and when it stands already.
const follow = ({ query }) => filters.follow(query, auth.companies, auth.can('reports.view_combined'));
follow(route);
onBeforeRouteUpdate(follow);
const ui = useUiStore();

const filterOpen = ref(false);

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

/* Which finding is read stands in the address, so that a link leads to it and going back closes it. */
const open = useInAddress('open');
const keyOf = (item) => `${item.kind}${item.subject ? `:${item.subject}` : ''}`;

/*
 * Every check that ran, round the count of what they found: the graver the further out. A check that came back clean is on the
 * picture as well, and one that could not be made is hatched, so that neither can be taken for the other.
 */
const STATES = computed(() => [
    { key: 'urgent', name: t('insights.severity.urgent'), hue: 'coral' },
    { key: 'notable', name: t('insights.severity.notable'), hue: 'amber' },
    { key: 'informational', name: t('insights.severity.informational'), hue: 'sky' },
    { key: 'clean', name: t('insights.clean'), hue: 'teal' },
    { key: 'unknown', name: t('insights.notCheckedTitle'), hue: null },
]);
const checks = computed(() => {
    const could = new Set([...unavailable.value.map(([kind]) => kind), ...withheld.value]);
    const kinds = [...new Set([...(meta.value?.ran ?? []), ...could, ...items.value.map(({ kind }) => kind)])];

    return GROUPS.map(({ key }) => ({ key, name: t(`insights.group.${key}`), items: kinds.filter((kind) => groupOf(kind) === key).map((kind) => {
        const found = items.value.filter((item) => item.kind === kind);
        const first = ['urgent', 'notable', 'informational'].map((severity) => found.find((item) => item.severity === severity)).find(Boolean);

        return {
            key: kind, name: label(kind), count: found.length || (could.has(kind) ? null : 0),
            state: first ? first.severity : could.has(kind) ? 'unknown' : 'clean',
            say: first ? prose(first.title) : null,
            to: first ? { path: route.path, query: { ...route.query, open: keyOf(first) } } : null,
        };
    }) })).filter((group) => group.items.length > 0);
});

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
 * A follow-up asks for a date in its place. Left empty it is filed without one, which is a
 * follow-up with no due date rather than a cancelled decision — `DecisionBook` sorts those
 * after the dated ones rather than treating them as overdue.
 */
async function decide(item, nextState, day = null) {
    const already = item.decision?.state === nextState;
    deciding.value = nextState;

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
            await decisionsApi.record({
                kind: item.kind,
                subject: item.subject ?? undefined,
                state: nextState,
                period_start: item.period?.start,
                period_end: item.period?.end,
                companies: (item.companies ?? []).map((company) => company.id),
                follow_up_on: day ?? undefined,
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

/** What was not checked, the reason once with the checks it stopped. */
const untold = computed(() => {
    const said = new Map();
    const add = (kind, why) => said.set(why, [...(said.get(why) ?? []), label(kind)]);
    unavailable.value.forEach(([kind, why]) => add(kind, prose(locale.value === 'ar' ? why.said.ar : why.said.en)));
    withheld.value.forEach((kind) => add(kind, t('insights.notPermitted')));

    return [...said].map(([why, names]) => ({ said: why, names: formatList(names, locale.value) }));
});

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

        <PageComing v-if="state !== 'ready'" :state="state" :rows="[196, 206]" @retry="load" />

        <div v-else class="findings">
        <ListAndReading
            v-model:chosen="open" :items="items" :label="t('insights.title')" :key-of="keyOf"
            :name-of="(item) => prose(item.title)"
        >
            <template #over>
                <Tile rank="lead" class="checks" :title="t('insights.checks')">
                    <template #acts>
                        <UiButton v-if="dismissedCount || includeDismissed" size="sm" :aria-pressed="includeDismissed ? 'true' : 'false'" @click="includeDismissed = !includeDismissed">
                            {{ includeDismissed
                                ? t('insights.hideDismissed')
                                : tn('insights.showDismissed', dismissedCount, { n: dismissedCount }) }}
                        </UiButton>
                    </template>
                    <p class="checks__said">
                        <span>{{ tn('insights.ranChecks', ran, { n: ran }) }}</span>
                        <span v-if="counts.urgent" class="checks__urgent">{{ tn('insights.urgentCount', counts.urgent, { n: counts.urgent }) }}</span>
                        <span v-if="counts.notable">{{ tn('insights.notableCount', counts.notable, { n: counts.notable }) }}</span>
                    </p>
                    <Orbit v-if="checks.length" :groups="checks" :states="STATES" :label="t('insights.checks')" :each="t('insights.eachCheck')" :height="400">
                        <b class="checks__many big"><FigureText :value="items.length" kind="count" /></b>
                        <span class="checks__of">{{ tn('insights.found', items.length) }}</span>
                    </Orbit>
                </Tile>
            </template>

            <template #item="{ item }">
                <span class="row">
                    <UiIcon class="row__mark" :class="`row__mark--${item.severity}`" :name="{ urgent: 'grave', notable: 'watch' }[item.severity] ?? 'info'" :size="20" />
                    <span class="row__is"><b>{{ prose(item.title) }}</b><span>{{ label(item.kind) }}</span></span>
                    <span v-if="item.decision" class="row__state">{{ t(`insights.decision.is.${item.decision.state}`) }}</span>
                </span>
            </template>

            <!-- Nothing found is an answer, and it is said whenever anything finished, with how much did. -->
            <template #nothing>
                <StateBlock
                    v-if="quiet"
                    state="empty"
                    :title="unavailable.length ? t('insights.quietPartialTitle') : t('insights.quietTitle')"
                    :body="tn('insights.quietBody', completed, { n: completed })"
                />
            </template>

            <!-- What could not be checked is never folded away: its absence is what makes an empty list read as reassurance. -->
            <template v-if="unavailable.length || withheld.length" #under>
                <Tile rank="quiet" class="gaps" :title="t('insights.notCheckedTitle')">
                    <ul>
                        <li v-for="one in untold" :key="one.said"><b>{{ one.names }}</b><span>{{ one.said }}</span></li>
                    </ul>
                </Tile>
            </template>

            <template #reading="{ item }">
                <FindingReading
                    :finding="item" :prose="prose" :deciding="deciding"
                    :look="opens(item.where?.route) ? () => look(item.where) : null"
                    :report="item.report && opens('/reports') ? () => openReport(item.report) : null"
                    @decide="(next, day) => decide(item, next, day)"
                />
            </template>
        </ListAndReading>
        </div>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.findings { --both-columns: minmax(0, 7fr) minmax(0, 5fr); }
.checks__said { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.checks__urgent { color: var(--critical); font-weight: var(--weight-name); }
.checks__many { font-size: var(--type-6); }
.checks__of { font-size: var(--type-1); color: var(--text-2); }
.row { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-3); min-block-size: 44px; }
.row__mark { justify-self: center; color: var(--text-3); }
.row__mark--urgent { color: var(--critical); }
.row__mark--notable { color: var(--watch); }
.row__is { display: grid; }
.row__is b { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.row__is span, .row__state { font-size: var(--type-1); color: var(--text-3); }
.gaps ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.gaps li { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.gaps li b { font-weight: var(--weight-name); }
.gaps li span { color: var(--text-2); }
</style>
