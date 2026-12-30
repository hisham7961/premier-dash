<script setup>
/*
 * Every country and place on record, and how much of its law is held here.
 *
 * Being on the list is not being supported. The word beside each place is worked out by the server
 * from what was approved and signed, and nothing here is a share of the law: nobody knows its size.
 *
 * Drawn as an atlas: each country with any law is a piece of its own with the seal of what is held for it and its places inside it, and
 * what nobody has written about is one line of names, in the country it lies in or after all of them.
 */
import { computed, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import BarePlaces from '../../components/legal/law/BarePlaces.vue';
import DotCount from '../../components/layout/DotCount.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Seal from '../../components/marks/Seal.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableName from '../../components/OpenableName.vue';
import PlaceWord from '../../components/legal/law/PlaceWord.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { legalPlaces as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { counted, said } from '../../lib/legalDuty.js';
import { inTree, matches, placeBody, placeFields } from '../../lib/legalLaw.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });
const mayKeep = computed(() => useAuthStore().can('legal.manage_jurisdictions'));

const tree = useCompanyResource((signal) => api.tree(signal));
const places = computed(() => inTree(tree.data.value?.data ?? [], locale.value));
const meta = computed(() => tree.data.value?.meta ?? {});

const { filters, set } = useAddressFilters(['q']);
/** Fewer than this are read at a glance. */
const MANY = 10;
const rows = computed(() => places.value.filter((place) => matches(place, filters.value.q, locale.value)));
const isHeld = ({ held }) => held.in_force > 0 || held.in_preparation > 0 || held.invented > 0;
const addressOf = (row) => ({ name: 'legal.jurisdiction', params: { place: row.id } });
const nameOf = (row) => inLocale(row, 'name', locale.value);

/** Each country with the places in it. One nobody has written any law for, nor for a place in it, is a name among the others like it. */
const countries = computed(() => {
    const all = [];
    for (const place of places.value) {
        if (place.deep === 0) all.push({ ...place, inside: [] });
        else all.at(-1).inside.push(place);
    }
    const shown = new Set(rows.value.map(({ id }) => id));

    return all.map((one) => ({ ...one, inside: one.inside.filter(({ id }) => shown.has(id)) })).filter((one) => shown.has(one.id) || one.inside.length > 0);
});
const withLaw = computed(() => countries.value.filter((one) => [one, ...one.inside].some(isHeld)).sort((a, b) => b.inside.length - a.inside.length));
const bare = computed(() => countries.value.filter((one) => ![one, ...one.inside].some(isHeld)).flatMap((one) => [one, ...one.inside]));
/** The place most is held for is the block of colour. */
const fullest = computed(() => withLaw.value.toSorted((a, b) => b.held.in_force - a.held.in_force)[0]?.id);
/** What each takes of the grid of twelve, so that every row of it is full: the largest beside the figure of the page, the others after it. */
const wideOf = (at) => {
    if (at === 0) return 8;
    const rest = withLaw.value.length - 1;
    const row = Math.floor((at - 1) / 3);
    const inRow = Math.min(3, rest - row * 3);

    return inRow === 3 ? [5, 4, 3][(at - 1) % 3] : 12 / inRow;
};

/** "2 in force, 1 being prepared". Nothing at all is said as that and not as a nought. */
const lawOf = ({ held }) => formatList([
    held.in_force > 0 && tn('legal.place.inForce', held.in_force),
    held.in_preparation > 0 && tn('legal.place.inPreparation', held.in_preparation),
    held.invented > 0 && tn('legal.place.invented', held.invented),
].filter(Boolean), locale.value) || t('legal.place.nothingHeld');
const signedBy = ({ certified }) => certified && t('legal.source.signedBy', { name: asWritten(certified.by), qualification: asWritten(certified.qualification), date: formatDate(certified.at, locale.value) });
/** How far a place is supported: written beside it only where it is more than what the page says of all of them. */
const supports = computed(() => places.value.filter(isHeld).map(({ support }) => support.code));
const usual = computed(() => (supports.value.length > 1 && new Set(supports.value).size === 1 ? said(places.value.find(isHeld).support, locale.value) : null));
/** No place on the list has a rule in force. */
const isBare = computed(() => withLaw.value.length === 0 && !filters.value?.q);
const nobodySigned = computed(() => places.value.every(({ certified }) => !certified));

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
    <RefusalNote :reasons="refusals" />

    <ResourceState :resource="tree" :rows="8">
      <template v-if="places.length > 0">
        <StateBlock v-if="isBare" state="empty" leads :title="t('legal.place.noLawYet')" :body="isolateFigures(tn('legal.place.onTheList', places.length))">
          <template v-if="mayKeep">
            <UiButton @click="adding = true">{{ t('legal.place.add') }}</UiButton>
            <UiButton v-if="meta.first_places_missing > 0" variant="ghost" :loading="busy" @click="addFirst">{{ tn('legal.place.addFirst', meta.first_places_missing) }}</UiButton>
          </template>
        </StateBlock>
        <TileGrid>
          <Tile v-if="!isBare" class="count" rank="lead" :wide="4" :title="t('legal.place.withLaw')">
            <template v-if="mayKeep" #acts>
              <UiButton v-if="meta.first_places_missing > 0" size="sm" variant="ghost" :loading="busy" @click="addFirst">{{ tn('legal.place.addFirst', meta.first_places_missing) }}</UiButton>
              <UiButton size="sm" variant="secondary" @click="adding = true">{{ t('legal.place.add') }}</UiButton>
            </template>
            <p class="count__figure big"><FigureText :metric="counted(meta.with_law_in_force)" kind="count" /></p>
            <DotCount :count="meta.with_law_in_force" :of="places.length" :lines="4" hue="sky" />
            <p class="says">{{ isolateFigures(tn('legal.place.onTheList', places.length)) }}</p>
            <p v-if="usual || nobodySigned" class="says">{{ formatList([usual, nobodySigned && t('legal.place.unsigned')].filter(Boolean), locale) }}</p>
            <SearchField v-if="places.length > MANY" id="place-search" class="search" :label="t('legal.place.find')" :model-value="filters.q" @update:model-value="set({ q: $event })" />
          </Tile>
          <Tile v-for="(one, at) in withLaw" :key="one.id" :wide="wideOf(at)" :hue="one.id === fullest ? 'sky' : null" :title="nameOf(one)" :period="said(one.level_name, locale)" :to="addressOf(one)">
            <div class="land" :class="{ 'land--wide': wideOf(at) > 6 }">
              <Seal :held="one.held.in_force" :begun="one.held.in_preparation" :of="one.held.of" :label="isolateFigures(lawOf(one))"><b class="land__held big">{{ n(one.held.in_force) }}</b></Seal>
              <div class="land__says">
                <p class="land__law">{{ isolateFigures(lawOf(one)) }}</p>
                <PlaceWord :place="one" :is-usual="usual !== null" />
                <p v-if="signedBy(one)">{{ signedBy(one) }}</p>
                <p v-else-if="!nobodySigned">{{ t('legal.place.unsigned') }}</p>
                <ul v-if="one.inside.some(isHeld)" class="inside">
                  <li v-for="place in one.inside.filter(isHeld)" :key="place.id">
                    <p><OpenableName :to="addressOf(place)"><bdi>{{ nameOf(place) }}</bdi></OpenableName> <span>{{ said(place.level_name, locale) }}</span></p>
                    <Seal flat :held="place.held.in_force" :begun="place.held.in_preparation" :of="place.held.of" :label="isolateFigures(lawOf(place))" />
                    <p>{{ isolateFigures(lawOf(place)) }}</p>
                    <PlaceWord :place="place" :is-usual="usual !== null" />
                    <p v-if="signedBy(place)">{{ signedBy(place) }}</p>
                    <p v-else-if="!nobodySigned">{{ t('legal.place.unsigned') }}</p>
                  </li>
                </ul>
              </div>
            </div>
            <div v-if="one.inside.some((place) => !isHeld(place))" class="bare">
              <p>{{ t('legal.place.nothingHeld') }}</p>
              <BarePlaces :places="one.inside.filter((place) => !isHeld(place))" />
            </div>
          </Tile>
          <Tile v-if="bare.length > 0" :wide="12" :title="t('legal.place.nothingHeld')"><BarePlaces :places="bare" /></Tile>
          <Tile v-if="rows.length === 0" :wide="8" :title="t('legal.place.list')"><p class="says">{{ t('legal.place.noneMatch') }}</p></Tile>
        </TileGrid>

        <ExplainNotes :title="t('legal.place.howItWorks')" :notes="[t('legal.place.howList'), t('legal.place.howWord'), t('legal.place.howNoShare', { n: n(places[0].held.of) })]" />
      </template>
      <StateBlock v-else state="empty" :title="t('legal.place.none')" :body="t('legal.place.noneBody')" :retryable="false">
        <template v-if="mayKeep">
          <UiButton v-if="meta.first_places_missing > 0" :loading="busy" @click="addFirst">{{ tn('legal.place.addFirst', meta.first_places_missing) }}</UiButton>
          <UiButton variant="secondary" @click="adding = true">{{ t('legal.place.add') }}</UiButton>
        </template>
      </StateBlock>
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
.count__figure { margin: 0 0 var(--space-3); font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.search { margin-block-start: auto; padding-block-start: var(--space-4); }
.land { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4) var(--space-5); }
.land__held { font-size: var(--type-6); font-weight: var(--weight-lead); }
.land__says { display: grid; flex: 1 1 160px; gap: var(--space-2); min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.land p { margin: 0; }
.land__law { font-size: var(--type-2); font-weight: var(--weight-name); }
.inside { display: grid; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.inside li { display: grid; gap: var(--space-1); }
.inside a { font-weight: var(--weight-name); color: inherit; text-decoration-color: var(--line); text-underline-offset: 4px; }
.land--wide { --seal: 196px; }
.bare { margin-block-start: auto; padding-block-start: var(--space-4); }
.bare > p { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.tile :deep(.row) { max-inline-size: 260px; }
.block--sky { --hue: var(--on); --rest-ring: color-mix(in srgb, var(--on) 20%, transparent); }
</style>
