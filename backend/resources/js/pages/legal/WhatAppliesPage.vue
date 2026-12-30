<script setup>
/*
 * One company's duties: how many apply as one bar of all answers, and beside it what is missing for the ones nobody can decide,
 * with the way to where it is recorded. Then the list: the day of each, what its rule was told, the version that answered and the
 * text behind it. A duty opens on its own page, with its evidence.
 *
 * What was asked about, a place or an activity, narrows every count. An answer and a subject only
 * narrow the list, so that what nobody can decide stays in sight.
 */
import { computed, shallowRef, watch } from 'vue';
import AddDuty from '../../components/legal/duty/AddDuty.vue';
import AnswerBar from '../../components/legal/duty/AnswerBar.vue';
import AnswerKey from '../../components/legal/duty/AnswerKey.vue';
import AnsweredDuties from '../../components/legal/duty/AnsweredDuties.vue';
import DiscoveryTabs from '../../components/legal/duty/DiscoveryTabs.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import UncoveredSubjects from '../../components/legal/duty/UncoveredSubjects.vue';
import WhatWouldSettle from '../../components/legal/duty/WhatWouldSettle.vue';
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

const counts = computed(() => about.value?.counts);
const rows = computed(() => list.resource.data.value?.data.rows ?? []);
const cleared = Object.fromEntries(NARROWS.map((name) => [name, undefined]));

const covers = computed(() => [
    tn('legal.applies.ofAll', counts.value.in_all),
    t('legal.applies.goneThroughOn', { when: goneThrough(about.value.pass, { t, locale: locale.value }) }),
    t('legal.duty.judgedOn', { date: formatDate(about.value.today, locale.value) }),
].map(isolateFigures));

const withAnswer = (answer) => ({ ...list.address({ answer, topic: undefined }), hash: '#duties' });
/** Kept while the list is narrowed: what is missing for the ones nobody can decide does not depend on what is looked at. */
const undecided = shallowRef([]);
watch([rows, counts], () => {
    const found = rows.value.filter(({ answer }) => answer === 'unknown');
    if (found.length > 0 || counts.value?.unknown === 0) undecided.value = found.length >= undecided.value.length || counts.value?.unknown < undecided.value.length ? found : undecided.value;
}, { immediate: true });
watch(entityId, () => { undecided.value = []; });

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
        <Gripping form="step" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('legal.applies.counts.yes')" :wide="12" :grips="grips">
              <div class="told">
                <p class="count"><FigureText class="big" :metric="counted(counts.yes)" kind="count" /></p>
                <ul class="covers"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
              </div>
              <AnswerBar big :counts="counts" :most="counts.in_all" />
              <AnswerKey :counts="counts" :to="withAnswer" />
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile :hue="counts.unknown > 0 ? 'amber' : null" :title="t('legal.applies.counts.unknown')" :wide="12" :grips="grips">
              <p class="count"><FigureText class="big" :metric="counted(counts.unknown)" kind="count" /></p>
              <WhatWouldSettle v-if="undecided.length > 0" class="settle" :duties="undecided" />
            </Tile>
          </template>
        </Gripping>

        <Sheet id="duties">
          <SheetPart :title="t('legal.duty.list')">
            <template v-if="list.narrowed(NARROWS) > 0" #acts>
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
          </SheetPart>
        </Sheet>
      </template>

      <Sheet v-if="about.not_worked_out.length + about.unspoken.places.length > 0">
        <SheetPart v-if="about.not_worked_out.length > 0" :title="t('legal.applies.notWorkedOut')" :note="t('legal.applies.notWorkedOutBody')">
          <ul class="stopped"><li v-for="one in about.not_worked_out" :key="one.en">{{ said(one, locale) }}</li></ul>
        </SheetPart>
        <SheetPart v-if="about.unspoken.places.length > 0" :title="t('legal.duty.uncovered')" :note="said(about.unspoken.note, locale)">
          <UncoveredSubjects :places="about.unspoken.places" />
        </SheetPart>
      </Sheet>

      <ExplainNotes :notes="notes" />
    </template>
  </LegalPage>
</template>

<style scoped>
.told { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin-block-end: var(--space-5); }
.count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.covers { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.settle { margin-block-start: var(--space-4); }
.menus { margin-block-end: var(--space-3); }
.clear { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
.stopped { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
