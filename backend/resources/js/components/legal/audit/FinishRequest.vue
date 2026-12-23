<script setup>
/* Finishing the work a finding opened, from the page of the finding. */
import FinishWork from '../work/FinishWork.vue';
import { legal as board, legalWork as own } from '../../../api/endpoints.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** The work of one request, or null while nothing is being finished. */
    task: { type: Object, default: null },
    entity: { type: Number, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();

/** Whoever runs the board finishes any of it, and whoever was given it their own. */
const send = (body) => (auth.can('legal.manage_obligations') ? board.updateTask : own.progress)(props.task.id, { state: 'done', ...body });

function done() {
    ui.toast(t('legal.audit.finding.finished'), 'success');
    emit('done');
}
</script>

<template>
  <FinishWork
    :open="task !== null"
    :title="t('legal.audit.finding.finish')"
    :action="t('legal.audit.finding.finish')"
    :body="t('legal.audit.finding.finishBody')"
    :entity="entity"
    :send="send"
    @close="emit('close')"
    @done="done"
  />
</template>
