<script setup>
/*
 * The files a malware scan found something in, and what becomes of each: kept shut, or destroyed.
 *
 * What leads is the scanner itself, because an empty list means one thing where every file is looked at and nothing at all where
 * none is; what is known of it stands with it. The file that has waited longest for a decision grips into it on lime and is decided there,
 * and the list under them holds the others. Nothing here opens a file.
 */
import { computed, onMounted, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import FactList from '../../components/legal/FactList.vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Sheet from '../../components/layout/Sheet.vue';
import UiIcon from '../../components/UiIcon.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sieve from '../../components/access/Sieve.vue';
import Tile from '../../components/layout/Tile.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { filesAside as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { fileSize } from '../../lib/closing.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { inLanguage } from '../../lib/legalWords.js';
import { useI18n } from '../../i18n/index.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useResource } from '../../composables/useResource.js';

const { t, locale } = useI18n();

const { params, setPage, setPerPage } = useListQuery({ onChange: () => list.load() });
const list = useResource((signal) => api.list(params(), signal));
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
onMounted(() => list.load());

const called = (one) => inLanguage(locale.value, one?.name, one?.name_ar);
const said = (one) => inLanguage(locale.value, one?.text, one?.text_ar);
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);
const together = (...parts) => parts.filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/* ── The scanner ────────────────────────────────────────────────────────────────────────── */

const scanner = computed(() => meta.value.scanner);

const about = computed(() => {
    const { engine, version, definitions_on: on, silent_since: since, waiting, waiting_since: oldest } = scanner.value;

    return [
        { key: 'engine', label: t('filesAside.engine'), value: engine ? [engine, version?.split('/')[0]].filter(Boolean).join(' ') : null },
        { key: 'definitions', label: t('filesAside.definitions'), value: on ? formatDate(on, locale.value) : null },
        { key: 'silent', label: t('filesAside.silentSince'), value: at(since) },
        {
            key: 'waiting',
            label: t('filesAside.waiting'),
            value: scanner.value.state.key === 'off' ? null : formatNumber(waiting, { locale: locale.value, decimals: 0 }),
            note: oldest ? t('filesAside.oldest', { at: at(oldest) }) : null,
        },
    ];
});

/* ── What it found ──────────────────────────────────────────────────────────────────────── */

const undecided = computed(() => rows.value.filter((row) => row.standing.key === 'undecided'));
/** With none connected, the last thing it found is also the last that is known of any file. */
/** Whether every file there is stands on this page. Of more than one page nothing is counted or said of all of them. */
const isAll = computed(() => meta.value.total <= meta.value.per_page);
const lastFind = computed(() => {
    const last = rows.value.map((row) => row.found_at).filter(Boolean).sort().at(-1);
    if (!last) return null;

    return t(scanner.value.state.key === 'off' ? 'filesAside.lastFindOff' : 'filesAside.lastFind', { at: at(last) });
});
/** The one that has waited longest stands by itself over the list, and is not said again in it. */
const first = computed(() => undecided.value.at(-1) ?? null);
const parts = computed(() => [
    { key: 'undecided', label: t('filesAside.undecided'), rows: undecided.value.filter((row) => row !== first.value) },
    { key: 'decided', label: t('filesAside.decided'), rows: rows.value.filter((row) => row.standing.key !== 'undecided') },
].filter((part) => part.rows.length > 0));
const fileOf = (row) => row.name ?? t('filesAside.nameless', { type: (row.extension ?? '').toUpperCase() });

/* ── Deciding about one ─────────────────────────────────────────────────────────────────── */

/** `{ row, decision }`, or null where nothing is being decided. */
const deciding = ref(null);
const destroys = computed(() => deciding.value?.decision === 'destroyed');
const reason = computed(() => [{
    key: 'reason', type: 'long', required: true, label: t('filesAside.reason'), hint: t('filesAside.reasonHint', { n: meta.value.words.least }),
}]);

