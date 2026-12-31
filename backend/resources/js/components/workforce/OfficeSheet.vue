<script setup>
/*
 * What a page of the center is narrowed to, chosen together and taken up only by the button, so that a
 * half chosen span of days asks nothing. It holds the filters the page follows and no other.
 */
import { computed, reactive, ref, useId } from 'vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiModal from '../UiModal.vue';
import UiSelect from '../UiSelect.vue';
import { inLocale } from '../../lib/bilingual.js';
import { RANGE_PRESETS, useFilterStore } from '../../stores/filters.js';
import { useWorkforceStore } from '../../stores/workforce.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    takes: { type: Array, required: true },
    /** The departments and roles of the office, a `useResource`: `{ data: { department: [{ value, name, name_ar }], role: […] } }`. */
    choices: { type: Object, required: true },
});
const emit = defineEmits(['close']);

const { t, locale } = useI18n();
const filters = useFilterStore();
const store = useWorkforceStore();
const id = useId();

const word = (key) => t(`workforce.shell.bar.${key}`);
const others = computed(() => props.takes.filter((name) => name !== 'days'));
const chosen = reactive(Object.fromEntries(others.value.map((name) => [name, String(store.valueOf(name) ?? '')])));
const days = reactive({ range: filters.range, start: filters.start ?? '', end: filters.end ?? '' });
const refusal = ref(null);

const isAsked = (name) => name !== 'entity';
const isKnown = computed(() => props.choices.data.value !== null);
const hasFailed = computed(() => ['error', 'offline', 'forbidden'].includes(props.choices.state.value));
const presets = computed(() => [...RANGE_PRESETS, 'custom'].map((value) => ({ value, label: t(`range.${value}`) })));

function optionsOf(name) {
    const known = name === 'entity' ? store.office.companies : props.choices.data.value?.data?.[name] ?? [];
    const named = known.map((one) => ({ value: String(one.value ?? one.id), label: inLocale(one, 'name', locale.value) }));
    // Something chosen before that the office no longer has is still what the page is narrowed by.
    const isGone = chosen[name] !== '' && !named.some(({ value }) => value === chosen[name]);

    return [{ value: '', label: word(`any.${name}`) }, ...named, ...(isGone ? [{ value: chosen[name], label: word('chosen') }] : [])];
}

const isNarrowed = computed(() => others.value.some((name) => chosen[name] !== ''));
function clear() {
    others.value.forEach((name) => { chosen[name] = ''; });
}

function apply() {
    const hasDays = props.takes.includes('days');
    const isWrong = hasDays && days.range === 'custom' && !(days.start && days.end && days.start <= days.end);
    refusal.value = isWrong ? word('daysWrong') : null;
    if (isWrong) return;

    store.narrow({
        ...(hasDays ? { days: { ...days } } : {}),
        ...Object.fromEntries(others.value.map((name) => [name, chosen[name] === '' ? null : name === 'entity' ? Number(chosen[name]) : chosen[name]])),
    });
    emit('close');
}
</script>

<template>
  <UiModal lightly open :title="word('shownFor')" @close="$emit('close')">
    <form :id="`${id}-form`" class="sheet" @submit.prevent="apply">
      <UiField v-for="name in others" :key="name" :label="word(`filters.${name}`)" :for-id="`${id}-${name}`">
        <UiSelect :id="`${id}-${name}`" v-model="chosen[name]" :options="optionsOf(name)" :disabled="isAsked(name) && !isKnown" />
      </UiField>
      <template v-if="takes.includes('days')">
        <UiField :label="word('filters.days')" :for-id="`${id}-days`" :error="refusal">
          <UiSelect :id="`${id}-days`" v-model="days.range" :options="presets" />
        </UiField>
        <div v-if="days.range === 'custom'" class="sheet__two">
          <UiField :label="word('filters.from')" :for-id="`${id}-from`"><UiInput :id="`${id}-from`" v-model="days.start" type="date" /></UiField>
          <UiField :label="word('filters.to')" :for-id="`${id}-to`"><UiInput :id="`${id}-to`" v-model="days.end" type="date" /></UiField>
        </div>
      </template>
      <p v-if="hasFailed && others.some(isAsked)" class="sheet__failed" role="alert">
        {{ word('choicesFailed') }}
        <UiButton size="sm" variant="ghost" @click="choices.load()">{{ t('app.retry') }}</UiButton>
      </p>
    </form>
    <template #footer>
      <UiButton v-if="others.length > 0" variant="ghost" :disabled="!isNarrowed" @click="clear">{{ word('clear') }}</UiButton>
      <UiButton variant="primary" type="submit" :form="`${id}-form`" @click.prevent="apply">{{ word('apply') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.sheet { display: grid; gap: var(--space-3); }
.sheet__two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3); }
.sheet__failed { margin: 0; color: var(--text-3); font-size: var(--type-1); }
</style>
