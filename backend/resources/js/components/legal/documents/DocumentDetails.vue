<script setup>
/* What the register says about a paper, and changing it. Only what was changed is sent. */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import DocumentFields from './DocumentFields.vue';
import FactGrid from '../FactGrid.vue';
import FactList from '../FactList.vue';
import Paper from '../Paper.vue';
import RefusalNote from '../RefusalNote.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { changedFields } from '../../../lib/documentUpload.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { kindText, nameOf } from '../../../lib/legalWords.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    document: { type: Object, required: true },
    /** It is the first thing of the page: a paper that never ends is known by what it is. */
    leads: { type: Boolean, default: false },
    grips: { type: Object, default: undefined },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, edit, forget, mayFile } = useDocumentActs(props, emit);

const acts = computed(() => (props.leads ? 'acts' : 'actions'));
const kind = computed(() => words.label('documents', 'category_labels', props.document.classification));

/** What the register holds about it. What nobody recorded is no fact: those are named together in one line under the others. */
const all = computed(() => {
    const paper = props.document;

    return [
        { key: 'kind', label: t('legal.document.kind'), value: kindText(paper, kind.value, t) },
        { key: 'reference', label: t('legal.document.field.reference'), value: paper.masked && paper.reference ? t('legal.document.file.withheld') : paper.reference },
        { key: 'issued', label: t('legal.document.field.issued'), value: paper.issued_on ? formatDate(paper.issued_on, locale.value) : null },
        {
            key: 'ends', label: t('legal.document.field.ends'), mayLack: true,
            value: paper.expires_on ? formatDate(paper.expires_on, locale.value) : null,
            note: paper.expires_on ? t(`legal.document.provenance.${paper.expiry_provenance}`) : null,
        },
        { key: 'country', label: t('legal.document.field.country'), value: nameOf(paper.jurisdiction, locale.value) },
        { key: 'authority', label: t('legal.document.authority'), value: nameOf(paper.authority, locale.value) },
    ];
});
const facts = computed(() => all.value.filter(({ value }) => value));
/** A paper that never ends lacks no last day. */
const unsaid = computed(() => all.value.filter(({ value, mayLack }) => !value && !mayLack).map(({ label }) => label));

const editing = ref(false);
const fields = ref({});
const before = () => Object.fromEntries(['classification', 'title', 'title_ar', 'reference', 'issued_on', 'expires_on', 'jurisdiction_id', 'authority_id']
    .map((name) => [name, props.document[name] ?? '']));
const changes = computed(() => changedFields(before(), fields.value));
const named = computed(() => String(fields.value.title ?? '').trim() !== '' && String(fields.value.title_ar ?? '').trim() !== '');

function open() {
    forget();
    fields.value = before();
    editing.value = true;
}
async function save() {
    if (Object.keys(changes.value).length === 0 || await edit(changes.value)) editing.value = false;
}
</script>

<template>
  <component :is="leads ? Tile : Paper" :title="t('legal.document.details')" v-bind="leads ? { rank: 'lead', wide: 12, grips } : {}">
    <template #[acts]>
      <UiButton v-if="mayFile && !document.masked && !document.drafted_as" size="sm" variant="ghost" @click="open">{{ t('legal.document.edit') }}</UiButton>
    </template>
    <component :is="leads ? FactGrid : FactList" :facts="facts" />
    <p v-if="unsaid.length > 0" class="unsaid">{{ t('legal.record.particulars.blank', { fields: formatList(unsaid, locale) }) }}</p>
    <UiButton
      v-if="document.classification_is_suggested && !document.bytes_discarded_at && mayFile"
      class="kind"
      size="sm"
      variant="secondary"
      :loading="busy && !editing"
      @click="edit({ classification: document.classification })"
    >{{ t('legal.document.confirmKind') }}</UiButton>
    <RefusalNote v-if="!editing" :reasons="refusals" />
  </component>

  <ActDialog :open="editing" :title="t('legal.document.edit')" :action="t('app.save')" :busy="busy" :refusals="refusals" :disabled="!named" @close="editing = false" @done="save">
    <DocumentFields v-model="fields" />
  </ActDialog>
</template>

<style scoped>
.kind { margin-block-start: var(--space-2); }
.unsaid { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
