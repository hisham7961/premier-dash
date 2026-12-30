<script setup>
/*
 * Which countries this entity sold to, was paid from and paid into, what it did with the owner's
 * other legal entities, and beneath that what it sold and bought over the same days.
 *
 * It leads with sales abroad, on the bar of all sales: what crossed the border stands whole, what stayed at home is pale. A customer with no country in Odoo may be anywhere, so where there is
 * one the figure is a span; and a payment nobody entered in Odoo is not in Odoo, so what was paid is
 * at least what is shown. Sales are cut once more by whom they went to and by state, with whoever Odoo
 * says too little about in a column or a line of their own. Every line opens the documents it was
 * added up from.
 */
import { computed } from 'vue';
import AmountBar from '../../components/legal/crossBorder/AmountBar.vue';
import CountryLanes from '../../components/legal/crossBorder/CountryLanes.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import SoldTo from '../../components/legal/crossBorder/SoldTo.vue';
import Stretch from '../../components/marks/Stretch.vue';
import Tile from '../../components/layout/Tile.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WhatIsTraded from '../../components/legal/crossBorder/WhatIsTraded.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { MOVEMENTS, countedIn, linkBehind, longestOf, missingAmounts, partsClosed, partsOpen, reachOf, stripOf } from '../../lib/dealings.js';
import { formatDateRange, formatList } from '../../lib/format.js';
import { inLocale, saidIn } from '../../lib/bilingual.js';
import { unavailableText } from '../../lib/metric.js';

/** Where nothing stands beside the first window it takes the whole row. */
const Plain = (_, { slots }) => slots.lead({ grips: null });
Plain.inheritAttrs = false;

const { t, tn, locale } = useI18n();
const say = computed(() => ({ t, tn, locale: locale.value }));

const { period } = useFilingPeriod();
const { query, setFilter } = useListQuery({ defaults: { company: null }, onChange: () => dealings.load() });
const dealings = useEntityResource(
    (entity, signal) => api.dealings(entity, { from: period.value.from, to: period.value.to, company: query.company ?? undefined }, signal),
    () => period.value.key,
);

/* What it traded is asked for beside this, and not where this was refused: one refusal is said once. */
const isAsked = computed(() => ['idle', 'loading', 'ready'].includes(dealings.state.value));

const data = computed(() => dealings.data.value?.data ?? null);
const meta = computed(() => dealings.data.value?.meta ?? null);
const parts = computed(() => data.value?.parts ?? {});
const open = computed(() => partsOpen(parts.value));
const home = computed(() => saidIn(data.value?.home, locale.value));

/* The page's question is about whichever part of the books this reader may open first. */
const lead = computed(() => open.value.find((part) => part !== 'own_entities') ?? null);
const leading = computed(() => parts.value[lead.value]);
const leadLabel = computed(() => (home.value
    ? t(`legal.crossBorder.dealing.lead.${lead.value}`, { country: home.value })
    : t(`legal.crossBorder.dealing.leadAbroad.${lead.value}`)));

const figures = computed(() => stripOf(parts.value, lead.value, say.value));

/* Beside the first figure the others: those that have none for one and the same reason stand together over it. */
const others = computed(() => [...Map.groupBy(figures.value.slice(1), ({ key, metric }) => (metric?.state === 'unavailable' ? unavailableText(metric, t, locale.value) : key))]
    .map(([key, some]) => ({ ...some[0], key, label: formatList(some.map(({ label }) => label), locale.value) })));

const books = computed(() => [
    { value: '', label: t('legal.crossBorder.dealing.allBooks') },
    ...(meta.value?.companies ?? []).map((company) => ({ value: company.id, label: company.name })),
]);

const ways = computed(() => MOVEMENTS.filter((part) => open.value.includes(part) && !parts.value[part].why));
const countries = computed(() => (data.value?.countries ?? []).map((row) => ({ ...row, id: row.country?.code ?? 'none' })));
const own = computed(() => (data.value?.own_entities ?? []).map((row) => ({ ...row, id: row.entity.id })));

/* All of what the page leads with as one bar: what went abroad first, then what nobody can place, then what stayed at home. */
/** Abroad, nobody can place it, at home. */
const SIDES = [['full', 'sky'], ['open', 'amber'], ['rest', 'chalk']];
const across = computed(() => {
    const rows = leading.value?.why ? [] : countries.value.filter((row) => row[lead.value]);
    const most = longestOf([leading.value?.total?.amount]);
    const at = (row) => (row.is_home ? 2 : row.country ? 0 : 1);

    return rows.map((row) => ({ row, at: at(row), reach: reachOf(row[lead.value].amount, most), name: row.country ? saidIn(row.country, locale.value) : t('legal.crossBorder.dealing.noCountry') }))
        .filter(({ reach }) => reach).sort((a, b) => a.at - b.at || b.reach.high - a.reach.high);
});

