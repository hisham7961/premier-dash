<script setup>
/* The records one paper belongs to. A licence can be the evidence for a duty and part of a case. */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import Paper from '../Paper.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiSwitch from '../../UiSwitch.vue';
import { legal as api } from '../../../api/endpoints.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const opens = useOpenable();
const { busy, refusals, act, unlink, forget, mayFile } = useDocumentActs(props, emit);

const nameOf = (record) => (record.masked ? t('legal.document.links.withheld') : inLanguage(locale.value, record.title, record.title_ar));

/* What tells one record from another: its number, or the day it falls on. */
const besides = ({ detail }) => (/^\d{4}-\d{2}-\d{2}$/.test(detail ?? '') ? formatDate(detail, locale.value) : detail);

const adding = ref(false);
const chosen = ref({});
const targets = useResource((signal) => api.documentLinkTargets(props.document.legal_entity_id, chosen.value.kind, signal));
const kinds = computed(() => (words.read('documents')?.link_kinds ?? []).map((kind) => ({ value: kind, label: t(`legal.document.linkKind.${kind}`) })));
const records = computed(() => (targets.data.value?.data ?? []).map((record) => ({
    value: record.record_id,
    label: inOneLine([nameOf(record), besides(record)], locale.value),
})));

function open() {
    forget();
    chosen.value = { kind: '', record_id: '', note: '', as_evidence: false };
    adding.value = true;
}
watch(() => chosen.value.kind, (kind) => {
    targets.clear();
    chosen.value.record_id = '';
    if (kind) targets.load();
});

async function link() {
    const { kind, record_id: record, note, as_evidence: evidence } = chosen.value;
    const payload = { kind, record_id: Number(record), note: note || null, ...(kind === 'obligation' && evidence ? { as_evidence: true } : {}) };

    if (await act('links', payload)) adding.value = false;
}

const removing = ref(null);
function remove(link) {
    removing.value = link.id;

    return unlink(link.id);
}
</script>

<template>
  <Paper :title="t('legal.document.links.title')">
    <template #actions>
      <UiButton v-if="mayFile" size="sm" variant="ghost" @click="open">{{ t('legal.document.links.add') }}</UiButton>
    </template>
    <p v-if="document.links.length === 0" class="none">{{ t('legal.document.links.none') }}</p>
    <ul v-else class="links">
      <li v-for="link in document.links" :key="link.id">
        <div class="links__what">
          <span class="links__kind">{{ t(`legal.document.linkKind.${link.kind}`) }}</span>
          <router-link v-if="opens(link.page)" :to="link.page"><bdi>{{ nameOf(link) }}</bdi></router-link>
          <bdi v-else class="links__name">{{ nameOf(link) }}</bdi>
          <bdi v-if="link.detail" class="links__more">{{ besides(link) }}</bdi>
          <bdi v-if="link.note" class="links__more">{{ link.note }}</bdi>
        </div>
        <UiButton v-if="mayFile" size="sm" variant="ghost" :loading="busy && removing === link.id" @click="remove(link)">{{ t('legal.document.links.remove') }}</UiButton>
      </li>
    </ul>
    <RefusalNote v-if="!adding" :reasons="refusals" />
  </Paper>

  <ActDialog
    :open="adding"
    :title="t('legal.document.links.add')"
    :action="t('legal.document.links.save')"
    size="sm"
    :busy="busy"
    :refusals="refusals"
    :missing="!chosen.record_id"
    @close="adding = false"
    @done="link"
  >
    <UiField :label="t('legal.document.links.kind')" for-id="link-kind">
      <UiSelect id="link-kind" v-model="chosen.kind" :placeholder="t('legal.document.links.chooseKind')" :options="kinds" />
    </UiField>
    <ResourceState v-if="chosen.kind" :resource="targets" :rows="1">
      <p v-if="records.length === 0" class="none">{{ t('legal.document.links.empty') }}</p>
      <UiField v-else :label="t('legal.document.links.record')" for-id="link-record" required>
        <UiSelect id="link-record" v-model="chosen.record_id" :placeholder="t('legal.document.links.choose')" :options="records" />
      </UiField>
    </ResourceState>
    <UiSwitch v-if="chosen.kind === 'obligation'" v-model="chosen.as_evidence" :label="t('legal.document.links.evidence')" />
    <UiField :label="t('legal.document.links.note')" for-id="link-note">
      <UiInput id="link-note" v-model="chosen.note" dir="auto" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.links { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.links li {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-2);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.links li:last-child { border-block-end: 0; }
.links__what { display: grid; min-width: 0; line-height: var(--leading-body); }
.links__kind, .links__more { font-size: var(--type-1); color: var(--text-muted); overflow-wrap: anywhere; }
.links__what a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.links__name { font-weight: var(--weight-word); overflow-wrap: anywhere; }
</style>
