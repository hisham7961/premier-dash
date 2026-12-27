<script setup>
/* What would be told about a question, to oneself or to an employee: the very words, item by item, with what is taken out of them. Looking sends nothing. */
import { computed, ref } from 'vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import KnownRow from './KnownRow.vue';
import NothingYet from '../../legal/NothingYet.vue';
import QuestionForm from './QuestionForm.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `meta` of the list: the employees one may choose. */
    meta: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.memory.preview.${key}`);
const { filters, set } = useAddressFilters(['about', 'who', 'tongue']);
/** Chosen, and sent with the question: every look is written into the log. */
const who = ref(filters.value.who);
const tongue = ref(filters.value.tongue || locale.value);
const isAsked = computed(() => filters.value.about !== '');
const shown = useWorkforceResource(
    (ask) => ask('/knowledge/preview', { about: filters.value.about, deployment_id: filters.value.who, language: filters.value.tongue || locale.value }),
    { also: () => filters.value, ready: () => isAsked.value },
);
const told = computed(() => shown.data.value?.data ?? null);
const askers = computed(() => [{ value: '', label: word('self') }, ...(props.meta?.employees ?? []).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }))]);
const tongues = computed(() => ['ar', 'en'].map((value) => ({ value, label: word(`languages.${value}`) })));
const counted = (key, n) => tn(`workforce.memory.preview.${key}`, n, { n: formatNumber(n, { locale: locale.value }) });
const facts = computed(() => [
    { key: 'count', label: word('count'), value: counted('items', told.value.items.length), sentence: true },
    { key: 'length', label: word('length'), value: counted('size', told.value.characters), sentence: true },
    { key: 'class', label: word('class'), value: t(`workforce.memory.preview.classes.${told.value.classification}`), sentence: true },
    { key: 'names', label: word('names'), value: word(told.value.names_are_taken_out ? 'namesOut' : 'namesIn'), sentence: true },
]);
</script>

<template>
  <div class="part">
    <p class="lead">{{ word('subtitle') }}</p>
    <QuestionForm id="preview-about" :about="filters.about" :label="word('about')" :action="word('show')" :busy="isAsked && shown.state.value === 'loading'" @ask="set({ about: $event, who, tongue })">
      <UiField :label="word('who')" for-id="preview-who"><UiSelect id="preview-who" v-model="who" :options="askers" /></UiField>
      <UiField :label="word('language')" for-id="preview-tongue"><UiSelect id="preview-tongue" v-model="tongue" :options="tongues" /></UiField>
    </QuestionForm>
    <NothingYet v-if="!isAsked" :text="word('begin')" />
    <WorkforceRegion v-else :title="word('results')" :resource="shown" :is-empty="() => told.items.length === 0" :empty="told?.why_nothing ? word(`why.${told.why_nothing}`) : word('nothing')">
      <p class="unsent" role="status">{{ word('notSent') }}</p>
      <FactList class="facts" :facts="facts" />
      <ul class="items">
        <KnownRow v-for="one in told.items" :key="one.key" :known="{ ...one, text: one.as_told, text_ar: null }">
          <p v-if="one.flags.length > 0" class="note note--warns">{{ t('workforce.memory.flagged') }}</p>
          <p v-if="one.names_taken_out" class="note">{{ word('namesHere') }}</p>
        </KnownRow>
      </ul>
      <FoldedPart :label="word('whole')"><pre class="whole" dir="auto">{{ told.text }}</pre></FoldedPart>
    </WorkforceRegion>
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.lead { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.unsent { margin: 0 0 var(--space-3); padding: var(--space-3) var(--space-4); font-size: var(--type-1); font-weight: 500; color: var(--info-text); background: var(--info-tint); border-radius: var(--radius-sm); }
.facts { max-width: 46rem; margin-block-end: var(--space-4); }
.items { list-style: none; margin: 0 0 var(--space-4); padding: 0; background: var(--surface); border-radius: var(--radius-md); }
.note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note--warns { color: var(--warning-text); }
.whole { max-height: 32rem; margin: 0; padding: var(--space-4) var(--space-4); overflow: auto; font-family: inherit; font-size: var(--type-1); line-height: var(--leading-read); white-space: pre-wrap; overflow-wrap: anywhere; color: var(--text); background: var(--surface-sunken); border-radius: var(--radius-sm); }
</style>
