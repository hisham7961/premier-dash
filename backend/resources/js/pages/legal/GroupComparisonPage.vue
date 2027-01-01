<script setup>
/*
 * What each of the owner's entities owes, one beside another.
 *
 * The law asks each of them for its own, so there is a column for every entity and none for all of
 * them. Reading them together costs the permission to combine; whoever does not hold it is answered
 * for the entities already in front of them.
 */
import { computed, ref, watch } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import EntityColumns from '../../components/legal/crossBorder/EntityColumns.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import FoldedRow from '../../components/legal/compliance/FoldedRow.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import OpenByEntity from '../../components/legal/crossBorder/OpenByEntity.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableName from '../../components/OpenableName.vue';
import Paper from '../../components/legal/Paper.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useCompanyResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useAuthStore } from '../../stores/auth.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { countryName } from '../../lib/countries.js';
import { LINES, hasFigure, linesWithFigures, missingFigures, silentTogether } from '../../lib/entitiesCompared.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { inOneLine } from '../../lib/legalDuty.js';
import { unavailableText } from '../../lib/metric.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayCombine = computed(() => auth.can('reports.view_combined'));
const { period } = useFilingPeriod();

const page = ref(1);
const size = ref(5);
watch(size, () => { page.value = 1; });

const answer = useCompanyResource((signal) => api.compare({
    from: period.value.from, to: period.value.to, page: page.value, per_page: size.value,
    ...(mayCombine.value ? { entities: 'all' } : {}),
}, signal), () => [period.value.key, page.value, size.value].join());

/* A page about one entity shows whichever is chosen among the companies selected, so only those are led to. */
const directory = useLegalEntityStore();
directory.ensure();
const opens = computed(() => new Set(directory.rows.map((row) => row.id)));

const label = (key) => t(`legal.crossBorder.compare.line.${key}`);
const entities = computed(() => (answer.data.value?.data ?? []).map((entity) => ({
    ...entity,
    name: inLocale(entity, 'name', locale.value),
    about: inOneLine([countryName(entity.country_code, locale.value), entity.currency], locale.value),
    to: opens.value.has(entity.id) ? { name: 'legal.entity', params: { entity: entity.id } } : null,
})));
const meta = computed(() => answer.data.value?.meta ?? {});
const lines = computed(() => linesWithFigures(entities.value).map((line) => ({ ...line, label: label(line.key) })));
/* Things are counted and money is not, so what is open is drawn and the amounts are read. */
const openLines = computed(() => lines.value.filter(({ part }) => part === 'open'));
const moneyLines = computed(() => lines.value.filter(({ part }) => part !== 'open'));
/** A company no amount is known of has no column of its own. Those are named together under the others. */
const withoutMoney = computed(() => silentTogether(moneyLines.value, entities.value));
const withMoney = computed(() => entities.value.filter((entity) => !withoutMoney.value.flat().includes(entity)));
const statusLine = LINES.find(({ key }) => key === 'overdue');
const late = (entity) => openLines.value.filter((line) => line.tone && hasFigure(line.of(entity)) && Number(line.of(entity).value) > 0);
/** The company with the most that is breached or past its day. */
const first = computed(() => {
    const sum = (entity) => late(entity).reduce((all, line) => all + Number(line.of(entity).value), 0);

    return entities.value.filter((entity) => sum(entity) > 0).sort((a, b) => sum(b) - sum(a))[0] ?? null;
});
const openable = useOpenable();
const toFigure = (line, entity) => (entity.to ? openable({ name: line.opens, query: { entity: entity.id } }) : null);

/* Each reason once, over the lines and the entities it holds for. */
const missing = computed(() => missingFigures(entities.value, (metric) => unavailableText(metric, t, locale.value)).map((one) => ({
    key: [...one.lines, ...one.entities.map((entity) => entity.id)].join(),
    label: formatList(one.lines.map(label), locale.value),
    value: one.why,
    sentence: true,
    note: one.everywhere ? null : formatList(one.entities.map((entity) => entity.name), locale.value),
})));
/* What this reader may not see is for them to know at once. Why the records give no figure waits to be asked. */
const withheld = computed(() => LINES.some((line) => entities.value.some((entity) => line.of(entity)?.reason === 'not_permitted')));

