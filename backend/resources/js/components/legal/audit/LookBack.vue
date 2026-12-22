<script setup>
/* From which day to look back over a company's books. */
import { computed, ref, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { audit as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate } from '../../../lib/format.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    companyId: { type: Number, required: true },
    /** The entity's own formation date, where one is recorded. */
    formedOn: { type: String, default: null },
});
const emit = defineEmits(['close', 'begun']);

const { t, locale } = useI18n();
const { entityId } = useLegalEntity();
const { busy, refusals, run, forget } = useAct();
const id = useId();
const from = ref('');

watch(() => props.open, () => { from.value = ''; forget(); });

const hint = computed(() => (props.formedOn === null
    ? t('legal.audit.years.fromEarliest')
    : t('legal.audit.years.fromFormation', { date: formatDate(props.formedOn, locale.value) })));

async function begin() {
    const asked = { company_id: props.companyId, span: 'history', ...(from.value ? { from: from.value } : {}) };

    if (await run(() => api.startRun(entityId.value, asked))) emit('begun');
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.audit.years.lookBackTitle')"
    :body="t('legal.audit.years.lookBackBody')"
    :action="t('legal.audit.years.lookBack')"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="begin"
  >
    <UiField :label="t('legal.audit.years.from')" :hint="hint" :for-id="id">
      <UiInput :id="id" v-model="from" type="date" />
    </UiField>
  </ActDialog>
</template>
