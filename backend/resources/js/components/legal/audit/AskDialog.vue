<script setup>
/* Asking somebody to put a finding right in the source system. It becomes a task, and no more. */
import { computed, reactive, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { calledApart } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** Who may open this finding, and so may be asked. Null where it is given to nobody in particular. */
    people: { type: Array, default: null },
    /** `(payload) => Promise` */
    ask: { type: Function, required: true },
});
const emit = defineEmits(['close', 'asked']);

const { t } = useI18n();
const ui = useUiStore();
const { busy, refusals, run, forget } = useAct();
const id = useId();

const asked = reactive({ note: '', who: '', by: '' });
const who = computed(() => [
    { value: '', label: t('legal.audit.finding.nobody') },
    ...(props.people ?? []).map((person) => ({ value: person.id, label: calledApart(person) })),
]);

watch(() => props.open, () => {
    Object.assign(asked, { note: '', who: '', by: '' });
    forget();
});

async function send() {
    const payload = {
        note: asked.note,
        ...(asked.who ? { assign_to: Number(asked.who) } : {}),
        ...(asked.by ? { target_on: asked.by } : {}),
    };

    if (await run(() => props.ask(payload))) {
        ui.toast(t('legal.audit.finding.asked'), 'success');
        emit('asked');
    }
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.audit.finding.ask')"
    :body="t('legal.audit.finding.askBody')"
    :action="t('legal.audit.finding.ask')"
    :busy="busy"
    :refusals="refusals"
    :disabled="asked.note.trim() === ''"
    @close="emit('close')"
    @done="send"
  >
    <UiField :label="t('legal.audit.finding.note')" :for-id="`${id}-note`" required>
      <UiTextArea :id="`${id}-note`" v-model="asked.note" />
    </UiField>
    <UiField v-if="people !== null" :label="t('legal.audit.finding.who')" :for-id="`${id}-who`">
      <UiSelect :id="`${id}-who`" v-model="asked.who" :options="who" />
    </UiField>
    <UiField :label="t('legal.audit.finding.by')" :for-id="`${id}-by`">
      <UiInput :id="`${id}-by`" v-model="asked.by" type="date" />
    </UiField>
  </ActDialog>
</template>