const notes = computed(() => [
    inLocale(meta.value, 'estimate_note', locale.value),
    meta.value.planned_left_out > 0 ? tn('legal.crossBorder.compare.planned', meta.value.planned_left_out) : null,
    mayCombine.value ? null : t('legal.crossBorder.compare.needsCombining'),
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" period>
    <CrossBorderTabs />

    <ResourceState :resource="answer" :rows="8">
      <NothingYet v-if="entities.length === 0" :text="t('legal.crossBorder.compare.none')" />
      <template v-else>
        <Gripping v-if="openLines.length > 0" form="step" :rows="[110, 260]" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('legal.crossBorder.compare.title')" :wide="12" :grips="grips"><OpenByEntity :lines="openLines" :entities="entities" :to-figure="toFigure" /></Tile>
          </template>
          <template #beside="{ grips }">
            <Tile v-if="first" rank="signal" :title="t('legal.folder.beginHere')" :wide="12" :grips="grips">
              <p class="first"><OpenableName :to="first.to"><bdi>{{ first.name }}</bdi></OpenableName></p>
              <p v-for="line in late(first)" :key="line.key" class="first__why">{{ line.label }}</p>
              <UiButton v-if="toFigure(statusLine, first)" class="first__open" size="sm" variant="primary" :to="toFigure(statusLine, first)">{{ t('legal.fromFile.openDuties') }}</UiButton>
            </Tile>
            <Tile v-else hue="teal" :title="t('legal.folder.beginHere')" :wide="12" :grips="grips"><p class="first">{{ t('legal.folder.allDone') }}</p></Tile>
          </template>
          <Tile :title="t('legal.compliance.howToRead')" :wide="12"><p v-for="line in [inLocale(meta, 'note', locale), ...notes]" :key="line" class="note">{{ line }}</p></Tile>
        </Gripping>

        <Paper :title="t(openLines.length > 0 ? 'legal.folder.inMoney' : 'legal.crossBorder.compare.title')" :subtitle="openLines.length > 0 ? null : inLocale(meta, 'note', locale)" framed>
          <EntityColumns v-if="moneyLines.length > 0" :heading="filingPeriodLabel(period, t)" :lines="moneyLines" :entities="withMoney" :to-figure="toFigure" />
          <template v-if="moneyLines.length > 0"><p v-for="group in withoutMoney" :key="group[0].id" class="without"><FigureValue :metric="moneyLines[0].of(group[0])" kind="money" /> <span v-for="entity in group" :key="entity.id"><OpenableName :to="entity.to"><bdi>{{ entity.name }}</bdi></OpenableName></span></p></template>
          <p v-else class="none">{{ filingPeriodLabel(period, t) }}</p>
        </Paper>
        <TablePager v-if="meta.last_page > 1 || meta.per_page !== 5" :meta="meta" :per-page-options="[5, 10]" @page="page = $event" @per-page="size = $event" />
        <ListNotes v-if="openLines.length === 0" :notes="notes" />

        <div v-if="missing.length > 0" class="why">
          <FoldedRow :open="withheld">
            <template #what>{{ t('legal.crossBorder.compare.missing') }}</template>
            <FactList :facts="missing" />
          </FoldedRow>
        </div>
      </template>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.first { margin: 0 0 var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.first :deep(a) { color: inherit; }
.first__why { margin: 0; }
.first__open { margin-block-start: var(--space-3); inline-size: fit-content; }
.without { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: var(--space-4) var(--space-5) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.without :deep(a), .without bdi { color: var(--text-2); }
.none { margin: 0; color: var(--text-3); }
.note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.why { overflow: hidden; background: var(--tile); border-radius: var(--corner-tile); }
</style>
