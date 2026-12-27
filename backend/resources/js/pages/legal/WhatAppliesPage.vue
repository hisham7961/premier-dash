<script setup>
/*
 * One company's duties: whether each applies, what its rule was told, the version that answered and
 * the text behind it. A duty opens on its own page, with its evidence.
 *
 * What was asked about, a place or an activity, narrows every count. An answer and a subject only
 * narrow the list, so that what nobody can decide stays in sight.
 */
import { computed, shallowRef, watch } from 'vue';
import AddDuty from '../../components/legal/duty/AddDuty.vue';
import AnsweredDuties from '../../components/legal/duty/AnsweredDuties.vue';
import DiscoveryTabs from '../../components/legal/duty/DiscoveryTabs.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import UncoveredSubjects from '../../components/legal/duty/UncoveredSubjects.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { counted, optionsOf, said } from '../../lib/legalDuty.js';
import { goneThrough, isGoneThrough, OTHER_ANSWERS } from '../../lib/whatApplies.js';

const { t, tn, locale } = useI18n();
const { entityId } = useLegalEntity();

const NARROWS = ['answer', 'topic'];
const list = useLegalList((entity, params, signal) => api.whatAppliesTo(entity, params, signal), NARROWS, ['place', 'activity']);
const { filters, meta } = list;

/** What is true of the company whatever the list is narrowed to stays on screen while it is. */
const about = shallowRef(null);
watch(list.resource.data, (answer) => { if (answer) about.value = answer.data; }, { immediate: true });
watch(entityId, () => { about.value = null; });

const counts = computed(() => about.value.counts);
const rows = computed(() => list.resource.data.value?.data.rows ?? []);
const cleared = Object.fromEntries(NARROWS.map((name) => [name, undefined]));

const covers = computed(() => [
    tn('legal.applies.ofAll', counts.value.in_all),
    t('legal.applies.goneThroughOn', { when: goneThrough(about.value.pass, { t, locale: locale.value }) }),
    t('legal.duty.judgedOn', { date: formatDate(about.value.today, locale.value) }),
].map(isolateFigures));

const strip = computed(() => [...OTHER_ANSWERS, 'by_a_person'].map((key) => ({
    key,
    label: t(`legal.applies.counts.${key}`),
    metric: counted(counts.value[key]),
    kind: 'count',
    to: key !== 'by_a_person' && counts.value[key] > 0 ? { ...list.address({ answer: key, topic: undefined }), hash: '#duties' } : undefined,
})));

const menus = computed(() => [
    { key: 'answer', label: t('legal.duty.applies'), options: [{ value: '', label: t('legal.applies.anyAnswer') }, ...optionsOf(['yes', ...OTHER_ANSWERS], t, 'legal.duty.applicability')] },
    { key: 'topic', label: t('legal.duty.subject'), options: [{ value: '', label: t('legal.duty.anySubject') }, ...optionsOf(about.value.topics.map(({ key }) => key), t, 'legal.topic')] },
]);

/** Why there is nothing: nothing in this place, nobody has looked, or no rule here asks anything of it. */
const nothing = computed(() => {
    if (counts.value.in_all > 0) return null;
    if (about.value.company.is_planned) return { state: 'empty', title: t('legal.applies.planned'), body: t('legal.applies.plannedBody') };
    if (list.viewed.value) return { state: 'empty', body: t('legal.view.nothing') };
    if (!isGoneThrough(about.value.pass)) return { state: 'unknown', title: t('legal.applies.notGone'), body: t('legal.applies.notGoneBody') };

    return { state: 'unknown', title: t('legal.applies.noneFound'), body: t('legal.applies.noneFoundBody') };
});

const notes = computed(() => ['howCounted', 'howSeveral', 'howUnknown', 'howOften'].map((key) => t(`legal.applies.${key}`)));
</script>

<template>
  <LegalPage :title="t('legal.applies.oneTitle')" :subtitle="t('legal.applies.oneSubtitle')" entity :follows="['place', 'activity']">
    <template v-if="entityId" #actions><AddDuty :entity="entityId" /></template>
    <DiscoveryTabs />
    <ResourceState v-if="about === null" :resource="list.resource" :rows="6" />
    <template v-else>
      <StateBlock v-if="nothing" v-bind="nothing" :retryable="false" />
      <template v-else>
        <div class="head">
          <LeadFigure :label="t('legal.applies.counts.yes')" :metric="counted(counts.yes)" kind="count">
            <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
          </LeadFigure>
          <FigureStrip :figures="strip" />
        </div>

        <PageSection id="duties" :title="t('legal.duty.list')">
          <template v-if="list.narrowed(NARROWS) > 0" #actions>
            <router-link :to="list.address(cleared)" class="clear">{{ t('legal.frame.clearFilters') }}</router-link>
          </template>
          <FilterBar class="menus">
            <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`applies-${menu.key}`">
              <UiSelect :id="`applies-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
            </UiField>
          </FilterBar>
          <ResourceState :resource="list.resource">
            <StateBlock v-if="rows.length === 0" state="empty" :body="t('legal.duty.noneMatch')" :retryable="false" />
            <AnsweredDuties v-else :duties="rows" />
            <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
          </ResourceState>
        </PageSection>
      </template>

      <PageSection v-if="about.not_worked_out.length > 0" :title="t('legal.applies.notWorkedOut')" :subtitle="t('legal.applies.notWorkedOutBody')">
        <ul class="stopped"><li v-for="one in about.not_worked_out" :key="one.en">{{ said(one, locale) }}</li></ul>
      </PageSection>

      <PageSection v-if="about.unspoken.places.length > 0" :title="t('legal.duty.uncovered')" :subtitle="said(about.unspoken.note, locale)">
        <UncoveredSubjects :places="about.unspoken.places" />
      </PageSection>

      <ExplainNotes :notes="notes" />
    </template>
  </LegalPage>
</template>

<style scoped>
.head { display: grid; gap: var(--space-3); }
.covers { margin: 0; padding: 0; list-style: none; }
.menus { max-width: 26rem; margin-block-end: var(--space-3); }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.stopped {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.stopped li { padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.stopped li + li { border-block-start: 1px solid var(--border); }
</style>
