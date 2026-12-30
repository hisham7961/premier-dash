<script setup>
/*
 * Finishing a piece of work: what was done, and the paper that shows it, one already here or a new
 * one from whoever may file papers.
 *
 * Neither has to be given unless the work asks for it. Most work is simply done.
 */
import { computed, ref, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ProofFields from '../letters/ProofFields.vue';
import UiField from '../../UiField.vue';
import UiSwitch from '../../UiSwitch.vue';
import UiTextArea from '../../UiTextArea.vue';
import { filed, isProof, noProof, provenBy } from '../../../lib/letterPapers.js';
import { legal as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    /** What the button says. */
    action: { type: String, required: true },
    body: { type: String, default: null },
    /** Whose papers can show it. Work of no legal entity is finished in words alone. */
    entity: { type: Number, default: null },
    /** It is not finished before something is said or shown. */
    needed: { type: Boolean, default: false },
    /** `({ completion_note?, completion_document_id? }) => Promise` */
    send: { type: Function, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, run, forget } = useAct();
const id = useId();

const note = ref('');
const shown = ref(false);
const proof = ref(null);
const ways = computed(() => (useAuthStore().can('legal.manage_documents') ? ['document', 'file'] : ['document']));

watch(() => props.open, () => {
    [note.value, shown.value, proof.value] = ['', false, { ...noProof(), from: 'document' }];
    forget();
}, { immediate: true });
watch(shown, (on) => on && words.ensure('documents'));

const ready = computed(() => (shown.value ? isProof(proof.value) : !props.needed || note.value.trim() !== ''));

const file = (one) => filed(one, {}, (form) => api.addDocument(props.entity, form));

async function finish() {
    const done = await run(async () => {
        const said = note.value.trim();
        const paper = shown.value ? (await provenBy(proof.value, file)).proof_document_id : null;

        await props.send({
            ...(said ? { completion_note: said } : {}),
            ...(paper ? { completion_document_id: paper } : {}),
        });
    });
    if (done) emit('done');
}
</script>

<template>
  <ActDialog :open="open" :title="title" :action="action" :body="body" :busy="busy" :refusals="refusals" :missing="!ready" @close="emit('close')" @done="finish">
    <slot />
    <UiField :label="t('legal.inbox.doneNote')" :for-id="`${id}-note`" :required="needed && !shown">
      <UiTextArea :id="`${id}-note`" v-model="note" />
    </UiField>
    <template v-if="entity !== null">
      <UiSwitch v-model="shown" :label="t('legal.inbox.donePaper')" />
      <ProofFields v-if="shown" v-model="proof" :entity="entity" :ways="ways" />
    </template>
  </ActDialog>
</template>