const facts = computed(() => {
    const row = deciding.value.row;

    return [
        { key: 'finding', label: t('filesAside.finding'), value: row.finding, mono: true },
        { key: 'engine', label: t('filesAside.foundBy'), value: [row.engine, row.engine_version?.split('/')[0]].filter(Boolean).join(' '), note: at(row.found_at) },
        { key: 'file', label: t('filesAside.file'), value: fileOf(row), sentence: row.name_withheld, note: fileSize(row.bytes, locale.value) },
        { key: 'place', label: t('filesAside.place'), value: called(row.place), sentence: true },
        { key: 'by', label: t('filesAside.broughtBy'), value: row.brought_by, note: at(row.brought_at) },
        { key: 'sha256', label: t('filesAside.sha256'), value: row.sha256, mono: true },
    ];
});
</script>

<template>
  <PageBody>
    <PageHeader :title="t('filesAside.title')" :purpose="t('filesAside.subtitle')">
      <template v-if="list.data.value" #actions><UiButton size="sm" variant="ghost" icon="sync" :loading="list.isLoading.value" @click="list.load()">{{ t('app.refresh') }}</UiButton></template>
    </PageHeader>

    <ResourceState :resource="list">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="8" :rows="[230, 110]" @retry="again" /></template>
      <Gripping form="step" :wide="parts.length === 0 ? 9 : 8" :rows="[340]" :fills="parts.length === 0">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('filesAside.scanner')" :wide="12" :grips="grips">
            <div class="looks" :class="{ 'looks--clear': rows.length === 0 }">
              <Sieve :state="scanner.state.key === 'connected' ? 'answering' : scanner.state.key" :waiting="undecided.length" :decided="rows.length - undecided.length" :words="{ waits: t('filesAside.undecided'), over: t('filesAside.decided') }" />
              <div>
                <p class="looks__state">{{ called(scanner.state) }}</p>
                <p class="tells">{{ said(scanner.state) }}</p>
                <p v-if="lastFind" class="tells">{{ lastFind }}</p>
                <p v-if="scanner.warning" class="tells tells--strong" role="status"><UiIcon name="alert" :size="16" /> {{ said(scanner.warning) }}</p>
                <FactList v-if="scanner.state.key !== 'off'" class="looks__facts" :facts="about" />
              </div>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <!-- The one that has waited longest is decided here; the others stand in the list. -->
          <Tile v-if="undecided.length > 0" rank="signal" :title="t('filesAside.undecided')" :period="isAll ? formatNumber(undecided.length, { locale }) : null" :wide="12" :grips="grips">
            <p class="first__finding"><bdi>{{ first.finding }}</bdi></p>
            <p><bdi v-if="first.name">{{ first.name }}</bdi><template v-else>{{ fileOf(first) }}</template></p>
            <p class="first__quiet"><bdi>{{ fileSize(first.bytes, locale) }}</bdi>. {{ t('filesAside.foundOn', { at: at(first.found_at) }) }}</p>
            <p class="first__quiet">{{ together(called(first.place), asWritten(first.brought_by), at(first.brought_at)) }}</p>
            <template #foot>
              <div class="first__acts">
                <UiButton v-if="first.may.keep" variant="primary" @click="deciding = { row: first, decision: 'kept' }">{{ t('filesAside.keep') }}</UiButton>
                <UiButton v-if="first.may.destroy" @click="deciding = { row: first, decision: 'destroyed' }">{{ t('filesAside.destroy') }}</UiButton>
              </div>
              <p v-for="why in first.why_not_destroyed" :key="why.key" class="first__quiet">{{ said(why) }}</p>
            </template>
          </Tile>
          <Tile v-else :hue="scanner.state.key === 'off' ? 'graphite' : 'teal'" :title="t('filesAside.found')" :wide="12" :grips="grips"><p v-if="rows.length > 0 && !isAll" class="first__finding"><bdi>{{ formatNumber(meta.total, { locale }) }}</bdi></p><p v-else class="first__finding">{{ t(rows.length > 0 ? 'filesAside.allDecided' : scanner.state.key === 'off' ? 'filesAside.noneOff' : 'filesAside.none') }}</p></Tile>
        </template>
      </Gripping>

      <Sheet v-if="parts.length > 0 || meta.total > meta.per_page" :title="t('filesAside.found')">
        <div class="ground">
          <section v-for="part in parts" :key="part.key">
            <h3 class="ground__part">{{ part.label }}</h3>
            <ul>
              <li v-for="row in part.rows" :key="row.id" class="file">
                <div class="file__is">
                  <p class="file__finding"><bdi>{{ row.finding }}</bdi></p>
                  <p><bdi v-if="row.name">{{ row.name }}</bdi><template v-else>{{ fileOf(row) }}</template> <bdi class="file__size">{{ fileSize(row.bytes, locale) }}</bdi></p>
                  <p class="file__quiet">{{ together(called(row.place), asWritten(row.brought_by), at(row.brought_at)) }}</p>
                  <p class="file__quiet">{{ t('filesAside.foundOn', { at: at(row.found_at) }) }}</p>
                </div>
                <div class="file__decision">
                  <template v-if="part.key === 'decided'">
                    <p>{{ called(row.standing) }}</p>
                    <p v-if="row.decided_at" class="file__quiet">{{ together(asWritten(row.decided_by), at(row.decided_at)) }}</p>
                    <p v-if="row.reason" class="file__quiet"><bdi>{{ row.reason }}</bdi></p>
                  </template>
                  <div v-if="row.may.keep || row.may.destroy" class="file__acts">
                    <UiButton v-if="row.may.keep" @click="deciding = { row, decision: 'kept' }">{{ t('filesAside.keep') }}</UiButton>
                    <UiButton v-if="row.may.destroy" variant="danger-quiet" @click="deciding = { row, decision: 'destroyed' }">{{ t('filesAside.destroy') }}</UiButton>
                  </div>
                  <p v-for="why in row.why_not_destroyed" :key="why.key" class="file__quiet">{{ said(why) }}</p>
                </div>
              </li>
            </ul>
          </section>
        </div>
        <template v-if="meta.total > meta.per_page" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Sheet>

      <ActForm
        v-if="deciding"
        :open="deciding !== null"
        :danger="destroys"
        :title="t(destroys ? 'filesAside.destroyTitle' : 'filesAside.keepTitle')"
        :body="t(destroys ? 'filesAside.destroyBody' : 'filesAside.keepBody')"
        :action="t(destroys ? 'filesAside.destroyDo' : 'filesAside.keep')"
        :said="t(destroys ? 'filesAside.destroyed' : 'filesAside.kept')"
        :fields="reason"
        :send="(body) => api.decide(deciding.row.id, { ...body, decision: deciding.decision })"
        @done="list.load()"
        @close="deciding = null"
      >
        <FactList class="facts" :facts="facts" />
      </ActForm>
    </ResourceState>
  </PageBody>
