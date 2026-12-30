<script setup>
/*
 * The decision workspace — V3 §39.
 *
 * What is stored here is a finding's identity and the owner's own words about it: the detector
 * that found it, what it was about, which period, which companies, and a note. No figures. That
 * is deliberate, and the API's note says it plainly: "A saved finding keeps its identity and not
 * its figures." Opening the Insights Centre measures the period again, so nothing on this screen
 * can be a stale copy of a number — because there is no number on this screen to go stale.
 *
 * A follow-up has a date and is work the owner gave themselves, so the dated ones lead: along the days
 * from today, with the one that comes first on lime, where it is opened or let go. A saved finding is a
 * bookmark and stands in a list of its own, beside the follow-ups.
 * Dismissals are not here at all — they live on the Insights Centre, behind "show dismissed",
 * next to the findings they hide.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import DayLine from '../components/DayLine.vue';
import DecisionRows from '../components/insights/DecisionRows.vue';
import Gripping from '../components/layout/Gripping.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import Piece from '../components/layout/Piece.vue';
import StateBlock from '../components/StateBlock.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { decisions as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { useOpenable } from '../composables/useOpenable.js';
import { formatDate, formatDateTime, formatFacts, formatList, formatNumber } from '../lib/format.js';
import { today as todayHere } from '../lib/legalRisk.js';
import { useAuthStore } from '../stores/auth.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const ui = useUiStore();

const list = useResource((signal) => api.list({}, signal));

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

const followUps = computed(() => rows.value.filter((row) => row.state === 'follow_up'));
const saved = computed(() => rows.value.filter((row) => row.state === 'saved'));

const removing = ref(null);

/* Today, in the reader's own timezone, for deciding whether a due date has passed. */
const today = todayHere();
const isOverdue = (row) => Boolean(row.follow_up_on) && row.follow_up_on < today;

const kindName = (kind) => t(`insights.kind.${kind}`, {}, kind);

/**
 * What the saved finding is about, as a name.
 *
 * A decision is filed against an identity, and for several kinds that identity is a record's id:
 * "Excess stock / 56" names nothing a reader can recognise. The server resolves the ones it can,
 * within the companies the reader still holds, and sends the name beside the id. Where it could
 * not — the record has gone, or the subject was never a record, or the reader no longer holds
 * its company — the companies it is about are said in its place, and never the code: "15", "1:1055:15", "ad_spend/company/1".
 */
const isCode = (subject) => /^\d+(:\d+)*$/.test(String(subject)) || /^\w+\/\w+\/\w*$/.test(String(subject));
const companiesOf = (row) => formatList((row.companies ?? []).map((id) => auth.companies.find((company) => company.id === id)?.name), locale.value) || null;
const subjectOf = (row) => {
    if (row.subject_name || !row.subject) return row.subject_name ?? null;
    if (/^\d{4}-\d{2}-\d{2}/.test(row.subject)) return formatDate(row.subject.slice(0, 10), locale.value);

    return isCode(row.subject) ? companiesOf(row) : row.subject;
};

/*
 * Back to the finding. The Insights Centre measures the period again when it opens, so the
 * stored period goes in the query: a decision taken about October is reopened against October
 * and not against whatever the filter happens to say.
 */
function reopen(row) {
    router.push({
        path: '/insights',
        query: { range: 'custom', start: row.period?.start, end: row.period?.end },
    });
}

async function forget(row) {
    removing.value = row.id;
    try {
        await api.undo(row.id);
        ui.toast(t('decisions.removed'), 'info');
        await list.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        removing.value = null;
    }
}

