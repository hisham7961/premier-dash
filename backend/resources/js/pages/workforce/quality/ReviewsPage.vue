<script setup>
/*
 * Every review of an office on its day, in the hue of what was said; beside the count what waits for the reader. Then the reviews themselves,
 * those that wait before those that were given, narrowed by how they stand, what they are, what was said and who looks.
 */
import { computed, ref } from 'vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ReviewDays from '../../../components/workforce/quality/ReviewDays.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useComing } from '../../../composables/useComing.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`workforce.quality.list.${key}`, values);
const NAMES = ['state', 'kind', 'verdict', 'reviewer', 'made_by', 'order'];
const list = useWorkforceList((ask, params) => ask('/quality/reviews', params), NAMES);
const { rows, meta, filters } = list;
const isComing = useComing(list.resource);

/** The drawing holds the last fifty of whatever the list is narrowed to, whichever of its pages is read. */
const MOST = 50;
const narrowed = computed(() => Object.fromEntries(NAMES.filter((name) => filters.value[name]).map((name) => [name, filters.value[name]])));
const drawing = useWorkforceResource((ask) => ask('/quality/reviews', { ...narrowed.value, per_page: MOST }), { also: () => narrowed.value });
const drawn = computed(() => drawing.data.value?.data ?? []);
const drawnOf = computed(() => ((drawing.data.value?.meta?.total ?? 0) > MOST ? isolateFigures(word('drawnLast', { n: formatNumber(MOST, { locale: locale.value }) })) : word('drawn')));
/** One that does not answer keeps no place: in a hand the reviews would wait for it. */
const isDrawingComing = useComing(drawing);
const near = ref([]);

const own = useWorkforceResource((ask) => ask('/quality/reviews', { state: 'waiting', reviewer: 'me', per_page: MOST }));
const isOwnComing = useComing(own);
const isOwn = computed(() => filters.value.state === 'waiting' && filters.value.reviewer === 'me');
const exception = computed(() => {
    const total = own.data.value?.meta?.total ?? null;
    if (isOwn.value || (total === null ? !isOwnComing.value : total === 0)) return null;
    const first = own.data.value?.data.at(-1);

    return { key: 'mine', label: t('workforce.quality.overview.mine'), held: total, lens: 'mine', first: first ? { name: first.order.title ?? t('workforce.quality.review.noTitle'), note: isolateFigures(t('workforce.quality.review.askedAt', { when: formatDateTime(first.asked_at, locale.value) })) } : null };
});
const lenses = computed(() => ['all', 'waiting', 'given', 'withdrawn'].map((key) => ({ key, label: word(`lens.${key}`) })));
const choose = (lens) => list.set(lens === 'mine' ? { state: 'waiting', reviewer: 'me', kind: '', verdict: '' } : { state: lens === 'all' ? '' : lens });

const choicesOf = (key, words) => [{ value: '', label: word(`any.${key}`) }, ...(words ?? []).map((one) => ({ value: one.code, label: saidIn(one, locale.value) }))];
const selects = computed(() => {
    const choices = meta.value?.choices ?? {};
    const { reviewer } = filters.value;
    const named = rows.value.find((one) => one.reviewer?.id === reviewer)?.reviewer;

    return [
        { key: 'kind', options: choicesOf('kind', choices.kinds) }, { key: 'verdict', options: choicesOf('verdict', choices.verdicts) },
        { key: 'reviewer', options: [{ value: '', label: word('any.reviewer') }, { value: 'me', label: word('me') }, ...(reviewer && reviewer !== 'me' ? [{ value: reviewer, label: inLocale(named, 'name', locale.value) ?? word('onePerson') }] : [])] },
    ];
});
/** What a link of another page narrowed it to, named by the first line there is. */
const only = computed(() => {
    const [first] = rows.value;
    const { made_by: maker, order } = filters.value;

    return [
        maker ? word('onlyOf', { name: inLocale(first?.made_by, 'name', locale.value) ?? word('oneEmployee') }) : null,
        order ? word('onlyWork', { title: first?.order.title ?? word('oneWork') }) : null,
    ].filter(Boolean);
});
/** Those that wait, those that were given, those nobody needs any longer: each kind under the word of the server. */
const groups = computed(() => [...Map.groupBy(rows.value, ({ state }) => state.code).values()].map((some) => ({ key: some[0].state.code, name: saidIn(some[0].state, locale.value), reviews: some })));
</script>

<template>
  <WorkforcePage parted :title="t('workforce.quality.pages.reviews')" :subtitle="word('subtitle')">
    <QualityTabs />
    <NothingYet v-if="list.isFirst.value" shape="rows" :text="word('none')"><OpenableLink to="/workforce/work">{{ t('workforce.work.result.toWork') }}</OpenableLink></NothingYet>
    <Register v-else :label="t('workforce.quality.pages.reviews')" :noun="t('workforce.quality.pages.reviews')" :held="meta?.total ?? null" :exception="exception" :drawn="drawnOf" opening="beside" :coming="isComing || isDrawingComing" :stands="316" :lenses="lenses" :on="filters.state || 'all'" @lens="choose">
      <template v-if="drawn.length > 0" #drawing><ReviewDays v-model:near="near" :reviews="drawn" :reader="`u${auth.user?.id}`" /></template>
      <template #bar>
        <FilterBar :clear="list.isNarrowed.value ? list.clear : null">
          <UiField v-for="one in selects" :key="one.key" :label="word(`by.${one.key}`)" :for-id="`reviews-${one.key}`">
            <UiSelect :id="`reviews-${one.key}`" :model-value="filters[one.key]" :options="one.options" @update:model-value="(value) => list.set({ [one.key]: value })" />
          </UiField>
        </FilterBar>
      </template>
      <p v-if="only.length > 0" class="only"><span v-for="line in only" :key="line"><bdi>{{ line }}</bdi></span><UiButton size="sm" @click="list.set({ made_by: '', order: '' })">{{ word('all') }}</UiButton></p>
      <ResourceState :resource="list.resource" :rows="8">
        <NothingYet v-if="rows.length === 0" class="none" :text="word(list.isNarrowed.value ? 'nothingFits' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('clear') }}</UiButton></NothingYet>
        <template v-else>
          <section v-for="group in groups" :key="group.key" class="group" :aria-label="group.name">
            <h2>{{ group.name }}</h2>
            <ReviewList :reviews="group.reviews" :said="['state']" :near="near" once two />
          </section>
        </template>
      </ResourceState>
      <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
  </WorkforcePage>
</template>

<style scoped>
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; padding: var(--space-3) var(--table-inset); font-size: var(--type-1); line-height: var(--leading-body); }
.none { background: none; }
.group { padding-block: var(--space-5) var(--space-4); }
.group + .group { border-block-start: 1px solid var(--line); }
.group h2 { margin: 0 0 var(--space-2); padding-inline: var(--table-inset); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
