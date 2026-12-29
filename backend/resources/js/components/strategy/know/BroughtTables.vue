<script setup>
/* Tables somebody brought in, and the way to bring another. Nothing is taken from one before a person looked at it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowCounts from './RowCounts.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const opened = useOpened('import');
const word = (key, more) => t(`strategy.know.imports.${key}`, more);
const list = useStrategyList((ask, params) => ask('/evidence-imports', params), [], { under: 'tables' });
const dialog = useDialog((answer) => opened.open(answer.data.id));

const bring = () => dialog.ask({
    title: word('bringTitle'), body: word('bringBody'), action: word('bringAct'), said: null,
    fields: [
        { key: 'kind', type: 'choice', required: true, label: word('kind'), options: know.optionsOf('import_kinds') },
        { key: 'file', type: 'file', required: true, label: word('file'), hint: word('fileHint'), accept: '.csv,.xlsx' },
    ],
    send: ({ kind, file }) => { const form = new FormData(); form.append('kind', kind); form.append('file', file); return api.post('/evidence-imports', form); },
});

/** A table that was read waits for somebody to look; the others are over. */
const rows = computed(() => [...list.rows.value].sort((one, other) => (other.state === 'read') - (one.state === 'read')).map((one) => ({
    key: one.id, to: opened.at(one.id), name: one.file_name, isOpen: one.state === 'read', state: know.nameOf('import_states', one.state), counts: one.counts,
    line: formatFacts([know.nameOf('import_kinds', one.kind), one.brought_by?.name ? asWritten(one.brought_by.name) : null, formatDateTime(one.brought_at, locale.value)], locale.value),
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <template #actions><UiButton size="sm" @click="bring">{{ word('bring') }}</UiButton></template>
    <div class="tables">
      <Tile v-for="one in rows" :key="one.key" :rank="one.isOpen && one.key === rows[0].key ? 'signal' : null" :title="one.state" :wide="12">
        <p class="name"><router-link :to="one.to"><bdi>{{ one.name }}</bdi></router-link></p>
        <p class="line">{{ isolateFigures(one.line) }}</p>
        <template v-if="one.counts" #foot><RowCounts :counts="one.counts" /></template>
      </Tile>
    </div>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.tables { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4); }
.tables > :deep(*) { grid-column: auto; }
.name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.name a { color: inherit; text-decoration: none; }
.name a:hover { text-decoration: underline; }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
