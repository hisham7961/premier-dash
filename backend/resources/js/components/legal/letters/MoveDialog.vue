<script setup>
/*
 * Recording that something happened to a letter: it was sent, received, refused, accepted, closed.
 *
 * What an authority did is recorded with something that shows it. Sending is recorded against the
 * approval of these exact words, after a person has sent the letter by other means.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ProofFields from './ProofFields.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { eventsOf } from '../../../lib/letterSteps.js';
import { filed, isProof, noProof, provenBy } from '../../../lib/letterPapers.js';
import { subjectOf } from '../../../lib/legalWords.js';
import { legal as api } from '../../../api/endpoints.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useLetterActs } from './useLetterActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    letter: { type: Object, required: true },
    /** Recording that it was sent, which has its own wording and needs the approval. */
    sending: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'changed']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, run, forget, here } = useLetterActs(props, emit);

const options = computed(() => eventsOf(props.letter).map((to) => ({ value: to, label: t(`legal.letter.move.to.${to}`) })));
const to = ref('');
/** What we do to it ourselves, where nothing else is open: the window and its button are called as the press that opened it. */
const act = computed(() => (!props.sending && options.value.length === 1 && ['closed', 'withdrawn'].includes(options.value[0].value) ? options.value[0].label : null));
const note = ref('');
const proof = ref(noProof());

watch(() => props.open, (open) => {
    if (!open) return;
    words.ensure('letters', 'documents');
    to.value = props.sending ? 'sent' : options.value[0]?.value ?? '';
    note.value = '';
    proof.value = noProof();
    forget();
}, { immediate: true });

const external = computed(() => (words.read('letters')?.external_states ?? []).includes(to.value));
const body = computed(() => {
    if (props.sending) return t('legal.letter.send.body');

    return { closed: t('legal.letter.move.closeBody'), withdrawn: t('legal.letter.move.withdrawBody') }[to.value] ?? t('legal.letter.move.needsProof');
});

const paper = (file) => filed(file, { jurisdiction_id: props.letter.jurisdiction_id, authority_id: props.letter.authority_id },
    (form) => api.addDocument(props.letter.legal_entity_id, form));

async function save() {
    const done = await run(async () => api.moveLetter(...here(), {
        to: to.value,
        ...(props.sending ? { approval_id: props.letter.approval.id } : {}),
        ...(external.value ? await provenBy(proof.value, paper) : {}),
        ...(note.value.trim() ? { note: note.value.trim() } : {}),
    }));
    if (done) emit('close');
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="act ?? t(sending ? 'legal.letter.send.record' : 'legal.letter.move.title')"
    :action="act ?? t('legal.letter.move.save')"
    :about="subjectOf(letter, locale)"
    :body="body"
    :busy="busy"
    :refusals="refusals"
    :missing="external && !isProof(proof)"
    @close="emit('close')"
    @done="save"
  >
    <UiField v-if="!sending && options.length > 1" :label="t('legal.letter.move.what')" for-id="move-to">
      <UiSelect id="move-to" v-model="to" :options="options" />
    </UiField>
    <p v-else-if="!sending && !act" class="only">{{ options[0]?.label }}</p>
    <ProofFields v-if="external" v-model="proof" :entity="letter.legal_entity_id" />
    <UiField :label="t('legal.letter.move.note')" for-id="move-note">
      <UiInput id="move-note" v-model="note" dir="auto" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.only { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); }
</style>
