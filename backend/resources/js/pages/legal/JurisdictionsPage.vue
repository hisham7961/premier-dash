<script setup>
/*
 * Every country and place on record, and how much of its law is held here.
 *
 * Being on the list is not being supported. The word beside each place is worked out by the server
 * from what was approved and signed, and nothing here is a share of the law: nobody knows its size.
 */
import { computed, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { legalPlaces as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { counted, said } from '../../lib/legalDuty.js';
import { inTree, matches, placeBody, placeFields, SUPPORT_TONES } from '../../lib/legalLaw.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const mayKeep = computed(() => useAuthStore().can('legal.manage_jurisdictions'));

const tree = useCompanyResource((signal) => api.tree(signal));
const places = computed(() => inTree(tree.data.value?.data ?? [], locale.value));
const meta = computed(() => tree.data.value?.meta ?? {});

const { filters, set } = useAddressFilters(['q']);
/** Fewer than this are read at a glance. */
const MANY = 10;
const rows = computed(() => places.value.filter((place) => matches(place, filters.value.q, locale.value)));

const columns = computed(() => [
    { key: 'name', label: t('legal.source.place'), primary: true, prose: true },
    { key: 'support', label: t('legal.source.support') },
    { key: 'law', label: t('legal.place.subjects'), prose: true },
    { key: 'certified', label: t('legal.source.signature'), prose: true },
]);
const addressOf = (row) => ({ name: 'legal.jurisdiction', params: { place: row.id } });

/** "2 in force, 1 being prepared". Nothing at all is said as that and not as a nought. */
const lawOf = ({ held }) => formatList([
    held.in_force > 0 && tn('legal.place.inForce', held.in_force),
    held.in_preparation > 0 && tn('legal.place.inPreparation', held.in_preparation),
].filter(Boolean), locale.value);
const signedBy = ({ certified }) => certified && t('legal.source.signedBy', { name: asWritten(certified.by), qualification: asWritten(certified.qualification), date: formatDate(certified.at, locale.value) });

/* ── Adding ────────────────────────────────────────────────────────────────────────────── */

const adding = ref(false);
const { busy, refusals, run } = useAct();

function changed() {
    tree.load();
    // The center's own choice of a country is made from the same list.
    useLegalPlaceStore().load();
}

const addFirst = () => run(async () => {
    const { data } = await api.addFirst();
    useUiStore().toast(tn('legal.place.firstAdded', data.places), 'success');
    changed();
});
</script>

<template>
  <LegalPage :title="t('legal.place.title')" :subtitle="t('legal.place.subtitle')">
    <template v-if="mayKeep && tree.data.value" #actions>
      <UiButton v-if="meta.first_places_missing > 0" variant="ghost" :loading="busy" @click="addFirst">{{ tn('legal.place.addFirst', meta.first_places_missing) }}</UiButton>
      <UiButton variant="secondary" @click="adding = true">{{ t('legal.place.add') }}</UiButton>
    </template>

    <RefusalNote :reasons="refusals" />

    <ResourceState :resource="tree" :rows="8">
      <template v-if="places.length > 0">
        <LeadFigure :label="t('legal.place.withLaw')" :metric="counted(meta.with_law_in_force)" kind="count">
          <p class="scope">{{ isolateFigures(tn('legal.place.onTheList', places.length)) }}</p>
        </LeadFigure>

        <PageSection :title="t('legal.place.list')">
          <SearchField v-if="places.length > MANY" id="place-search" class="search" :label="t('legal.place.find')" :model-value="filters.q" @update:model-value="set({ q: $event })" />
          <div class="framed">
            <DataTable :columns="columns" :rows="rows" :row-to="addressOf" :empty-text="t('legal.place.noneMatch')">
              <template #cell-name="{ row }">
                <span class="place" :style="{ '--deep': row.deep }">
                  <router-link :to="addressOf(row)" class="place__name" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link>
                  <span class="under">{{ said(row.level_name, locale) }}</span>
                  <span v-if="row.within.length > 0" class="under place__within">{{ t('legal.place.partOf', { place: asWritten(row.within[row.within.length - 1]) }) }}</span>
                </span>
              </template>
              <template #cell-support="{ row }">
                <StatusChip v-if="row.is_switched_off" tone="warning" :label="t('legal.place.off.is')" />
                <StatusChip v-else :tone="SUPPORT_TONES[row.support.code] ?? 'neutral'" :label="said(row.support, locale)" />
              </template>
              <template #cell-law="{ row }">
                <span v-if="lawOf(row)">{{ isolateFigures(lawOf(row)) }}</span>
                <span v-else class="quiet">{{ t('legal.place.nothingHeld') }}</span>
                <span v-if="row.held.invented > 0" class="under">{{ isolateFigures(tn('legal.place.invented', row.held.invented)) }}</span>
              </template>
              <template #cell-certified="{ row }">
                <span v-if="signedBy(row)">{{ signedBy(row) }}</span>
                <span v-else class="quiet">{{ t('legal.place.unsigned') }}</span>
              </template>
            </DataTable>
          </div>
        </PageSection>

        <ExplainNotes :title="t('legal.place.howItWorks')" :notes="[t('legal.place.howList'), t('legal.place.howWord'), t('legal.place.howNoShare', { n: formatNumber(places[0].held.of, { locale }) })]" />
      </template>
      <StateBlock v-else state="empty" :title="t('legal.place.none')" :body="t('legal.place.noneBody')" :retryable="false" />
    </ResourceState>

    <ActForm
      :open="adding"
      :title="t('legal.place.add')"
      :action="t('legal.place.add')"
      :body="t('legal.place.addBody')"
      size="lg"
      :fields="placeFields(meta.levels, places, { t, locale })"
      :send="(body) => api.add(placeBody(body, places))"
      :said="t('legal.place.added')"
      @close="adding = false"
      @done="changed"
    />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.search { max-width: 24rem; margin-block-end: var(--space-3); }
.place { display: block; }
.place__name { font-weight: 500; color: var(--text); text-decoration: none; }
.place__name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
/* On a wide screen the step inwards says what a place lies in. A card stands alone, so it says it in words. */
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
    .place { padding-inline-start: calc(var(--deep) * var(--space-5)); }
    .place__within { display: none; }
}
</style>
