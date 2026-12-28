<script setup>
/* Every review of an office, whoever looked: those that wait first, narrowed by how they stand, what they are and what was said. */
import { computed } from 'vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.list.${key}`, values);
const list = useWorkforceList((ask, params) => ask('/quality/reviews', params), ['state', 'kind', 'verdict', 'reviewer', 'made_by', 'order']);
const choicesOf = (key, words) => [{ value: '', label: word(`any.${key}`) }, ...(words ?? []).map((one) => ({ value: one.code, label: saidIn(one, locale.value) }))];
const selects = computed(() => {
    const choices = list.meta.value?.choices ?? {};
    const reviewer = list.filters.value.reviewer;

    return [
        { key: 'state', options: choicesOf('state', choices.states) }, { key: 'kind', options: choicesOf('kind', choices.kinds) }, { key: 'verdict', options: choicesOf('verdict', choices.verdicts) },
        { key: 'reviewer', options: [{ value: '', label: word('any.reviewer') }, { value: 'me', label: word('me') }, ...(reviewer && reviewer !== 'me' ? [{ value: reviewer, label: word('onePerson') }] : [])] },
    ];
});
/** What a link of another page narrowed it to, named by the first line there is. */
const only = computed(() => {
    const [first] = list.rows.value;
    const { made_by: maker, order } = list.filters.value;

    return [
        maker ? word('onlyOf', { name: inLocale(first?.made_by, 'name', locale.value) ?? word('oneEmployee') }) : null,
        order ? word('onlyWork', { title: first?.order.title ?? word('oneWork') }) : null,
    ].filter(Boolean);
});
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.reviews')" :subtitle="word('subtitle')">
    <QualityTabs />
    <div class="narrow">
      <UiField v-for="one in selects" :key="one.key" class="narrow__one" :label="word(`by.${one.key}`)" :for-id="`reviews-${one.key}`">
        <UiSelect :id="`reviews-${one.key}`" :model-value="list.filters.value[one.key]" :options="one.options" @update:model-value="(value) => list.set({ [one.key]: value })" />
      </UiField>
    </div>
    <p v-if="only.length > 0" class="only"><span v-for="line in only" :key="line"><bdi>{{ line }}</bdi></span><UiButton size="sm" @click="list.set({ made_by: '', order: '' })">{{ word('all') }}</UiButton></p>
    <WorkforceRegion :title="t('workforce.quality.pages.reviews')" quiet :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word(list.isNarrowed.value ? 'nothingFits' : 'none')" :rows="8">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ word('clear') }}</UiButton></template>
      <ReviewList :reviews="list.rows.value" />
      <TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.narrow { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-3) var(--space-4); max-width: 60rem; }
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
@media (max-width: 520px) { .narrow { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
