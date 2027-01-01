<script setup>
/*
 * Can the system I work with be connected, and what would it tell me?
 *
 * The sockets lead: every provider that is known here stands in its area as one of them, read here, ready to be
 * connected, or not yet, and an area that is pressed narrows the list under it. What is read already and the two ways
 * for whoever is not in the list stand beside them. In the list a provider is a name, what it tells and what it asks;
 * how far its connection is proven is said once for nearly all of them and only where it differs in a row.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BigFigure from '../../../components/enterprise/opening/BigFigure.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { CONNECTOR } from '../../../lib/enterprise/connecting.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.catalogue.${key}`, values);
const route = useRoute();
const router = useRouter();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const list = (all) => all.join(locale.value === 'ar' ? '، ' : ', ');
const counted = (n) => ({ state: 'ok', value: n });
/*
 * What a provider tells, in a cell: the first of its datasets by name and the rest counted. A provider that tells nine
 * things wrapped its cell to three lines and made every row of the register as tall as the tallest; the whole list, with
 * what each dataset holds and how far back it goes, stands on the page of the provider, which is where a reader who cares
 * about it is going.
 */
const NAMED = 2;
const fewOf = (all, named = NAMED) => (all.length <= named ? list(all) : tn('enterprise.ground.andMore', all.length - named, { names: list(all.slice(0, named)), count: formatNumber(all.length - named, { locale: locale.value }) }));

const known = useEnterpriseResource(async (ask) => {
    const [connectors, accounts] = await Promise.all([ask('/connectors'), ask('/accounts')]);

    return { connectors: connectors.data, accounts: accounts.data };
});
const AREAS = ['commerce', 'marketing', 'payments', 'banking', 'logistics', 'technology', 'own'];
const area = computed(() => (AREAS.includes(route.query.area) ? route.query.area : ''));
const search = computed(() => String(route.query.search ?? ''));
const set = (changes) => router.replace({ query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value)) });
const areas = computed(() => [{ value: '', label: word('everyArea') }, ...AREAS.map((value) => ({ value, label: word(`areas.${value}`) }))]);

const live = computed(() => (known.data.value?.accounts ?? []).filter(({ state }) => !['disconnected', 'retired'].includes(state)));
const accountsOf = (one) => live.value.filter(({ provider }) => provider.key === one.key).length;
const fits = (one) => {
    const typed = search.value.trim().toLocaleLowerCase();

    return typed === '' || [one.name, one.name_ar, one.key, ...one.datasets.flatMap((it) => [it.name, it.name_ar])].some((text) => text.toLocaleLowerCase().includes(typed));
};
/** Whoever looks for what a provider tells reads that first, and not among those that are only counted. */
const soughtFirst = (datasets) => {
    const typed = search.value.trim().toLocaleLowerCase();
    const isSought = (one) => typed !== '' && [one.name, one.name_ar].some((text) => text.toLocaleLowerCase().includes(typed));

    return [...datasets.filter(isSought), ...datasets.filter((one) => !isSought(one))];
};
/** The register as rows, before it is cut into areas: what repeats itself is weighed over the whole of it, not area by area. */
const all = computed(() => (known.data.value?.connectors ?? []).map((one) => ({
    ...one,
    id: one.key,
    accounts: accountsOf(one),
    tells: one.datasets.length === 0 ? null : fewOf(soughtFirst(one.datasets).map(named)),
    asks: one.signs_in === null ? null : one.has_consent ? word('consent') : word(`signs.${one.signs_in}`),
    proven: inLanguage(locale.value, one.state_label, one.state_label_ar),
    file: one.by_file_named.length === 0 ? null : list(one.by_file_named.map(named)),
    why: isolateFigures(inLanguage(locale.value, one.why, one.why_ar) ?? '') || null,
})));
const shown = computed(() => all.value.filter((one) => fits(one) && (area.value === '' || area.value === one.area)));
const groups = computed(() => AREAS.filter((key) => area.value === '' || area.value === key)
    .map((key) => ({ key, rows: shown.value.filter((one) => one.area === key) }))
    .filter(({ rows }) => rows.length > 0));

