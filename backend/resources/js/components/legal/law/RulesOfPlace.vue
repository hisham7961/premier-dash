<script setup>
/*
 * The rules that govern a place on a day: what each is, what it says, and since when.
 *
 * Two versions that claim the same day are shown as that, and neither is called the law.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    placeId: { type: [String, Number], required: true },
    /** The day they are read on, or today. */
    on: { type: String, default: null },
    /** What the place lies in, whose law reaches it too. */
    above: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.inForce(props.placeId, props.on ? { on: props.on } : {}, signal), () => `${props.placeId}|${props.on}`);

const rows = computed(() => {
    const { governing = [], ambiguous = [] } = found.data.value?.data ?? {};

    return [
        ...ambiguous.flatMap(({ versions }) => versions.map((one) => ({ ...one, id: one.version_id, contested: true }))),
        ...governing.map((one) => ({ ...one, id: one.version_id, contested: false })),
    ];
});
const columns = computed(() => [
    { key: 'title', label: t('legal.law.rule'), primary: true, prose: true },
    { key: 'gives', label: t('legal.law.says'), prose: true },
    { key: 'days', label: t('legal.source.applies') },
]);
/** Those two versions claim are first, and never among the ones behind a press. */
const most = computed(() => Math.max(10, rows.value.filter(({ contested }) => contested).length));
/** The first few of what it says. The rest is on its own page. */
const SAID = 3;
const saysOf = (row) => inOneLine(row.gives.slice(0, SAID).map(({ label, value }) => t('legal.law.pair', { label: said(label, locale.value), value: asWritten(said(value, locale.value)) })), locale.value);
const addressOf = (row) => ({ name: 'legal.rule', params: { version: row.version_id } });
const subtitle = computed(() => (props.on ? t('legal.place.onDay', { date: formatDate(props.on, locale.value) }) : null));
</script>

<template>
  <PageSection :title="t('legal.place.rulesInForce')" :subtitle="subtitle" :framed="rows.length > 0">
    <ResourceState :resource="found" :rows="3">
      <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="addressOf" :most="most">
        <template #cell-title="{ row }">
          <OpenableName :to="addressOf(row)" class="name" @click.stop><bdi>{{ inLocale(row.rule, 'title', locale) }}</bdi></OpenableName>
          <span class="under">{{ said(row.kind_name, locale) }}</span>
          <StatusChip v-if="row.contested" tone="danger" :label="t('legal.law.contested')" />
        </template>
        <template #cell-gives="{ row }">
          <template v-if="row.gives.length > 0">{{ isolateFigures(saysOf(row)) }}</template>
          <span v-else class="quiet">{{ t('legal.law.givesOnly') }}</span>
        </template>
        <template #cell-days="{ row }">{{ isolateFigures(daysCovered(row.effective_from, row.effective_to, { t, locale })) }}</template>
      </DataTable>
      <NothingYet v-else :text="t(on ? 'legal.place.noRuleThen' : 'legal.place.noRuleNow')" />
    </ResourceState>
    <p v-if="above.length > 0" class="above">
      {{ t('legal.place.alsoAbove') }}
      <template v-for="(one, index) in above" :key="one.id">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : ' ' }}<OpenableName :to="{ name: 'legal.jurisdiction', params: { place: one.id } }"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></template>
    </p>
  </PageSection>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.quiet { color: var(--text-muted); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.above { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.above a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
