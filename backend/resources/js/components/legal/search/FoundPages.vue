<script setup>
/*
 * Pages that were found by themselves: how many wait for somebody leads, and under it stands what each is, who publishes there and
 * how it was read.
 *
 * Each says that it is only observed, and nothing is decided from a line of a list: whoever takes one up
 * or sets it aside opens it first.
 */
import { computed, useId } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { counted, inOneLine, said } from '../../../lib/legalDuty.js';
import { lawSearch as api } from '../../../api/endpoints.js';
import { SEEN_TONES } from '../../../lib/legalSources.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`legal.lawSearch.found.${key}`, values);
const field = useId();
const STATES = ['observed', 'taken_up', 'set_aside'];

const { filters, asked, set } = useAddressFilters(['found', 'topic', 'page', 'per_page']);
const state = computed(() => (STATES.includes(filters.value.found) ? filters.value.found : 'observed'));
const question = computed(() => {
    const { found, ...rest } = asked.value;

    return { ...props.within, ...rest, state: state.value };
});
const list = useCompanyResource((signal) => api.found(question.value, signal), () => JSON.stringify(question.value));
const meta = computed(() => list.data.value?.meta ?? null);
const subjects = computed(() => [{ value: '', label: words('anySubject') }, ...(meta.value?.subjects ?? []).map((one) => ({ value: one.code, label: said(one, locale.value) }))]);

const day = (value) => formatDate(value, locale.value);
const by = (key, { name, at }) => t(`legal.lawSearch.one.${key}`, { name: name ? asWritten(name) : t('legal.source.somebody'), when: formatDateTime(at, locale.value) });

/** One with no title of its own goes by its address, and that stands beneath it already. */
const nameOf = (one) => {
    const name = inLocale(one, 'name', locale.value) ?? one.title ?? one.url;

    return /^https?:\/\//i.test(name) ? new URL(one.url).host : name;
};

const rows = computed(() => (list.data.value?.data ?? []).map((one) => ({
    key: one.id,
    name: nameOf(one),
    to: { name: 'legal.source', params: { source: one.id } },
    about: [
        inOneLine([inLocale(one.jurisdiction, 'name', locale.value), one.authority && inLocale(one.authority, 'name', locale.value), one.topic_name && said(one.topic_name, locale.value)], locale.value),
        inOneLine([words('foundOn', { date: day(one.found_at) }), said(one.how, locale.value)], locale.value),
        one.not_read && words('notRead', { why: said(one.not_read, locale.value) }),
        one.open_changes > 0 && { text: tn('legal.lawSearch.found.changesWaiting', one.open_changes), tone: 'danger' },
        one.taken_up_at && by('takenUpBy', { name: one.taken_up_by, at: one.taken_up_at }),
        one.set_aside && by('setAsideBy', { name: one.set_aside.by, at: one.set_aside.at }),
    ],
    quote: one.set_aside?.why,
    state: t(`legal.lawSearch.found.states.${STATES.find((code) => code === one.review_state.code) ?? state.value}`),
    tone: SEEN_TONES[state.value],
    url: one.url,
})));

const nothing = computed(() => {
    if (filters.value.topic || Object.keys(props.within).length > 0) return words('noneNarrowed');

    return state.value === 'observed' ? words('noneYet') : words(state.value === 'taken_up' ? 'noneTakenUp' : 'noneSetAside');
});
</script>

<template>
  <Tile rank="lead" :title="words('title')" :wide="12" class="found">
    <template #acts><SegmentedTabs :model-value="state" :options="STATES.map((value) => ({ value, label: t(`legal.lawSearch.found.states.${value}`) }))" :aria-label="words('stateLabel')" @update:model-value="set({ found: $event === 'observed' ? '' : $event, page: '' })" /></template>
    <p v-if="meta?.total != null" class="found__count"><FigureText :metric="counted(meta.total)" kind="count" /></p>
    <p class="found__note">{{ words('note') }}</p>
  </Tile>
  <Sheet>
    <SheetPart :title="t(`legal.lawSearch.found.states.${state}`)">
      <template v-if="meta" #acts><UiField :label="t('legal.place.subject')" :for-id="field" class="subject"><UiSelect :id="field" :model-value="filters.topic" :options="subjects" @update:model-value="set({ topic: $event, page: '' })" /></UiField></template>
      <ResourceState :resource="list" :rows="6">
        <RowList v-if="rows.length > 0" :rows="rows" bare>
          <template #within="{ row }"><p class="where"><bdi dir="ltr">{{ row.url }}</bdi></p></template>
        </RowList>
        <NothingYet v-else :text="nothing"><slot v-if="state === 'observed'" name="empty" /></NothingYet>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event, page: '' })" />
      </ResourceState>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.found__count, .found__note { margin: 0; }
.found__count { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.found__note { max-inline-size: 70ch; margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.subject { inline-size: 240px; max-inline-size: 100%; }
.where { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
</style>
