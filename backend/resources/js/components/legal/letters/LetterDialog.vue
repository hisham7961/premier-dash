<script setup>
/*
 * Recording a letter: one an authority sent, or one of ours that answers none.
 *
 * One that arrived needs something that shows it did. That is the letter itself, or a delivery
 * receipt where nobody has a copy. The paper goes to the register first and the letter names it, and
 * what the paper asks for and by when is then read from it.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FormFields from '../FormFields.vue';
import ProofFields from './ProofFields.vue';
import { legal as api } from '../../../api/endpoints.js';
import { filed, isProof, noProof, provenBy } from '../../../lib/letterPapers.js';
import { nameOf } from '../../../lib/legalWords.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { useAct } from '../../../composables/useAct.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    entity: { type: Number, default: null },
});
const emit = defineEmits(['close', 'added']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, run, forget } = useAct();

const authorities = computed(() => words.read('authorities') ?? []);
const arrived = computed(() => values.value.direction !== 'outgoing');

const first = computed(() => [
    { key: 'direction', type: 'choice', label: t('legal.letter.direction.label'), start: 'incoming', options: words.read('letters')?.directions.map((key) => ({ value: key, label: t(`legal.letter.direction.${key}`) })) ?? [] },
    { key: 'classification', type: 'choice', label: t('legal.letter.kind'), required: true, options: words.options('letters', 'classifications', 'classification_labels') },
    { key: 'authority_id', type: 'choice', label: t('legal.letter.form.authority'), placeholder: t('legal.document.noAuthority'), options: authorities.value.map((row) => ({ value: row.id, label: nameOf(row, locale.value) })) },
    { key: 'received_on', type: 'date', label: t('legal.letter.form.received'), when: (held) => held.direction !== 'outgoing' },
    { key: 'subject', type: 'both', label: t('legal.letter.form.subject'), required: 'either' },
]);
const rest = computed(() => [
    { key: 'authority_reference', type: 'text', label: t('legal.letter.form.number') },
    { key: 'issued_on', type: 'date', label: t('legal.letter.form.issued') },
    { key: 'stated_amount', type: 'money', currency: 'stated_currency', label: t('legal.letter.form.amount') },
]);

const values = ref({});
const proof = ref(noProof());
const missing = ref([]);

watch(() => props.open, (open) => {
    if (!open) return;
    words.ensure('letters', 'documents', 'authorities');
    values.value = openWith([...first.value, ...rest.value]);
    proof.value = noProof();
    missing.value = [];
    forget();
}, { immediate: true });

/** What has to be known before the server is asked, said together and not one press at a time. */
const lacking = (letter) => [
    arrived.value && !isProof(proof.value) && t('legal.letter.form.choosePaper'),
    !letter.classification && t('legal.letter.form.chooseKind'),
    !letter.subject && !letter.subject_ar && t('legal.letter.form.needSubject'),
].filter(Boolean);

async function save() {
    const letter = sendable([...first.value, ...rest.value], values.value);
    missing.value = lacking(letter);
    if (missing.value.length > 0) return;

    const authority = authorities.value.find((row) => row.id === Number(letter.authority_id));
    if (authority) letter.jurisdiction_id = authority.jurisdiction_id;

    await run(async () => {
        const paper = (file) => filed(file, {
            classification: 'government_correspondence',
            title: letter.subject ?? letter.subject_ar,
            title_ar: letter.subject_ar ?? letter.subject,
            authority_id: letter.authority_id,
            jurisdiction_id: letter.jurisdiction_id,
            issued_on: letter.issued_on,
        }, (form) => api.addDocument(props.entity, form));

        if (proof.value.from === 'reference') Object.assign(letter, arrived.value ? await provenBy(proof.value, paper) : {});
        else if (isProof(proof.value)) letter.legal_document_id = (await provenBy(proof.value, paper)).proof_document_id;

        const { data } = await api.openLetter(props.entity, letter);
        emit('added', data);
    });
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.letter.record')"
    :action="t('legal.letter.form.save')"
    :body="t('legal.letter.form.body')"
    size="lg"
    :busy="busy"
    :refusals="missing.length > 0 ? missing : refusals"
    @close="emit('close')"
    @done="save"
  >
    <ProofFields v-if="entity !== null" v-model="proof" :entity="entity" :ways="arrived ? ['file', 'document', 'reference'] : ['file', 'document']" />
    <FormFields v-model="values" :fields="first" />
    <details class="more">
      <summary>{{ t('legal.letter.form.more') }}</summary>
      <FormFields v-model="values" class="more__fields" :fields="rest" />
    </details>
  </ActDialog>
</template>

<style scoped>
.more { font-size: var(--type-1); }
.more summary { padding-block: var(--space-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
.more summary:hover { color: var(--text); }
.more__fields { padding-block-start: var(--space-3); }
</style>
