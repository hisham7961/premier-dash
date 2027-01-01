<script setup>
/*
 * Exports.
 *
 * What to make leads, as one line of choices with its button. Beside it stands the file that was finished last, a press from
 * the reader's own machine, or the one that is being written, with how far it has got. The others are a list under them.
 *
 * The file is produced on the server and fetched with the same bearer token as everything
 * else — the download link is not a public URL, so it is pulled with fetch and handed to
 * the browser as a blob rather than opened in a new tab, which would send no Authorization
 * header and get a 401.
 *
 * A long report is not produced inside the request that asked for it: the server answers 202
 * with a row in `queued`, a worker builds it, and this page watches. So while anything is in
 * flight the list refreshes itself, each running row shows how many rows have been written,
 * and the reader can stop one — which is recorded and honoured at the next block of rows,
 * never pretended to be instant.
 */
import { computed, onMounted, onUnmounted, ref, watch as follow } from 'vue';
import NoteLine from '../components/ui/NoteLine.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import UiInput from '../components/UiInput.vue';
import Gripping from '../components/layout/Gripping.vue';
import PageComing from '../components/layout/PageComing.vue';
import Piece from '../components/layout/Piece.vue';
import StateBlock from '../components/StateBlock.vue';
import Tile from '../components/layout/Tile.vue';
import UiIcon from '../components/UiIcon.vue';
import { isolateFigures } from '../components/figureText.js';
import { exportsApi } from '../api/endpoints.js';
import { inLocale } from '../lib/bilingual.js';
import { saveResponse, tokenOf } from '../lib/download.js';
import { api } from '../api/client.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime, formatFacts, formatNumber } from '../lib/format.js';

const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => exportsApi.index());

const reports = computed(() => data.value?.data?.reports ?? []);
const recent = computed(() => data.value?.data?.recent ?? []);
// Stated in hours, as the server states it. Rounded to days it read "kept for 2 days" —
// ungrammatical in Arabic at two, and a 12-hour retention would have read "1 days".
const retentionHours = computed(() => data.value?.meta?.retention_hours ?? 48);

const form = ref({ report: '', format: 'xlsx', from: '', to: '' });
const busy = ref(false);
const downloading = ref(null);

const reportOptions = computed(() =>
    reports.value.map((report) => ({
        value: report.key,
        label: inLocale(report, 'name', locale.value),
    })),
);

const chosen = computed(() => reports.value.find((report) => report.key === form.value.report) ?? null);
/** A statement is of a period. A list of orders with no dates is all of them. */
const needsDates = computed(() => chosen.value?.needs_period === true);
/** Why this one cannot be made now: what it reads is not here, or it takes a permission the reader lacks. */
const whyNot = computed(() => (chosen.value?.available === false ? inLocale(chosen.value, 'unavailable_reason', locale.value) : null));
const ready = computed(() => Boolean(chosen.value) && chosen.value.available !== false && (!needsDates.value || Boolean(form.value.from && form.value.to)));

/** A statement or a return comes in formats a list of orders does not. */
const formats = computed(() => chosen.value?.formats ?? ['csv', 'xlsx', 'pdf']);
const formatOptions = computed(() => formats.value.map((key) => ({ value: key, label: key.toUpperCase() })));

follow(formats, (offered) => {
    if (!offered.includes(form.value.format)) form.value.format = offered[0];
});

/** Said under the name where the file is something other than a report for the team. */
const kindOf = (row) => (row.artifact_class === 'management_report' ? null : inLocale(row, 'artifact_class_label', locale.value));

const MARKS = { completed: 'done', queued: 'pending', running: 'running', failed: 'alert', cancelled: 'stop', expired: 'setAside' };

const IN_FLIGHT = ['queued', 'running'];
const watching = ref(null);
const cancelling = ref(null);

/* Refresh while a worker is still building something, and stop as soon as nothing is. */
function watch() {
    if (watching.value) return;
    watching.value = window.setInterval(async () => {
        if (!recent.value.some((row) => IN_FLIGHT.includes(row.status))) {
            window.clearInterval(watching.value);
            watching.value = null;
            return;
        }
        await load();
    }, 2500);
}

