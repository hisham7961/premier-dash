<script setup>
/*
 * The files a malware scan found something in, and what becomes of each: kept shut, or destroyed.
 *
 * What waits for a decision leads, as a count and as the first rows. Beside it stands the scanner itself, because an empty
 * list means one thing where every file is looked at and nothing at all where none is. Nothing here opens a file.
 */
import { computed, onMounted, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import FactList from '../../components/legal/FactList.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Register from '../../components/layout/Register.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sieve from '../../components/access/Sieve.vue';
import Tile from '../../components/layout/Tile.vue';
import StatusChip from '../../components/StatusChip.vue';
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

const TONES = { off: 'neutral', connected: 'info', answering: 'positive', silent: 'danger' };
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
const parts = computed(() => [
    { key: 'undecided', label: t('filesAside.undecided'), rows: undecided.value },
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
    <PageHeader :title="t('filesAside.title')" />

    <ResourceState :resource="list" :rows="6">
      <Tile rank="lead" :title="t('filesAside.scanner')" :wide="12">
        <div class="looks">
          <Sieve :state="scanner.state.key === 'connected' ? 'answering' : scanner.state.key" :waiting="undecided.length" :decided="rows.length - undecided.length" />
          <div>
            <p class="looks__state"><StatusChip :tone="TONES[scanner.state.key]" :label="called(scanner.state)" /></p>
            <p class="tells">{{ said(scanner.state) }}</p>
            <p v-if="scanner.warning" class="tells tells--strong" role="status">{{ said(scanner.warning) }}</p>
            <FactList :facts="about" />
          </div>
        </div>
      </Tile>

      <Register
        :label="t('filesAside.found')"
        :noun="t('filesAside.found')"
        :held="meta.total"
        :notes="[t('filesAside.subtitle')]"
        :exception="undecided.length > 0 ? { key: 'undecided', label: t('filesAside.undecided'), held: undecided.length } : null"
      >
        <template #acts><UiButton variant="ghost" :loading="list.isLoading.value" @click="list.load()">{{ t('app.refresh') }}</UiButton></template>
        <div class="ground">
          <NothingYet v-if="rows.length === 0" :text="t(scanner.state.key === 'off' ? 'filesAside.noneOff' : 'filesAside.none')" />
          <section v-for="part in parts" :key="part.key">
            <h2 class="ground__part">{{ part.label }}</h2>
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
                    <UiButton v-if="row.may.keep" size="sm" @click="deciding = { row, decision: 'kept' }">{{ t('filesAside.keep') }}</UiButton>
                    <UiButton v-if="row.may.destroy" size="sm" variant="danger-quiet" @click="deciding = { row, decision: 'destroyed' }">{{ t('filesAside.destroy') }}</UiButton>
                  </div>
                  <p v-for="why in row.why_not_destroyed" :key="why.key" class="file__quiet">{{ said(why) }}</p>
                </div>
              </li>
            </ul>
          </section>
        </div>
        <template v-if="meta.total > meta.per_page" #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
      </Register>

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
@media (min-width: 1000px) { .looks { grid-template-columns: minmax(0, 6fr) minmax(0, 5fr); } }
.looks__state { margin: 0 0 var(--space-3); }
.ground { display: grid; gap: var(--space-5); padding: var(--space-4) var(--space-5); background: var(--tile); border-radius: var(--corner-tile); --control-ground: var(--up); }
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
