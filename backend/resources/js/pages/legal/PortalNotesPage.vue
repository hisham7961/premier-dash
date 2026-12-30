<script setup>
/*
 * What an adviser and the business wrote for one another under this engagement. The newest note is read first and large, with the two before
 * it; beside it, on lime, the next one is written and whoever will read it is named. What is older lies under the pair.
 */
import { computed } from 'vue';
import Gripping from '../../components/layout/Gripping.vue';
import NoteForm from '../../components/legal/advisors/NoteForm.vue';
import NoteTalk from '../../components/legal/advisors/NoteTalk.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import Tile from '../../components/layout/Tile.vue';
import { inLocale } from '../../lib/bilingual.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const mine = useMyEngagement();
const notes = mine.asks((entity, signal) => api.notes(entity, signal));
const rows = computed(() => notes.data.value?.data ?? []);
const meta = computed(() => notes.data.value?.meta ?? null);
const FIRST = 3;
const mark = (note, privileged) => api.markNote(mine.entityId.value, note, privileged);
const box = computed(() => ({
    mayMark: meta.value.may_mark,
    about: inLocale(meta.value.privileged_notes, 'text', locale.value),
    write: (body) => api.writeNote(mine.entityId.value, body),
    rows: 7,
    leads: true,
}));
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.notes')" :mine="mine" :resource="notes" form="step">
    <Tile v-if="rows.length === 0" rank="signal" :title="t('legal.portal.notes.next')" :wide="12">
      <p class="none">{{ t('legal.adviser.note.none') }}</p>
      <NoteForm v-bind="box" @changed="notes.load()">{{ t('legal.portal.notesBody') }}</NoteForm>
    </Tile>
    <Gripping v-else form="step">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.portal.notes.latest')" :wide="12" :grips="grips">
          <NoteTalk :notes="rows.slice(0, FIRST)" :may-mark="meta.may_mark" :mark="mark" leads @changed="notes.load()" />
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile rank="signal" :title="t('legal.portal.notes.next')" :wide="12" :grips="grips">
          <NoteForm v-bind="box" @changed="notes.load()">{{ t('legal.portal.notesBody') }}</NoteForm>
        </Tile>
      </template>
    </Gripping>
    <Tile v-if="rows.length > FIRST" :title="t('legal.portal.notes.before')" :wide="12">
      <NoteTalk :notes="rows.slice(FIRST)" :may-mark="meta.may_mark" :mark="mark" @changed="notes.load()" />
    </Tile>
  </PortalFrame>
</template>

<style scoped>
.none { margin: 0 0 var(--space-5); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
</style>
