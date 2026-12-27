<script setup>
/*
 * Whether a risk is over: asked by one person, agreed by another, and then closed.
 *
 * What the second person agrees to is the evidence as it stood. When it has moved since, the answer
 * no longer covers it and the page says so instead of offering to close. Whoever took a confirmed breach
 * out of what is critical neither asks for its closing nor closes it.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { legal, risks as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { formatDate, formatDateTime, formatList } from '../../../lib/format.js';
import { choices, nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risk: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();

const CLOSED_AS = ['resolved', 'accepted', 'withdrawn'];
const closure = computed(() => props.risk.closure);
const asking = ref(false);
const refusing = ref(false);

const named = (state) => t(`legal.risk.remediation.${state}`);
const on = (moment) => formatDateTime(moment, locale.value);

/** What must be on file first and is not. */
const missing = computed(() => {
    const kinds = new Set(props.risk.evidence.map((item) => item.kind));

    return props.risk.required_closure_documents.filter((kind) => !kinds.has(kind)).map((kind) => t(`legal.risk.evidenceKind.${kind}`));
});

const sentence = computed(() => {
    const { state, close_as: as, asked_by: by, asked_at: at, decided_by: judge, decided_at: judged, expires_at: until } = closure.value;
    const asked = { by: by ? nameIn(by) : t('legal.risk.closingWords.somebody'), date: on(at), as: as ? named(as) : '' };

    if (state === 'closed') return t('legal.risk.closingWords.closed', { as: named(props.risk.remediation_state), date: formatDate(props.risk.closed_at, locale.value) });
    if (state === 'waiting') return t('legal.risk.closingWords.waiting', asked);
    if (state === 'approved') return t('legal.risk.closingWords.approved', { by: nameIn(judge), date: on(judged), until: until ? on(until) : '' });
    if (state === 'refused') return t('legal.risk.closingWords.refused', { by: nameIn(judge), date: on(judged) });
    if (state === 'lapsed') return t('legal.risk.closingWords.lapsed');

    return t('legal.risk.closingWords.notAsked');
});

const isYours = computed(() => props.mayWrite && !closure.value.you_lowered_it);
const mayAsk = computed(() => isYours.value && (['not_asked', 'refused', 'lapsed'].includes(closure.value.state) || closure.value.moved !== null) && closure.value.state !== 'closed');
const mayClose = computed(() => isYours.value && closure.value.state === 'approved' && closure.value.moved === null);
const mayAnswer = computed(() => closure.value.may_decide && closure.value.state === 'waiting' && closure.value.moved === null);

const fields = computed(() => [
    { key: 'close_as', type: 'choice', label: t('legal.risk.closingWords.as'), options: choices(props.risk.may_move_to.filter((state) => CLOSED_AS.includes(state)), t, 'legal.risk.remediation'), required: true, wide: true },
    { key: 'note', type: 'long', label: t('legal.risk.closingWords.why'), required: true },
]);

const act = async (request) => { if (await run(request)) emit('changed'); };
const approve = () => act(() => legal.approveRequest(closure.value.approval_id, { seen_digest: closure.value.payload_digest }));
const close = () => act(() => api.close(props.risk.legal_entity_id, props.risk.id, closure.value.approval_id));
</script>

<template>
  <div class="closing">
    <p class="closing__state">{{ sentence }}</p>
    <blockquote v-if="closure.note" class="closing__words" dir="auto">{{ closure.note }}</blockquote>
    <p v-else-if="closure.note_withheld" class="closing__quiet">{{ t('legal.risk.closingWords.noteWithheld') }}</p>
    <p v-if="closure.decision_note" class="closing__state">{{ t('legal.risk.closingWords.answered', { note: closure.decision_note }) }}</p>
    <p v-if="closure.moved" class="closing__moved">{{ t(`legal.risk.closingWords.moved.${closure.moved}`) }}</p>
    <p v-if="closure.state === 'waiting' && closure.you_asked && !closure.moved" class="closing__quiet">{{ t('legal.risk.closingWords.yours') }}</p>
    <p v-if="mayWrite && closure.you_lowered_it && closure.state !== 'closed'" class="closing__quiet">{{ t('legal.risk.closingWords.youLowered') }}</p>
    <p v-if="mayAsk && missing.length > 0" class="closing__quiet">{{ t('legal.risk.closingWords.missing', { documents: formatList(missing, locale) }) }}</p>

    <div v-if="mayAsk || mayClose || mayAnswer" class="closing__acts">
      <UiButton v-if="mayClose" :loading="busy" @click="close">{{ t('legal.risk.closingWords.close') }}</UiButton>
      <template v-if="mayAnswer">
        <UiButton :loading="busy" @click="approve">{{ t('legal.risk.closingWords.agree') }}</UiButton>
        <UiButton variant="secondary" @click="refusing = true">{{ t('legal.risk.closingWords.refuse') }}</UiButton>
      </template>
      <UiButton v-if="mayAsk" variant="secondary" @click="asking = true">{{ t('legal.risk.closingWords.ask') }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />

    <ActForm
      :open="asking"
      :title="t('legal.risk.closingWords.ask')"
      :action="t('legal.risk.closingWords.send')"
      :body="t('legal.risk.closingWords.askIntro')"
      :fields="fields"
      :send="(body) => api.askToClose(risk.legal_entity_id, risk.id, body)"
      :said="t('legal.risk.closingWords.asked')"
      @close="asking = false"
      @done="emit('changed')"
    />
    <ActForm
      :open="refusing"
      :title="t('legal.risk.closingWords.refuse')"
      :action="t('legal.risk.closingWords.refuse')"
      :fields="[{ key: 'note', type: 'long', label: t('legal.risk.closingWords.whyNot'), required: true }]"
      :send="(body) => legal.rejectRequest(closure.approval_id, { ...body, seen_digest: closure.payload_digest })"
      @close="refusing = false"
      @done="emit('changed')"
    />
  </div>
</template>

<style scoped>
.closing { display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.closing p { margin: 0; max-width: 46rem; }
.closing__state { color: var(--text); }
.closing__quiet { color: var(--text-muted); }
.closing__moved { font-weight: 500; color: var(--warning-text); }
.closing__words {
    margin: 0;
    max-width: 46rem;
    padding-inline-start: var(--space-3);
    color: var(--text);
    overflow-wrap: anywhere;
    border-inline-start: 2px solid var(--border-strong);
}
.closing__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-1); }
</style>
