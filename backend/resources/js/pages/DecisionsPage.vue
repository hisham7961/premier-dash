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
import DaysAway from '../components/legal/DaysAway.vue';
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
import { formatDate, formatDateTime, formatNumber } from '../lib/format.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const ui = useUiStore();

const list = useResource((signal) => api.list({}, signal));

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

const followUps = computed(() => rows.value.filter((row) => row.state === 'follow_up'));
const saved = computed(() => rows.value.filter((row) => row.state === 'saved'));

const removing = ref(null);

/* Today, in the reader's own timezone, for deciding whether a due date has passed. */
const today = new Date().toISOString().slice(0, 10);
const isOverdue = (row) => Boolean(row.follow_up_on) && row.follow_up_on < today;

const kindName = (kind) => t(`insights.kind.${kind}`, {}, kind);

/**
 * What the saved finding is about, as a name.
 *
 * A decision is filed against an identity, and for several kinds that identity is a record's id:
 * "Excess stock / 56" names nothing a reader can recognise. The server resolves the ones it can,
 * within the companies the reader still holds, and sends the name beside the id. Where it could
 * not — the record has gone, or the subject was never a record, or the reader no longer holds
 * its company — the line is dropped rather than printed as a bare number.
 */
const subjectOf = (row) => row.subject_name ?? (/^\d+$/.test(String(row.subject ?? '')) ? null : row.subject);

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
const nameOf = (row) => [kindName(row.kind), subjectOf(row)].filter(Boolean).join(' · ');

/** The dated ones along their days, and the first of them by itself. The server sends them soonest first. */
const dated = computed(() => followUps.value.filter((row) => row.follow_up_on));
const first = computed(() => dated.value[0] ?? null);
const line = computed(() => dated.value.map((row) => ({ key: String(row.id), name: nameOf(row), days: daysTo(row.follow_up_on) })));
const near = ref(null);

/** Every list says its own name and count; what is on lime is not said a second time under it. */
const lists = computed(() => [
    { key: 'follow_up', title: t('decisions.followUp'), icon: 'calendar', tint: 'violet', rows: followUps.value.filter((row) => row !== first.value) },
    { key: 'saved', title: t('decisions.saved'), icon: 'decisions', tint: 'amber', rows: saved.value },
].filter(({ rows: held }) => held.length > 0));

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
                            <p class="many big">{{ formatNumber(followUps.length, { locale }) }}</p>
                            <DayLine v-model:near="near" class="days" :items="line" :label="t('decisions.followUp')" :today="t('app.today')" :write="away" :height="200" />
                        </Tile>
                    </template>
                    <template #beside="{ grips }">
                        <Piece as="article" class="first on-signal" hue="lime" :grips="grips" :aria-label="nameOf(first)" @pointerenter="near = String(first.id)" @pointerleave="near = null">
                            <div class="first__top">
                                <p class="first__when"><UiIcon :name="isOverdue(first) ? 'grave' : 'calendar'" :size="16" /><b>{{ isOverdue(first) ? t('decisions.overdue', { on: formatDate(first.follow_up_on, locale) }) : t('decisions.due', { on: formatDate(first.follow_up_on, locale) }) }}</b></p>
                                <h2 class="first__name">{{ kindName(first.kind) }}</h2>
                            </div>
                            <div class="first__under">
                                <p v-if="subjectOf(first)" class="first__whose" dir="auto">{{ subjectOf(first) }}</p>
                                <p class="first__days"><bdi>{{ formatDate(first.period?.start, locale) }} – {{ formatDate(first.period?.end, locale) }}</bdi></p>
                                <p v-if="first.note" class="first__note" dir="auto">{{ first.note }}</p>
                                <div class="first__acts">
                                    <UiButton variant="primary" @click="reopen(first)">{{ t('decisions.reopen') }}</UiButton>
                                    <UiButton :loading="removing === first.id" @click="forget(first)">{{ t('decisions.forget') }}</UiButton>
                                    <span class="first__filed">{{ formatDateTime(first.decided_at, locale) }}</span>
                                </div>
                            </div>
                        </Piece>
                    </template>
                </Gripping>

                <TileGrid v-if="lists.length">
                    <Tile v-for="one in lists" :key="one.key" :title="one.title" :period="formatNumber(one.rows.length, { locale })" :icon="one.icon" :tint="one.tint" :wide="lists.length > 1 ? 6 : 12">
                        <ul class="rows">
                            <li v-for="row in one.rows" :key="row.id" class="row">
                                <div class="row__is">
                                    <h3 class="row__name">{{ kindName(row.kind) }}<span v-if="subjectOf(row)" dir="auto">{{ ' ' }}{{ subjectOf(row) }}</span></h3>
                                    <p class="row__days">
                                        <bdi>{{ formatDate(row.period?.start, locale) }} – {{ formatDate(row.period?.end, locale) }}</bdi>
                                        <span class="row__filed">{{ formatDateTime(row.decided_at, locale) }}</span>
                                    </p>
                                    <p v-if="row.note" class="row__note" dir="auto">{{ row.note }}</p>
                                </div>
                                <p v-if="one.key === 'follow_up'" class="row__when">
                                    <template v-if="row.follow_up_on"><b>{{ isOverdue(row) ? t('decisions.overdue', { on: formatDate(row.follow_up_on, locale) }) : t('decisions.due', { on: formatDate(row.follow_up_on, locale) }) }}</b><DaysAway :on="row.follow_up_on" /></template>
                                    <template v-else>{{ t('decisions.noDate') }}</template>
                                </p>
                                <div class="row__acts">
                                    <UiButton size="sm" @click="reopen(row)">{{ t('decisions.reopen') }}</UiButton>
                                    <UiButton variant="ghost" size="sm" :loading="removing === row.id" @click="forget(row)">{{ t('decisions.forget') }}</UiButton>
                                </div>
                            </li>
                        </ul>
                    </Tile>
                </TileGrid>
            </template>

            <!-- Why there are no figures here, said once at the foot. -->
            <NoteLine v-if="meta?.note" class="why" :notes="[locale === 'ar' ? (meta.note_ar ?? meta.note) : meta.note]" marked />
        </template>
    </PageBody>
</template>

<style scoped>
.many { margin: 0; font-size: var(--type-7); }
.days { margin-block-start: auto; }
.first { display: flex; flex-direction: column; }
.first__top { display: grid; align-content: center; min-block-size: 82px; padding: var(--space-3) var(--space-5); }
.first__when { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.first__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first__under { display: flex; flex: 1; flex-direction: column; justify-content: flex-end; gap: var(--space-1); padding: 0 var(--space-5) var(--space-5); }
.first__whose { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.first__days, .first__note { margin: 0; font-size: var(--type-1); }
.first__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-block-start: var(--space-3); }
.first__filed { margin-inline-start: auto; font-size: var(--type-0); }
.rows { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-1) var(--space-4); padding: var(--space-3); border-radius: var(--corner-inner); }
.row:hover { background: var(--up); }
.row__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.row__name span { font-weight: var(--weight-text); color: var(--text-2); }
.row__days { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.row__filed { color: var(--text-3); }
.row__note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.row__when { display: grid; justify-items: end; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.row__when b { font-weight: var(--weight-name); color: var(--text); }
.row__acts { display: flex; flex-wrap: wrap; grid-column: 1 / -1; gap: var(--space-2); }
.why { padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
</style>
