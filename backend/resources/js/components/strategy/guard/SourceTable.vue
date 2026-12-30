<script setup>
/*
 * The data a guardian looked at. What most of them share, the same standing read at the same time, is one sentence with their names; a row of its
 * own is only for one that differs: behind, failed, never read, or read at another time.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { SOURCE_TONES } from '../../../lib/strategy/guard.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ sources: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardians.${key}`, values);
/** The server's words for a source stand inside sentences too, so they begin small. Here they begin a cell. */
const opening = (said) => sentenceOf(said, locale.value).replace(/^\p{L}/u, (first) => first.toUpperCase());
const sameAs = (one) => [one.state, one.last_read, one.read_back_to].join('|');
/** Those that are read and share when: at least three, or they are rows like the others. */
const usual = computed(() => {
    const groups = Map.groupBy ? [...Map.groupBy(props.sources.filter(({ state }) => state === 'read'), sameAs).values()] : [];
    const most = groups.sort((one, other) => other.length - one.length)[0] ?? [];

    return most.length > 2 ? most : [];
});
const differ = computed(() => props.sources.filter((one) => !usual.value.includes(one)));
const columns = computed(() => [
    { key: 'name', label: word('source'), primary: true }, { key: 'state', label: word('state') },
    { key: 'read', label: word('read') }, ...(differ.value.some((one) => one.read_back_to) ? [{ key: 'from', label: word('from') }] : []),
]);
const rows = computed(() => differ.value.map((one) => ({
    id: one.source, name: opening(one.name), state: opening(one.state_said), tone: SOURCE_TONES[one.state] ?? 'neutral',
    read: one.last_read ? formatDateTime(one.last_read, locale.value) : word('neverRead'), from: one.read_back_to ? formatDate(one.read_back_to, locale.value) : t('strategy.parts.notKnown'),
})));
const together = computed(() => [
    tn('strategy.guard.guardians.sourcesRead', usual.value.length, { at: usual.value[0].last_read ? formatDateTime(usual.value[0].last_read, locale.value) : word('neverRead') }),
    usual.value[0].read_back_to ? word('knownFrom', { day: formatDate(usual.value[0].read_back_to, locale.value) }) : null,
].filter(Boolean).join(' '));
</script>

<template>
  <div class="data">
    <div v-if="usual.length > 0" class="data__usual"><p><strong>{{ isolateFigures(together) }}</strong></p><p>{{ inOneLine(usual.map((one) => sentenceOf(one.name, locale)), locale) }}</p></div>
    <DataTable v-if="rows.length > 0 || usual.length === 0" :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'" :empty-text="word('noSources')">
      <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
    </DataTable>
  </div>
</template>

<style scoped>
.data__usual { padding: var(--space-2) var(--table-inset, 0px) var(--space-4); }
.data__usual p { margin: 0; max-width: 60rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text-2); }
.data__usual strong { font-weight: var(--weight-name); color: var(--text); }
</style>
