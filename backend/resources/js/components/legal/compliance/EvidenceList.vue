<script setup>
/*
 * The documents something rests on, by version. A document that has been replaced since is still
 * shown, and says so: what was looked at then is not what is on file now.
 */
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import UiButton from '../../UiButton.vue';
import { api } from '../../../api/client.js';
import { useI18n } from '../../../i18n/index.js';
import { said } from '../../../lib/compliance.js';
import { saveResponse } from '../../../lib/download.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** `[{ id, document, version, replaced_since, note, linked_at }]` */
    evidence: { type: Array, required: true },
    entity: { type: Number, required: true },
    mayRemove: { type: Boolean, default: false },
});
defineEmits(['remove']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const fetching = ref(null);

async function download(document) {
    fetching.value = document.id;
    try {
        const response = await api.raw(`/legal/entities/${props.entity}/documents/${document.id}/download`);
        await saveResponse(response, document.title);
    } catch {
        ui.toast(t('legal.compliance.evidence.notDownloaded'), 'danger');
    } finally {
        fetching.value = null;
    }
}
</script>

<template>
  <ul class="files">
    <li v-for="one in evidence" :key="one.id" class="file">
      <div class="file__what">
        <span v-if="one.document?.withheld" class="file__name">{{ t('legal.compliance.evidence.titleWithheld') }}</span>
        <router-link v-else-if="one.document && router.hasRoute('legal.document')" :to="{ name: 'legal.document', params: { document: one.document.id }, query: { entity } }" class="file__name"><bdi>{{ said(one.document, locale, 'title') }}</bdi></router-link>
        <bdi v-else class="file__name">{{ said(one.document, locale, 'title') }}</bdi>
        <span class="file__about">
          <span>{{ t('legal.compliance.evidence.version', { n: formatNumber(one.version, { locale }) }) }}</span>
          <span v-if="one.linked_at">{{ t('legal.compliance.evidence.addedOn', { date: formatDate(one.linked_at, locale) }) }}</span>
          <bdi v-if="one.note">{{ one.note }}</bdi>
        </span>
        <span v-if="one.replaced_since" class="file__warning">{{ t('legal.compliance.evidence.replaced') }}</span>
        <span v-if="one.document && !one.document.bytes_available" class="file__warning">{{ t('legal.compliance.evidence.noFile') }}</span>
      </div>
      <span class="file__do">
        <UiButton v-if="one.document?.bytes_available && auth.can('legal.manage_documents')" size="sm" variant="ghost" :loading="fetching === one.document.id" @click="download(one.document)">
          {{ t('legal.compliance.evidence.download') }}
        </UiButton>
        <UiButton v-if="mayRemove" size="sm" variant="ghost" @click="$emit('remove', one)">{{ t('legal.compliance.evidence.remove') }}</UiButton>
      </span>
    </li>
  </ul>
</template>

<style scoped>
.files { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.file { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.file__what { flex: 1 1 16rem; min-width: 0; }
.file__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.file__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.file__warning { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.file__do { display: inline-flex; gap: var(--space-1); }
.file__do:empty { display: none; }
</style>