/* What nearly every provider says about how far it is proven is said once over the list, and only a row that differs says it again. */
const grid = computed(() => sameForAll([{ key: 'name', label: word('provider') }, { key: 'proven', label: word('proven') }], all.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => !grid.value.columns.some(({ key }) => key === 'proven') || isUsual(row.proven, grid.value.usual.proven);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));

/** The sockets of an area: what is read here first, then what can be, then what cannot yet. */
const LOOKS = ['read', 'ready', 'not'];
const lookOf = (one) => (one.accounts > 0 ? 'read' : one.can_be_connected ? 'ready' : 'not');
const inOrder = (rows) => [...rows].sort((one, other) => LOOKS.indexOf(lookOf(one)) - LOOKS.indexOf(lookOf(other)));
const sockets = computed(() => AREAS.map((key) => ({ key, rows: inOrder(all.value.filter((one) => one.area === key)) })).filter(({ rows }) => rows.length > 0));
const written = (n) => formatNumber(n, { locale: locale.value });
const key = computed(() => LOOKS.map((look) => ({ look, count: all.value.filter((one) => lookOf(one) === look).length })).filter(({ count }) => count > 0));
const canBeConnected = computed(() => all.value.filter(({ can_be_connected: can }) => can).length);
const byFile = computed(() => all.value.filter(({ file }) => file !== null).length);
const at = (row) => ({ path: `/enterprise/integrations/catalogue/${row.key}`, query: route.query.entity ? { entity: route.query.entity } : {} });

/* What asking costs at the provider and why it cannot be connected are sentences: they are read under its name, and none is shortened. */
const notesOf = (row) => [
    row.costs ? isolateFigures(inLanguage(locale.value, row.costs.en, row.costs.ar)) : null,
    row.why,
].filter(Boolean);
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.catalogue')" :subtitle="word('subtitle')">
    <ResourceState :resource="known" :rows="10">
      <Gripping v-if="all.length > 0" form="step" stacked :wide="8" :rows="[130, 190]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('canNow')" :wide="12" :grips="grips">
            <p class="count"><BigFigure class="big" :metric="counted(canBeConnected)" kind="count" /> <span class="count__of">{{ word('ofKnown', { all: written(all.length) }) }}</span></p>
            <ul class="board">
              <li v-for="one in sockets" :key="one.key">
                <button type="button" class="area" :aria-pressed="area === one.key" @click="set({ area: area === one.key ? '' : one.key })">
                  <span class="area__name">{{ word(`areas.${one.key}`) }}</span>
                  <span class="area__sockets" aria-hidden="true"><i v-for="row in one.rows" :key="row.key" :class="`socket socket--${lookOf(row)}`" :title="named(row)" /></span>
                  <b class="num">{{ written(one.rows.length) }}</b>
                </button>
              </li>
            </ul>
            <ul class="key">
              <li v-for="one in key" :key="one.look"><i :class="`socket socket--${one.look}`" aria-hidden="true" />{{ word(`looks.${one.look}`) }} <b class="num">{{ written(one.count) }}</b></li>
            </ul>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="teal" :title="word('accountsFact')" to="/enterprise/integrations" :wide="12" :grips="grips"><p class="here"><BigFigure class="big" :metric="counted(live.length)" kind="count" /></p><p v-if="live.length > 0" class="names">{{ fewOf(live.map(({ name }) => asWritten(name)), 5) }}</p></Tile>
        </template>
        <Tile :title="word('elsewhere')" :wide="12">
          <div class="else">
            <p><OpenableLink to="/enterprise/integrations/files">{{ word('file') }}</OpenableLink> {{ word('fileSays') }} <span v-if="byFile > 0">{{ isolateFigures(tn('enterprise.center.catalogue.fileFor', byFile, { n: written(byFile) })) }}</span></p>
            <p><OpenableLink to="/enterprise/connectors/written">{{ word('written') }}</OpenableLink> {{ word('writtenSays') }}</p>
          </div>
        </Tile>
      </Gripping>
      <FilterBar>
        <SearchField id="catalogue-search" :model-value="search" :label="word('search')" :placeholder="word('searchHint')" @update:model-value="set({ search: $event })" />
        <UiField :label="word('area')" for-id="catalogue-area"><UiSelect id="catalogue-area" :model-value="area" :options="areas" @update:model-value="set({ area: $event })" /></UiField>
      </FilterBar>
      <StateBlock v-if="groups.length === 0" state="empty" :title="word('noneFits')">
        <UiButton size="sm" @click="set({ search: '', area: '' })">{{ word('showAll') }}</UiButton>
      </StateBlock>
      <Sheet v-else :title="word('everyProvider')" :notes="forAll">
        <section v-for="group in groups" :key="group.key" class="group" :aria-labelledby="`area-${group.key}`">
          <h3 :id="`area-${group.key}`">{{ word(`areas.${group.key}`) }}</h3>
          <ul class="providers">
            <li v-for="row in inOrder(group.rows)" :key="row.key" class="one" :class="`one--${lookOf(row)}`">
              <i :class="`socket socket--${lookOf(row)}`" aria-hidden="true" />
              <div class="one__words">
                <OpenableLink class="one__name" :to="at(row)"><bdi>{{ named(row) }}</bdi></OpenableLink>
                <p v-if="row.accounts > 0" class="one__read">{{ isolateFigures(tn('enterprise.center.catalogue.connected', row.accounts, { n: written(row.accounts) })) }}</p>
                <p v-if="row.tells">{{ row.tells }}</p>
                <p v-if="row.asks" class="quiet">{{ word('asks') }}: {{ row.asks }}</p>
                <!-- Where a row says no more than the line over the list it is read out and not printed. -->
                <p :class="isQuiet(row) ? 'asUsual' : 'one__proven'">{{ row.proven }}</p>
                <p v-if="row.file">{{ word('byFile') }}: {{ row.file }}</p>
                <NoteLine v-if="notesOf(row).length > 0" class="says" :notes="notesOf(row)" />
              </div>
            </li>
          </ul>
        </section>
      </Sheet>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.count, .here { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; }