</template>

<style scoped>
.looks { display: grid; gap: var(--space-5); align-items: center; }
@media (min-width: 1000px) { .looks { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.looks__state { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.gripping--fills .looks { grid-template-columns: minmax(0, 1fr); justify-items: center; }
.gripping--fills .looks > :first-child { inline-size: 100%; max-inline-size: 760px; }
/* Where nothing fell out of it, the drawing ends higher. */
.gripping--fills .looks--clear > :first-child { margin-block-end: calc(-1 * var(--space-8)); }
.gripping--fills .looks > :last-child { inline-size: 100%; max-inline-size: 760px; }
.is-gripping .looks { padding-block: var(--space-6) var(--space-3); }
.looks__facts { margin-block-start: var(--space-3); }
.first__finding { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.first__finding, .first__quiet, .first__finding + p { margin: 0; }
.first__quiet { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.first__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.ground { display: grid; gap: var(--space-5); padding: var(--space-2) var(--table-inset) var(--space-5); }
.ground__part { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
.ground ul { margin: 0; padding: 0; list-style: none; }
.file { display: grid; gap: var(--space-2) var(--space-6); padding-block: var(--space-3); }
@media (min-width: 900px) { .file { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } }
.file p { margin: 0; overflow-wrap: anywhere; }
.file__finding { font-weight: 500; }
.file__size, .file .file__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.file__decision { display: grid; align-content: start; gap: var(--space-1); }
.file__acts { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: var(--space-2); }
.tells { margin: var(--space-2) 0 var(--space-4); max-width: 46rem; line-height: var(--leading-body); color: var(--text-2); }
.tells--strong { color: var(--warning-text); }
.facts { margin-block-end: var(--space-3); }
</style>
