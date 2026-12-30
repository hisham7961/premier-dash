<script setup>
/* Writing what a paper really says, where the reading got it wrong. */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { figureTyped } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The value being corrected, or null while the dialog is closed. */
    row: { type: Object, default: null },
    readAs: { type: String, default: null },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'corrected']);

const { t } = useI18n();

const typed = ref({});
/** Which of a value's parts a person writes: a number, a day, a name, a period in its three parts, or an amount with its currency. */
const part = computed(() => ['date', 'days', 'amount', 'number', 'name'].find((name) => props.row?.value?.[name] !== undefined) ?? 'number');
const ready = computed(() => String(typed.value[part.value] ?? '').trim() !== '');

watch(() => props.row, (row) => {
    if (row) typed.value = { day_type: 'unstated', runs_from: 'unstated', ...row.value };
}, { immediate: true });

const DAY_TYPES = ['calendar', 'working', 'unstated'];
const STARTS = ['receipt', 'issue', 'unstated'];
const listed = (keys, family) => keys.map((key) => ({ value: key, label: t(`legal.document.${family}.${key}`) }));

const written = (name) => String(typed.value[name] ?? '').trim();

function done() {
    if (part.value === 'days') return emit('corrected', { days: Number(typed.value.days), day_type: typed.value.day_type, runs_from: typed.value.runs_from });
    if (part.value === 'amount') return emit('corrected', { amount: figureTyped(typed.value.amount), currency: written('currency').toUpperCase() });

    return emit('corrected', { [part.value]: written(part.value) });
}
</script>

<template>
  <ActDialog
    :open="row !== null"
    :title="t('legal.document.values.correctTitle')"
    :action="t('legal.document.values.confirm')"
    size="sm"
    :busy="busy"
    :refusals="refusals"
    :missing="!ready"
    @close="emit('close')"
    @done="done"
  >
    <template v-if="row">
      <p class="as">
        <span>{{ t('legal.document.values.asRead') }}</span>
        <bdi>{{ readAs }}</bdi>
      </p>
      <template v-if="part === 'days'">
        <UiField :label="t('legal.document.values.days')" for-id="correct-days" required>
          <UiInput id="correct-days" v-model="typed.days" inputmode="numeric" numeric />
        </UiField>
        <UiField :label="t('legal.document.values.dayType')" for-id="correct-type">
          <UiSelect id="correct-type" v-model="typed.day_type" :options="listed(DAY_TYPES, 'dayType')" />
        </UiField>
        <UiField :label="t('legal.document.values.runsFrom')" for-id="correct-from">
          <UiSelect id="correct-from" v-model="typed.runs_from" :options="listed(STARTS, 'runsFrom')" />
        </UiField>
      </template>
      <UiField v-else-if="part === 'amount'" :label="t('legal.document.values.shouldBe')" for-id="correct-amount" required>
        <div class="money">
          <UiInput id="correct-amount" v-model="typed.amount" inputmode="decimal" numeric />
          <UiInput v-model="typed.currency" dir="ltr" maxlength="3" :aria-label="t('legal.frame.currency')" />
        </div>
      </UiField>
      <UiField v-else :label="t('legal.document.values.shouldBe')" for-id="correct-value" required>
        <UiInput id="correct-value" v-model="typed[part]" :type="part === 'date' ? 'date' : 'text'" dir="auto" />
      </UiField>
    </template>
  </ActDialog>
</template>

<style scoped>
.as { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.as bdi { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.money { display: grid; grid-template-columns: minmax(0, 1fr) 5rem; gap: var(--space-2); }
</style>
