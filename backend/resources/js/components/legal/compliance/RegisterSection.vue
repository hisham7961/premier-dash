<script setup>
/*
 * One register: its entries, the ones that need somebody first, and a way to add another. Over every
 * company at once each entry names its own and is opened under it.
 *
 * What is wrong with an entry is printed under its name, in the sentence the server found, because a
 * colour on a word says that something is wrong and never what.
 *
 * What narrows a register stands in the address under its own name. Several share a page, and a
 * reader who comes back from an entry finds each of them as they left it.
 */
import { computed, watch } from 'vue';
import DataTable from '../../DataTable.vue';
import HiddenByOpening from '../HiddenByOpening.vue';
import EntryDates from './EntryDates.vue';
import FilterBar from '../FilterBar.vue';
import LeftOut from '../LeftOut.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../SearchField.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useLegalList } from '../../../composables/useLegalList.js';
import { useI18n } from '../../../i18n/index.js';
import { choicesFrom, entryName, entrySummary, pagerOf, recordPlace, referenceOf, said, toneOf } from '../../../lib/compliance.js';
import { companyOf, withCompany } from '../../../lib/everyCompany.js';
import { formatList, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    /** The register as the server declares it. */
    kind: { type: Object, required: true },
    /** How many entries it has, whatever became of them, before anything narrows it. */
    held: { type: Number, required: true },
    workspace: { type: String, required: true },
    mayWrite: { type: Boolean, default: false },
    /** Counts up when something was written, so the entries are asked for again. */
    version: { type: Number, default: 0 },
});
defineEmits(['add']);

const { t, locale } = useI18n();
const { entityId } = useLegalEntity();
const words = computed(() => ({ t, locale: locale.value }));

/** Only a register too long to read at a glance offers a search. */
const LONG = 10;

/* A list of choices that describes a person is in no address and in no filter. */
const CHOICES = props.kind.fields.filter(({ type, personal }) => type === 'choice' && !personal);
const NARROWS = ['status', ...CHOICES.map(({ key }) => key)];

function question({ ended, ...asked }) {
    const isChoice = (name) => CHOICES.some(({ key }) => key === name);

    return {
        kind: props.kind.key,
        per_page: 25,
        include_ended: ended ? 1 : null,
        ...Object.fromEntries(Object.entries(asked).map(([name, value]) => [isChoice(name) ? `filter[${name}]` : name, value])),
    };
}

const register = useLegalList(
    (whose, asked, signal) => api.records(whose, question(asked), signal),
    ['search', 'ended', ...NARROWS], ['place', 'activity', 'form'], { several: true, under: props.kind.key, opens: { ended: 1 } },
);
const { resource: entries, rows, filters, every, viewed } = register;
watch(() => props.version, () => entries.load());

const meta = computed(() => entries.data.value?.meta ?? {});
const pager = computed(() => (every.value ? meta.value : pagerOf(meta.value)));
const narrowed = computed(() => register.narrowed(['search', ...NARROWS]) > 0);

const menus = computed(() => [
    { key: 'status', label: t('legal.compliance.report.status'), options: choicesFrom(props.kind.statuses, locale.value) },
    ...CHOICES.map((field) => ({ key: field.key, label: said(field, locale.value), options: choicesFrom(field.options, locale.value) })),
]);

const columns = computed(() => withCompany([
    { key: 'label', label: said(props.kind, locale.value), primary: true },
    { key: 'standing', label: t('legal.compliance.stands') },
    { key: 'dates', label: t('legal.compliance.dates') },
    { key: 'owner', label: t('legal.compliance.form.owner') },
], every.value, t('legal.frame.company')));

/** What has ended is counted for one company. Over several, it is only said that there is some. */
const showEnded = computed(() => {
    if (every.value) return (meta.value.companies ?? []).some(({ counts }) => counts.ended > 0) ? t('legal.compliance.showEndedOfEvery') : null;

    return meta.value.ended > 0 ? t('legal.compliance.showEnded', { n: formatNumber(meta.value.ended, { locale: locale.value }) }) : null;
});