/** Whose the parts of that bar are, by the side of the border they lie on. */
const sides = computed(() => [0, 1, 2].map((at) => ({ at, names: formatList(across.value.filter((one) => one.at === at).map(({ name }) => name), locale.value) })).filter(({ names }) => names));

/* The same sales once more: whom they went to in each country, and the state on the address. */
const sold = computed(() => (parts.value.sales?.is_open && !parts.value.sales.why ? parts.value.sales : null));
const soldTo = computed(() => countries.value.filter(({ sales }) => sales).map((row) => ({ ...row, ...row.sales.customers })));
const everywhere = computed(() => sold.value?.customers ?? {});
const soldToNotes = computed(() => {
    const unknown = sold.value?.customers.not_known;

    return unknown ? [tn('legal.crossBorder.dealing.unknownCustomers', unknown.documents)] : [];
});

const states = computed(() => (data.value?.states.rows ?? []).map((row) => ({ ...row, id: `${row.country.code} ${row.state ?? ''}` })));
const longestState = computed(() => longestOf(states.value.map(({ amount }) => amount)));
const longestOwn = computed(() => longestOf(own.value.flatMap(({ sold: out, bought }) => [out?.amount, bought?.amount])));

const behind = (part, row, customer) => linkBehind(part, row, query.company, customer);
const counted = (part, cell) => isolateFigures(countedIn(part, cell, say.value));

