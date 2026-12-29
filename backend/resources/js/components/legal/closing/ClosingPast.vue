<script setup>
/*
 * Each time one period was approved, as it was signed then, and everything that was done to it since
 * it was opened.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RecordTrail from '../RecordTrail.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import SignedOn from './SignedOn.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten } from '../../../lib/bilingual.js';
import { someOf } from '../../../lib/closing.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

/** Acts shown before somebody asks for the rest. */
const RECENT = 15;

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const day = (value) => formatDate(value, locale.value);
const figure = (n) => formatNumber(n, { locale: locale.value });
const names = (list) => someOf(list, { t, locale: locale.value });
const nameOf = (number) => t('legal.closing.versions.one', { n: figure(number) });

/* ── Each time it was approved ─────────────────────────────────────────────────────────── */

const versions = computed(() => props.one.versions.map((row) => ({
    key: row.number,
    number: row.number,
    name: nameOf(row.number),
    about: [
        t('legal.closing.versions.signed', { names: names(row.approved_by.map(({ name }) => name)), date: day(row.approved_at) }),
        row.reviewed_by && t('legal.closing.versions.reviewed', { name: asWritten(row.reviewed_by) }),
        row.prepared_by.length > 0 && t('legal.closing.versions.prepared', { names: names(row.prepared_by) }),
        row.ended && t('legal.closing.versions.endedOn', { date: day(row.ended.at), how: row.ended[locale.value] }),
    ],
    quote: row.ended?.note,
    state: t(row.in_force ? 'legal.closing.versions.stands' : 'legal.closing.versions.ended'),
    tone: row.in_force ? 'positive' : 'neutral',
})));

/** It holds the tax of the period, which has a permission of its own for leaving in a file. */
const mayPack = computed(() => auth.can('reports.export') && auth.can('tax.export'));
/** The packages are listed where the period is signed, so that is where a new one leads. */
const pack = (number) => ({
    title: t('legal.closing.versions.make'),
    action: t('legal.closing.versions.make'),
    body: t('legal.closing.versions.makeBody', { version: nameOf(number) }),
    said: t('legal.closing.packages.ready'),
    send: () => api.makePackage(props.one.id, 'audit_package', number),
    after: () => router.replace({ query: { ...route.query, view: 'signing' } }),
});

/* ── Everything that was done ──────────────────────────────────────────────────────────── */

const trail = useCompanyResource((signal) => api.history(props.one.id, signal), () => props.one.id);
const acts = computed(() => trail.data.value?.data ?? []);
const every = ref(false);
const shown = computed(() => (every.value ? acts.value : acts.value.slice(0, RECENT)).map(({ id, action, by, at, version, about, until, why }) => ({
    id, action, actor_name: by, at, version, why,
    about: [...about.map((one) => asWritten(one[locale.value])), until && t('legal.closing.history.until', { date: day(until) })].filter(Boolean),
})));
/** Under the version it belongs to, once there has been more than one. */
const groups = computed(() => {
    const numbers = [...new Set(shown.value.map(({ version }) => version))];

    return numbers.map((number) => ({ number, title: numbers.length > 1 ? nameOf(number) : null, rows: shown.value.filter(({ version }) => version === number) }));
});
</script>

<template>
  <Tile v-if="versions.length > 0" :title="t('legal.closing.versions.title')" :wide="5">
    <RowList bare :rows="versions">
      <template #within="{ row }"><SignedOn :period="one.id" :number="row.number" /></template>
      <template #acts="{ row }">
        <UiButton v-if="mayPack" variant="secondary" size="sm" @click="dialog.ask(pack(row.number))">{{ t('legal.closing.versions.make') }}</UiButton>
      </template>
    </RowList>
    <NoteLine class="note-foot" :notes="[t('legal.closing.versions.note')]" />
  </Tile>

  <Tile :title="t('legal.closing.history.title')" :wide="versions.length > 0 ? 7 : 12">
    <ResourceState :resource="trail" :rows="6">
      <NothingYet v-if="acts.length === 0" :text="t('legal.closing.history.none')" />
      <div v-for="group in groups" :key="group.number" class="past">
        <h3 v-if="group.title">{{ group.title }}</h3>
        <RecordTrail :rows="group.rows" />
      </div>
      <UiButton v-if="shown.length < acts.length" variant="ghost" size="sm" @click="every = true">{{ t('legal.closing.showAll', { n: figure(acts.length) }) }}</UiButton>
      <ListNotes :notes="trail.data.value?.meta?.more ? [t('legal.closing.history.more')] : []" />
    </ResourceState>
    <NoteLine class="note-foot" :notes="[t('legal.closing.history.note')]" />
  </Tile>
</template>

<style scoped>
.past { padding-inline: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.past + .past { margin-block-start: var(--space-3); }
.past h3 { margin: 0; padding-block: var(--space-3) var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
</style>