.count :deep(.big), .here :deep(.big) { font-size: var(--type-7); }
.count__of { font-size: var(--type-2); color: var(--text-muted); }
/* A socket: filled is read here, open is ready, broken is not to be had yet. */
.socket { display: inline-block; flex: none; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); }
.socket--read { background: var(--teal-hue); box-shadow: inset 0 0 0 5px var(--teal-hue), inset 0 0 0 9px var(--teal-on); }
.socket--ready { background: var(--teal-hue); }
.socket--not { border: 2px dashed var(--text-3); }
/* Which they are, so nobody connects a second time what is read already. */
.names { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.board { display: grid; margin: var(--space-3) calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.area { display: grid; grid-template-columns: 11.5rem minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); inline-size: 100%; min-block-size: 36px; padding: var(--space-1) var(--space-3); font: inherit; color: inherit; text-align: start; background: none; border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.area:hover { background: color-mix(in srgb, var(--text) 8%, transparent); }
.area[aria-pressed='true'] { color: var(--surface); background: var(--text); }
.area__name { font-size: var(--type-2); }
.area__sockets { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.area b { font-size: var(--type-2); font-weight: var(--weight-figure); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-muted); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key b { font-weight: var(--weight-name); color: var(--text); }
.else { display: grid; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.else p { margin: 0; }
.else :deep(a) { display: block; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; text-underline-offset: 4px; }
/* The sheet gives no room at its sides to what it holds. */
.group { display: grid; grid-template-columns: 10rem minmax(0, 1fr); gap: var(--space-4) var(--space-5); padding: var(--space-5); }
.group h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.providers { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 18rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.one { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); }
.one__words { display: grid; align-content: start; gap: var(--space-1); min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.one__words p { margin: 0; }
.one__name { justify-self: start; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.one__name:hover { text-decoration-line: underline; }
.one__words .quiet, .says { color: var(--text-muted); }
.one__read { font-weight: var(--weight-name); color: var(--teal-ink); }
.one__proven { font-weight: var(--weight-name); color: var(--text); }
.says { font-size: var(--type-1); }
.one__words .asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
@media (max-width: 760px) {
  .group { grid-template-columns: minmax(0, 1fr); padding-inline: var(--space-4); }
  .area { grid-template-columns: minmax(0, 1fr) auto; row-gap: var(--space-2); padding: var(--space-2) var(--space-3); border-radius: var(--corner-small); }
  .area__sockets { grid-area: 2 / 1 / auto / span 2; }
}
</style>
