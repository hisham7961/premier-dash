<script setup>
/* What an adviser and the business wrote for one another under this engagement. */
import { computed } from 'vue';
import NotesPart from '../../components/legal/advisors/NotesPart.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import { inLocale } from '../../lib/bilingual.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const mine = useMyEngagement();
const notes = mine.asks((entity, signal) => api.notes(entity, signal));
const meta = computed(() => notes.data.value?.meta ?? null);
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.notes')" :mine="mine" :resource="notes">
    <p class="about">{{ t('legal.portal.notesBody') }}</p>
    <NotesPart
      :notes="notes.data.value.data"
      :may-mark="meta.may_mark"
      :about="inLocale(meta.privileged_notes, 'text', locale)"
      :write="(body) => api.writeNote(mine.entityId.value, body)"
      :mark="(note, privileged) => api.markNote(mine.entityId.value, note, privileged)"
      @changed="notes.load()"
    />
  </PortalFrame>
</template>

<style scoped>
.about { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