const notes = computed(() => {
    const unsorted = ['received', 'paid'].reduce((sum, part) => sum + (parts.value[part]?.unsorted ?? 0), 0);

    return [
        // How a country was found, where one was: a company that is not on Odoo has no contacts there.
        ways.value.length > 0 ? inLocale(meta.value, 'note', locale.value) : null,
        unsorted > 0 ? tn('legal.crossBorder.dealing.unsorted', unsorted) : null,
        ...missingAmounts([...countries.value, ...own.value], say.value),
        partsClosed(parts.value, say.value),
    ].filter(Boolean);
});
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <FilterBar v-if="books.length > 2" class="filters">
      <UiField :label="t('legal.crossBorder.dealing.books')" for-id="dealings-books">
        <UiSelect id="dealings-books" :model-value="query.company ?? ''" :options="books" @update:model-value="setFilter('company', $event || null)" />
      </UiField>
    </FilterBar>

    <ResourceState :resource="dealings" :rows="6">
      <NothingYet v-if="lead === null" :text="t('legal.crossBorder.dealing.closed')" />
      <template v-else>
        <component :is="figures.length > 0 ? Gripping : Plain" form="step" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="leadLabel" :wide="12" :grips="grips">
              <p class="count"><FigureText class="big" :metric="leading.why ?? leading.abroad.amount" reason /></p>
              <template v-if="!leading.why">
                <div v-if="across.length > 1" class="across" aria-hidden="true">
                  <span v-for="{ row, at, reach } in across" :key="row.id" :class="{ 'across--home': at === 2 }" :style="{ inlineSize: `max(${reach.high * 100}%, 6px)` }">
                    <Stretch :look="SIDES[at][0]" :hue="SIDES[at][1]" :round="14" />
                  </span>
                </div>
                <ul v-if="across.length > 1" class="names">
                  <li v-for="side in sides" :key="side.at"><i aria-hidden="true"><Stretch :look="SIDES[side.at][0]" :hue="SIDES[side.at][1]" :round="4" /></i>{{ side.names }}</li>
                </ul>
              </template>
              <div class="scope">
                <p>{{ isolateFigures(formatDateRange(meta.from, meta.to, locale)) }}</p>
                <p v-if="!leading.why">{{ inLocale(leading, 'source', locale) }}</p>
                <p v-if="!leading.why && leading.abroad.because && leading.abroad.at_least">{{ saidIn(leading.abroad.because, locale) }}</p>
              </div>
            </Tile>
          </template>
          <template v-if="figures.length > 0" #beside="{ grips }">
            <Tile hue="teal" :title="figures[0].label" :wide="12" :grips="grips">
              <p class="second"><FigureText class="big" :metric="figures[0].metric" reason /></p>
              <p v-if="figures[0].note" class="note">{{ figures[0].note }}</p>
              <dl v-if="others.length > 0" class="others">
                <div v-for="one in others" :key="one.key"><dt>{{ one.label }}</dt><dd><FigureText :metric="one.metric" reason /><small v-if="one.note && one.note !== figures[0].note">{{ one.note }}</small></dd></div>
              </dl>
            </Tile>
          </template>
        </component>

        <Sheet v-if="ways.length > 0">
          <SheetPart :title="t('legal.crossBorder.dealing.byCountry')">
            <CountryLanes v-if="countries.length > 0" :countries="countries" :parts="ways" :behind="behind" :counted="counted" />
            <NothingYet v-else :text="t('legal.crossBorder.dealing.nothing')" />
            <ListNotes :notes="notes" />
          </SheetPart>
          <template v-if="soldTo.length > 0">
            <SheetPart :title="t('legal.crossBorder.dealing.toWhom')" :note="t('legal.crossBorder.dealing.toWhomNote')">
              <SoldTo :countries="soldTo" :everywhere="everywhere" :behind="behind" :counted="counted" />
              <ListNotes :notes="soldToNotes" />
            </SheetPart>
            <SheetPart :title="t('legal.crossBorder.dealing.byState')" :note="t('legal.crossBorder.dealing.byStateNote')">
              <ul v-if="states.length > 0" class="short">
                <li v-for="row in states" :key="row.id">
                  <p><bdi>{{ row.state ?? t('legal.crossBorder.dealing.noState') }}</bdi><small>{{ saidIn(row.country, locale) }}</small></p>
                  <div class="amount"><AmountBar :metric="row.amount" :most="longestState" /><FigureText :metric="row.amount" /> <router-link :to="behind('sales', row)">{{ counted('sales', row) }}</router-link></div>
                </li>
              </ul>
              <NothingYet v-else :text="data.states.why ? unavailableText(data.states.why, t, locale) : t('legal.crossBorder.dealing.noStates')" />
            </SheetPart>
          </template>
          <SheetPart v-if="open.includes('own_entities') && !parts.own_entities.why" :title="t('legal.crossBorder.dealing.withOwn')" :note="inLocale(parts.own_entities, 'source', locale)">
            <ul v-if="own.length > 0" class="short">
              <li v-for="row in own" :key="row.id">
                <p><bdi>{{ inLocale(row.entity, 'name', locale) }}</bdi></p>
                <div v-for="side in ['sold', 'bought']" :key="side" class="amount">
                  <span class="side">{{ t(`legal.crossBorder.dealing.${side}`) }}</span>
                  <template v-if="row[side]"><AmountBar :metric="row[side].amount" :most="longestOwn" :hue="side === 'sold' ? 'sky' : 'orchid'" /><FigureText :metric="row[side].amount" /> <router-link :to="behind(side, row)">{{ counted(side, row[side]) }}</router-link></template>
                  <span v-else class="side">{{ t('legal.crossBorder.dealing.none') }}</span>
                </div>
              </li>
            </ul>
            <NothingYet v-else :text="t('legal.crossBorder.dealing.noneWithOwn')">
              <router-link to="/legal/cross-border/related-parties" class="more">{{ t('legal.crossBorder.dealing.toRegister') }}</router-link>
            </NothingYet>
          </SheetPart>
        </Sheet>
        <ListNotes v-else :notes="notes" />
      </template>
    </ResourceState>

    <WhatIsTraded v-if="isAsked" :company="query.company" />
  </LegalPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.count { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); }
.second { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); }
.across { display: flex; flex: 1 1 64px; gap: var(--space-1); min-block-size: 64px; max-block-size: 112px; margin-block: var(--space-5) var(--space-3); }
.across > span { position: relative; flex: 0 1 auto; min-inline-size: 6px; }
.across > .across--home { flex: 1 1 0; }
.across .stretch { position: absolute; inset: 0; block-size: 100%; }
.names { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.names li { display: inline-flex; align-items: center; gap: var(--space-2); }
.names i { flex: none; inline-size: 12px; block-size: 12px; }
.names i > .stretch { block-size: 100%; }
.scope { margin-block-start: auto; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.scope p, .note { margin: 0; }
.note { font-size: var(--type-1); line-height: var(--leading-body); }
.others { display: grid; gap: var(--space-2); margin: auto 0 0; padding-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.others div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.others dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.short { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.short li { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-2) var(--space-5); padding-block: var(--space-3); }
.short li + li { border-block-start: 1px solid var(--line); }
.short p { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.short a { color: var(--text-2); text-underline-offset: 4px; }
small, .side { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.more { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
</style>