const opens = useOpenable();
/** Whole days from today to the day somebody set, neither with a clock. */
const daysTo = (on) => Math.round((Date.parse(`${on}T00:00:00Z`) - Date.parse(`${today}T00:00:00Z`)) / 86_400_000);
const away = (days) => {
    if (days === 0) return t('legal.frame.dueToday');
    const n = Math.abs(days);

    return tn(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', n, { n: formatNumber(n, { locale: locale.value }) });
};
const nameOf = (row) => formatFacts([kindName(row.kind), subjectOf(row)], locale.value);

/** The dated ones along their days, and the first of them by itself. The server sends them soonest first. */
const dated = computed(() => followUps.value.filter((row) => row.follow_up_on));
const first = computed(() => dated.value[0] ?? null);
/** How many stand on no day, and so are not on the line. */
const undated = computed(() => followUps.value.length - dated.value.length);
const line = computed(() => dated.value.map((row) => ({ key: String(row.id), name: nameOf(row), days: daysTo(row.follow_up_on) })));
const near = ref(null);
/** What a row of a list needs to know, whichever list it is in. */
const ways = computed(() => ({ kindName, subjectOf, isOverdue, removing: removing.value }));

/** Every list says its own name and count; what is on lime is not said a second time under it. */
const lists = computed(() => [
    { key: 'follow_up', title: t(first.value ? 'decisions.others' : 'decisions.followUp'), icon: 'calendar', tint: 'violet', rows: followUps.value.filter((row) => row !== first.value) },
    { key: 'saved', title: t('decisions.saved'), icon: 'decisions', tint: 'amber', rows: saved.value },
].filter(({ rows: held }) => held.length > 0));
/** Beside the days stands the last of the lists, and what is left has the width of the page. */
const beside = computed(() => (first.value ? lists.value.at(-1) ?? null : null));
const under = computed(() => lists.value.filter((one) => one !== beside.value));

onMounted(list.load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('decisions.title')" :subtitle="t('decisions.subtitle')" />

        <StateBlock v-if="list.state.value !== 'ready'" :state="list.state.value" :rows="4" @retry="list.load()" />

        <template v-else>
            <StateBlock v-if="!rows.length" state="empty" :title="t('decisions.emptyTitle')" :body="t('decisions.emptyBody')">
                <UiButton v-if="opens('/insights')" variant="primary" to="/insights">{{ t('insights.title') }}</UiButton>
            </StateBlock>

            <template v-else>
                <Gripping v-if="first" form="step" :rows="[96, 196]">
                    <template #lead="{ grips }">
                        <Tile rank="lead" :wide="12" :grips="grips" :title="t('decisions.followUp')">
                            <p class="many big">{{ formatNumber(followUps.length, { locale }) }}<small v-if="undated" class="many__none">{{ tn('decisions.undated', undated, { n: formatNumber(undated, { locale }) }) }}</small></p>
                            <DayLine v-model:near="near" class="days" :items="line" :label="t('decisions.followUp')" :today="t('range.today')" :write="away" :height="200" />
                        </Tile>
                    </template>
                    <template #beside="{ grips }">
                        <Piece as="article" class="first on-signal" hue="lime" :grips="grips" :aria-label="nameOf(first)" @pointerenter="near = String(first.id)" @pointerleave="near = null">
                            <div class="first__top">
                                <p class="first__when"><UiIcon :name="isOverdue(first) ? 'grave' : 'calendar'" :size="16" /><b>{{ isOverdue(first) ? t('decisions.overdue', { on: formatDate(first.follow_up_on, locale) }) : t('decisions.due', { on: formatDate(first.follow_up_on, locale) }) }}</b></p>
                                <h2 class="first__name">{{ kindName(first.kind) }}</h2>
                            </div>
                            <div class="first__under">
                                <p v-if="subjectOf(first)" class="first__whose"><bdi>{{ subjectOf(first) }}</bdi></p>
                                <p class="first__days"><bdi>{{ formatDate(first.period?.start, locale) }} – {{ formatDate(first.period?.end, locale) }}</bdi></p>
                                <p v-if="first.note" class="first__note"><bdi>{{ first.note }}</bdi></p>
                                <div class="first__acts">
                                    <UiButton variant="primary" @click="reopen(first)">{{ t('decisions.reopen') }}</UiButton>
                                    <UiButton :loading="removing === first.id" @click="forget(first)">{{ t('decisions.forget') }}</UiButton>
                                    <span class="first__filed">{{ t('decisions.filed', { on: formatDateTime(first.decided_at, locale) }) }}</span>
                                </div>
                            </div>
                        </Piece>
                    </template>
                    <template v-if="beside" #default><DecisionRows :list="beside" :wide="12" v-bind="ways" @reopen="reopen" @forget="forget" /></template>
                </Gripping>

                <TileGrid v-if="under.length">
                    <DecisionRows v-for="one in under" :key="one.key" :list="one" :wide="under.length > 1 ? 6 : 12" v-bind="ways" @reopen="reopen" @forget="forget" />
                </TileGrid>
            </template>

            <!-- Why there are no figures here, said once at the foot. -->
            <NoteLine v-if="meta?.note" class="why" :notes="[locale === 'ar' ? (meta.note_ar ?? meta.note) : meta.note]" marked />
        </template>
    </PageBody>
</template>

<style scoped>
.many { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-7); }
.many__none { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.days { margin-block-start: auto; }
.first { display: flex; flex-direction: column; }
.first__top { display: grid; align-content: center; min-block-size: 82px; padding: var(--space-3) var(--space-5); }
.first__when { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.first__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first__under { display: flex; flex: 1; flex-direction: column; justify-content: flex-end; gap: var(--space-1); padding: 0 var(--space-5) var(--space-5); padding-inline-start: calc(var(--reach) + var(--space-5)); }
.first__whose { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.first__days, .first__note { margin: 0; font-size: var(--type-1); }
.first__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-block-start: var(--space-3); }
.first__filed { margin-inline-start: auto; font-size: var(--type-0); }
.why { padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
</style>
