<script setup>
/* What to compare with the rules of its own time, and over which past periods. */
import { computed, reactive, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { audit as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { toApiDate } from '../../../lib/format.js';
import { goesOnAlone, lengthsFor, SUBJECTS } from '../../../lib/legalAudit.js';

const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['close', 'begun']);

const { t } = useI18n();
const { entityId } = useLegalEntity();
const { busy, refusals, run, forget } = useAct();
const id = useId();

const asked = reactive({ subject: SUBJECTS[0], frequency: 'quarter', from: '', to: '' });
const subjects = computed(() => SUBJECTS.map((value) => ({ value, label: t(`legal.audit.law.subject.${value}`) })));
const lengths = computed(() => lengthsFor(asked.subject).map((value) => ({ value, label: t(`legal.audit.law.by.${value}`) })));

watch(() => props.open, (open) => {
    if (open) Object.assign(asked, { subject: SUBJECTS[0], frequency: 'quarter', from: '', to: toApiDate(new Date()) });
    forget();
});

async function begin() {
    let made = null;

    const done = await run(async () => {
        made = await api.startComparison(entityId.value, {
            subject: asked.subject,
            ...(lengths.value.length > 0 ? { frequency: asked.frequency } : {}),
            to: asked.to,
            ...(asked.from ? { from: asked.from } : {}),
        });
    });

    if (done) emit('begun', made.data);
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.audit.law.compare')"
    :body="t('legal.audit.law.compareBody')"
    :action="t('legal.audit.law.compare')"
    :busy="busy"
    :refusals="refusals"
    :disabled="asked.to === ''"
    @close="emit('close')"
    @done="begin"
  >
    <UiField :label="t('legal.audit.law.what')" :hint="goesOnAlone(asked.subject) ? t('legal.audit.law.goesOnAlone') : null" :for-id="`${id}-what`">
      <UiSelect :id="`${id}-what`" v-model="asked.subject" :options="subjects" />
    </UiField>
    <UiField v-if="lengths.length > 0" :label="t('legal.audit.law.frequency')" :for-id="`${id}-by`">
      <UiSelect :id="`${id}-by`" v-model="asked.frequency" :options="lengths" />
    </UiField>
    <UiField :label="t('legal.audit.law.from')" :hint="t('legal.audit.law.fromHint')" :for-id="`${id}-from`">
      <UiInput :id="`${id}-from`" v-model="asked.from" type="date" />
    </UiField>
    <UiField :label="t('legal.audit.law.to')" :for-id="`${id}-to`" required>
      <UiInput :id="`${id}-to`" v-model="asked.to" type="date" />
    </UiField>
  </ActDialog>
</template>
