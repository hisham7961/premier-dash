<script setup>
/* The page in view, made as a file again and again: what it is asked now is what every file is asked. */
import { computed, ref } from 'vue';
import ScheduleFields from '../ScheduleFields.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { FILTERS } from '../../lib/enterprise/filters.js';
import { OF_A_VIEW, planFrom, planned } from '../../lib/reportSchedule.js';
import { refusalsOf } from '../../lib/refusals.js';
import { reportSchedules } from '../../api/endpoints.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    told: { type: Object, required: true },
    /** What the page was asked, in the words of its address. */
    asked: { type: Object, required: true },
    formats: { type: Array, required: true },
});
const { t, locale } = useI18n();
const ui = useUiStore();
const isOpen = ref(false);
const isBusy = ref(false);
const title = computed(() => sentenceOf(props.told.view.title, locale.value));
const plan = ref(planFrom());

/** Without the page of its rows: a file has all of them. */
const question = computed(() => Object.fromEntries(['range', 'start', 'end', 'against', 'currency', 'tax_basis', 'sort', ...FILTERS].filter((name) => ![undefined, null, ''].includes(props.asked[name])).map((name) => [name, props.asked[name]])));

function open() {
    plan.value = planFrom(null, { name: title.value, formats: props.formats });
    isOpen.value = true;
}

async function save() {
    isBusy.value = true;
    try {
        await reportSchedules.create({ ...planned(plan.value), report: OF_A_VIEW, view: props.told.view.key, companies: props.told.asked.companies.map(({ id }) => id), question: question.value, enabled: true });
        ui.toast(t('reports.scheduleSaved'), 'success');
        isOpen.value = false;
    } catch (error) {
        ui.toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        isBusy.value = false;
    }
}
</script>

<template>
  <UiButton variant="ghost" size="sm" @click="open">{{ t('enterprise.ground.plan') }}</UiButton>
  <UiModal :open="isOpen" :title="t('reports.scheduleTitle')" @close="isOpen = false">
    <p class="plan__what">{{ t('reports.scheduleNote', { report: title }) }}</p>
    <ScheduleFields v-model="plan" :formats="formats" />
    <template #footer>
      <UiButton variant="ghost" @click="isOpen = false">{{ t('app.cancel') }}</UiButton>
      <UiButton variant="primary" :loading="isBusy" :disabled="!plan.name.trim()" @click="save">{{ t('app.save') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.plan__what { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
