<script setup>
/* What happened next in a case: the stage it has reached, and what has to be on record with it. */
import { computed } from 'vue';
import ActForm from '../ActForm.vue';
import { cases as api } from '../../../api/endpoints.js';
import { stageAsks } from '../../../lib/legalCase.js';
import { choices } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ open: { type: Boolean, default: false }, one: { type: Object, required: true } });
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();

const asks = ({ stage }) => stageAsks(props.one, stage);

const fields = computed(() => [
    { key: 'stage', type: 'choice', label: t('legal.case.move.stage'), options: choices(props.one.may_move_to, t, 'legal.risk.caseStage'), required: true, wide: true },
    { key: 'filed_on', type: 'date', label: t('legal.case.move.filedOn'), required: true, when: (values) => asks(values).filing },
    { key: 'reference', type: 'text', label: t('legal.case.reference'), when: (values) => asks(values).filing },
    { key: 'hearing_on', type: 'date', label: t('legal.case.move.hearingOn'), required: true, when: (values) => asks(values).hearing },
    { key: 'decision_on', type: 'date', label: t('legal.case.move.decidedOn'), required: true, when: (values) => asks(values).decision },
    { key: 'decision_document', type: 'text', label: t('legal.case.move.document'), when: (values) => asks(values).decision },
    { key: 'decision_summary', type: 'bothLong', label: t('legal.case.move.summary'), required: true, when: (values) => asks(values).decision },
    { key: 'action_deadline', type: 'date', label: t('legal.case.move.deadline'), hint: t('legal.case.move.deadlineHint'), when: (values) => asks(values).deadline },
]);
/** The stage is what is being told, so the box for it opens empty. */
const held = computed(() => ({ reference: props.one.reference, hearing_on: props.one.hearing_on, action_deadline: props.one.action_deadline }));
</script>

<template>
  <ActForm
    :open="open"
    :title="t('legal.case.move.title')"
    :action="t('legal.case.move.save')"
    :body="t('legal.case.move.body')"
    :fields="fields"
    :held="held"
    :send="(body) => api.move(one.legal_entity_id, one.id, body)"
    @close="emit('close')"
    @done="emit('done')"
  />
</template>