function wrong(record) {
    const names = Object.fromEntries(props.kind.fields.map((field) => [field.key, said(field, locale.value)]));

    return [
        ...record.findings.map((finding) => (locale.value === 'ar' ? finding.ar : finding.en)),
        ...(record.missing.length > 0 ? [t('legal.compliance.stillMissing', { fields: formatList(record.missing.map((key) => names[key] ?? key), locale.value) })] : []),
    ];
}
</script>

<template>
  <div>
    <PageSection :title="said(kind, locale, 'plural')" framed>
      <template v-if="narrowed || (mayWrite && !every)" #actions>
        <UiButton v-if="narrowed" size="sm" variant="ghost" @click="register.clear()">{{ t('legal.frame.clearFilters') }}</UiButton>
        <UiButton v-if="mayWrite && !every" size="sm" @click="$emit('add', kind)">{{ t('legal.compliance.addTo') }}</UiButton>
      </template>
      <div v-if="held > 1" class="find">
        <FilterBar :hidden="register.narrowed(NARROWS)">
          <SearchField v-if="held > LONG" :id="`${kind.key}-search`" :model-value="filters.search" :label="t('legal.compliance.search')" @update:model-value="register.set({ search: $event })" />
          <template #more>
            <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`${kind.key}-${menu.key}`">
              <UiSelect :id="`${kind.key}-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" :placeholder="t('legal.compliance.report.every')" @update:model-value="register.set({ [menu.key]: $event })" />
            </UiField>
          </template>
        </FilterBar>
      </div>
      <ResourceState :resource="entries" :rows="3">
        <HiddenByOpening v-if="register.hidden.value > 0" :list="register" :opens-with="t('legal.view.notEnded')" />
        <DataTable v-else :columns="columns" :rows="rows" :empty-text="t(narrowed ? 'legal.compliance.noMatch' : viewed ? 'legal.view.nothing' : 'legal.compliance.noEntries')">
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-label="{ row }">
            <router-link :to="recordPlace(workspace, row.module, row.id, every ? row.legal_entity_id : entityId)" class="name">{{ entryName(kind, row, words) }}</router-link>
            <span v-if="!row.names_people && entrySummary(kind, row, words)" class="summary">{{ entrySummary(kind, row, words) }}</span>
            <span v-if="row.reference" class="summary">{{ referenceOf(kind, row, locale).label }} <bdi class="mono">{{ row.reference }}</bdi></span>
            <span v-for="line in wrong(row)" :key="line" class="wrong">{{ line }}</span>
          </template>
          <template #cell-standing="{ row }">
            <StatusChip :tone="toneOf(row.standing)" :label="said(row, locale, 'standing_label')" />
            <span v-if="!['active', 'retired', 'superseded'].includes(row.status)" class="summary">{{ said(row, locale, 'status_label') }}</span>
          </template>
          <template #cell-dates="{ row }"><EntryDates :record="row" :kind="kind" /></template>
          <template #cell-owner="{ row }">
            <bdi v-if="row.owner">{{ row.owner.name }}</bdi>
            <span v-else class="summary">{{ t('legal.compliance.nobody') }}</span>
          </template>
        </DataTable>
        <TablePager v-if="(pager.last_page ?? 1) > 1" :meta="pager" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </ResourceState>
      <div v-if="showEnded && filters.status === '' && register.hidden.value === 0" class="ended">
        <UiButton size="sm" variant="ghost" @click="register.set({ ended: filters.ended ? undefined : 1 })">{{ filters.ended ? t('legal.compliance.hideEnded') : showEnded }}</UiButton>
      </div>
    </PageSection>
    <LeftOut :meta="meta" />
  </div>
</template>

<style scoped>
.find { padding: var(--space-1) var(--space-3); border-block-end: 1px solid var(--border); }
.find :deep(.filters__row:empty) { display: none; }
.find :deep(.filters__row > :first-child) { max-width: 26rem; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.summary { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.wrong { display: block; max-width: 34rem; margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--warning-text); }
.ended { padding: var(--space-2) var(--space-3); border-block-start: 1px solid var(--border); }
@media (max-width: 640px) { .ended, .find { padding-inline: 0; border: 0; } }
</style>