async function cancel(row) {
    cancelling.value = row.id;
    try {
        await exportsApi.cancel(row.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        cancelling.value = null;
    }
}

onUnmounted(() => {
    if (watching.value) window.clearInterval(watching.value);
});

/** What stands beside the choices: the one being made, or else the last that can be fetched. */
const isInFlight = (row) => IN_FLIGHT.includes(row.status);
const first = computed(() => recent.value.find(isInFlight) ?? recent.value.find((row) => row.download_url) ?? null);
const others = computed(() => recent.value.filter((row) => row !== first.value));
const rowsOf = (row) => (row.row_count !== null && row.row_count !== undefined ? `${t('exports.rows')}: ${formatNumber(row.row_count, { locale: locale.value })}` : row.progress_rows ? t('exports.progressRows', { n: formatNumber(row.progress_rows, { locale: locale.value }) }) : null);

async function generate() {
    if (!ready.value) return;
    busy.value = true;
    try {
        const created = await exportsApi.create({
            report: form.value.report,
            format: form.value.format,
            ...(form.value.from ? { from: form.value.from } : {}),
            ...(form.value.to ? { to: form.value.to } : {}),
        });
        const queued = IN_FLIGHT.includes(created?.data?.status);
        ui.toast(queued ? t('exports.queuedNote') : t('exports.generating'), 'success');
        await load();
        if (queued) watch();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/* Pull the file with the token, then hand the bytes to the browser. */
async function download(row) {
    const token = tokenOf(row.download_url);
    if (!token) return;
    downloading.value = row.id;
    try {
        await saveResponse(await api.raw(`/exports/download/${token}`), `${row.report}.${row.format}`);
    } catch (cause) {
        ui.toast(cause.status === 410 ? t('exports.expired') : t(`exports.revoked_${cause.payload?.error}`, {}, cause.message), 'danger');
        await load();
    } finally {
        downloading.value = null;
    }
}

onMounted(async () => {
    await load();
    // A report queued in another tab, or before this page was opened, is still being built.
    if (recent.value.some((row) => IN_FLIGHT.includes(row.status))) watch();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('exports.title')" />

        <PageComing v-if="state === 'loading' && !data" :state="state" :rows="[96, 200]" @retry="load" />

        <template v-else>
            <Gripping form="step" :rows="[84, 210]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :grips="first ? grips : {}" :title="t('exports.newExport')">
                        <div class="form">
                            <UiField class="form__report" :label="t('exports.report')" for-id="export-report" required>
                                <UiSelect id="export-report" v-model="form.report" :options="reportOptions" :placeholder="t('exports.chooseReport')" />
                            </UiField>
                            <div class="form__formats" role="group" :aria-label="t('exports.format')">
                                <button v-for="one in formatOptions" :key="one.value" type="button" class="format" :aria-pressed="form.format === one.value ? 'true' : 'false'" @click="form.format = one.value">{{ one.label }}</button>
                            </div>
                            <UiField :label="t('filters.start')" for-id="export-from" :required="needsDates"><UiInput id="export-from" v-model="form.from" type="date" /></UiField>
                            <UiField :label="t('filters.end')" for-id="export-to" :required="needsDates"><UiInput id="export-to" v-model="form.to" type="date" /></UiField>
                        </div>
                        <template #foot>
                            <p v-if="whyNot" class="form__why"><UiIcon name="watch" :size="18" />{{ whyNot }}</p>
                            <UiButton class="form__go" variant="signal" :loading="busy" :disabled="!ready" @click="generate">{{ t('exports.generate') }}</UiButton>
                        </template>
                    </Tile>
                </template>
                <template v-if="first" #beside="{ grips }">
                    <Piece as="section" class="file" :class="{ 'on-signal': !isInFlight(first) }" :hue="isInFlight(first) ? 'teal' : 'lime'" :grips="grips" :aria-label="inLocale(first, 'name', locale)">
                        <p class="file__state"><UiIcon :name="MARKS[first.status] ?? 'info'" :size="18" />{{ t(`exports.${first.status}`, {}, first.status) }}</p>
                        <div class="file__is">
                            <h2><bdi>{{ inLocale(first, 'name', locale) }}</bdi></h2>
                            <p v-if="kindOf(first)">{{ kindOf(first) }}</p>
                            <p><bdi>{{ first.format.toUpperCase() }}</bdi><span v-if="rowsOf(first)">{{ rowsOf(first) }}</span></p>
                            <p>{{ formatDateTime(first.created_at, locale) }}</p>
                            <p v-if="first.held">{{ t('exports.held') }}</p>
                            <span v-if="isInFlight(first)" class="file__wave" :class="{ 'is-waiting': first.status === 'queued' }" aria-hidden="true"><i /></span>
                            <UiButton v-if="first.download_url" variant="primary" :loading="downloading === first.id" @click="download(first)">{{ t('exports.download') }}</UiButton>
                            <p v-else-if="first.cancel_requested">{{ t('exports.cancelRequested') }}</p>
                            <UiButton v-else :loading="cancelling === first.id" @click="cancel(first)">{{ t('exports.cancel') }}</UiButton>
                        </div>
                    </Piece>
                </template>
            </Gripping>

            <!-- Where the list does not come, a new file can still be asked for over it. -->
            <StateBlock v-if="blocked" :state="state" @retry="load" />
            <StateBlock v-else-if="!recent.length" state="empty" :title="t('exports.empty')" :retryable="false" />
            <Tile v-else-if="others.length" :wide="12" :title="t('exports.title')" :period="formatNumber(others.length, { locale })">
                <ul class="rows">
                    <li v-for="row in others" :key="row.id" class="row" :class="`row--${row.status}`">
                        <span class="row__mark"><UiIcon :name="MARKS[row.status] ?? 'info'" :size="20" /></span>
                        <div class="row__is">
                            <h3><bdi>{{ inLocale(row, 'name', locale) }}</bdi><span>{{ row.format.toUpperCase() }}</span></h3>
                            <p v-if="kindOf(row) || row.held">{{ formatFacts([kindOf(row), row.held ? t('exports.held') : null], locale) }}</p>
                            <p v-if="row.error" class="row__wrong">{{ isolateFigures(inLocale(row, 'error', locale)) }}</p>
                            <!-- The row stays, because the reader ran it, but the file is no longer theirs to fetch, and which of the two reasons it is, is said. -->
                            <p v-else-if="row.revoked">{{ t(`exports.revoked_${row.revoked}`) }}</p>
                        </div>
                        <p class="row__state"><b>{{ t(`exports.${row.status}`, {}, row.status) }}</b><span v-if="rowsOf(row)">{{ rowsOf(row) }}</span></p>
                        <p class="row__when">{{ formatDateTime(row.created_at, locale) }}</p>
                        <div class="row__act">
                            <UiButton v-if="row.download_url" size="sm" :loading="downloading === row.id" @click="download(row)">{{ t('exports.download') }}</UiButton>
                            <span v-else-if="isInFlight(row) && row.cancel_requested">{{ t('exports.cancelRequested') }}</span>
                            <UiButton v-else-if="isInFlight(row)" size="sm" variant="ghost" :loading="cancelling === row.id" @click="cancel(row)">{{ t('exports.cancel') }}</UiButton>
                        </div>
                    </li>
                </ul>
            </Tile>
            <NoteLine class="note" :notes="[tn('exports.retention', retentionHours)]" marked />
        </template>
    </PageBody>
</template>

<style scoped>
.form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.form__report, .form__formats { grid-column: 1 / -1; }
.form__formats { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: var(--space-2); }
.format { display: grid; justify-items: center; align-content: center; gap: var(--space-1); min-block-size: 52px; border: 0; border-radius: var(--corner-inner); background: var(--up); color: var(--text-2); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); cursor: pointer; }
.format:hover { background: var(--body); }
.format[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.form__why { display: flex; gap: var(--space-2); flex: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.form__go { margin-inline-start: auto; }
.file { display: flex; flex-direction: column; }
.file__state { display: flex; align-items: center; gap: var(--space-2); min-block-size: 84px; margin: 0; padding-inline: var(--space-5); font-size: var(--type-3); font-weight: var(--weight-name); }
.file__is { display: grid; flex: 1; align-content: end; justify-items: start; gap: var(--space-1); margin-inline-start: var(--reach); padding: 0 var(--space-5) var(--space-5); }
.file__is h2 { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.file__is p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); }
.file__is > button { margin-block-start: var(--space-3); }
.file__wave { inline-size: 100%; block-size: 40px; margin-block-start: var(--space-3); overflow: hidden; border-radius: var(--corner-small); background: var(--rest); }
.file__wave i { display: block; inline-size: 40%; block-size: 100%; border-radius: inherit; background: var(--on); }
.file__wave.is-waiting i { inline-size: 40px; opacity: 0.5; }
@media (prefers-reduced-motion: no-preference) { .file__wave:not(.is-waiting) i { animation: goes 2.4s ease-in-out infinite alternate; } }
@keyframes goes { to { margin-inline-start: 60%; } }
.rows { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.row { display: grid; grid-template-columns: 44px minmax(0, 5fr) minmax(0, 3fr) minmax(0, 3fr) minmax(110px, auto); align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3); border-radius: var(--corner-inner); }
.row:hover { background: var(--up); }
.row p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.row__mark { display: grid; place-items: center; inline-size: 44px; block-size: 44px; border-radius: var(--corner-inner); background: var(--up); color: var(--text-2); }
.row--failed .row__mark { background: color-mix(in srgb, var(--coral-hue) 20%, transparent); color: var(--critical); }
.row--running .row__mark, .row--queued .row__mark { background: color-mix(in srgb, var(--teal-hue) 20%, transparent); color: var(--teal-ink); }
.row h3 { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.row h3 span { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.row .row__wrong { color: var(--critical); }
.row__state { display: grid; }
.row__state b { font-weight: var(--weight-name); color: var(--text); }
.note { padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.row__act { justify-self: end; font-size: var(--type-1); color: var(--text-2); }
@media (max-width: 900px) { .row { grid-template-columns: 44px minmax(0, 1fr) auto; } .row__state { grid-column: 2; } .row__when { grid-column: 2; } .row__act { grid-column: 3; grid-row: 1 / span 2; } }
@media (max-width: 640px) { .file__is { margin-inline-start: 0; } .file__state { min-block-size: 64px; } }
</style>
