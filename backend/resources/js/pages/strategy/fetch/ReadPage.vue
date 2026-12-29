<script setup>
/* One public page as it was read: what it said and when, each fact with the words it was read from. */
import { computed } from 'vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import ListNotes from '../../../components/legal/ListNotes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import VersionLine from '../../../components/strategy/know/VersionLine.vue';
import { formatDate, formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { readValue } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const id = computed((before) => route.params.page ?? before);
const read = useStrategyResource((ask) => ask(`/sources/pages/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const { busy, refusals, run } = useAct();

const at = (value) => (value ? formatDateTime(value, locale.value) : null);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const newest = computed(() => one.value.versions[0] ?? null);
const facts = computed(() => [
    { key: 'canonical', label: t('strategy.fetch.page.canonical'), value: one.value.canonical_address === one.value.address ? null : one.value.canonical_address },
    { key: 'visited', label: t('strategy.fetch.page.visited'), value: at(one.value.visited_at), sentence: true },
    { key: 'read', label: t('strategy.fetch.page.read'), value: at(one.value.read_at) ?? t('strategy.fetch.neverYet'), sentence: true },
    { key: 'published', label: t('strategy.fetch.page.published'), value: day(newest.value?.published_on), sentence: true },
    { key: 'changed', label: t('strategy.fetch.page.changed'), value: at(one.value.changed_at), sentence: true },
]);
const signs = computed(() => newest.value?.signs ?? []);
const doubted = computed(() => one.value.facts.flatMap((fact) => fact.doubts.map((doubt) => ({ key: `${fact.id}-${doubt.code}`, says: said(doubt, locale.value) }))));
/** A page that could not be read, or of which something is doubted, asks for a look. */
const asks = computed(() => one.value.reason !== null || signs.value.length > 0 || doubted.value.length > 0);

/** The facts about one thing stand together, in the order they were found. */
const things = computed(() => {
    const found = new Map();
    one.value.facts.forEach((fact) => found.set(fact.item, [...(found.get(fact.item) ?? []), fact]));

    return [...found].map(([key, all]) => {
        const name = all.find(({ about }) => about)?.about ?? null;
        // A name that only repeats the heading over it says nothing, unless it is all that is said.
        const rows = all.filter((fact) => fact.attribute.code !== 'name' || fact.value !== name);

        return { key, name, rows: rows.length > 0 ? rows : all };
    });
});
const STOCK = ['in_stock', 'out_of_stock', 'limited', 'in_store_only', 'pre_order', 'back_order', 'made_to_order', 'reserved', 'discontinued'];
const isStock = (fact) => fact.attribute.code === 'availability' && STOCK.includes(fact.value);
const valueOf = (fact) => (isStock(fact) ? t(`strategy.presence.stock.${fact.value}`) : readValue(fact, locale.value, fact.attribute.code));
/** The words it was read from, where they are more than the value once more. */
const quoted = (fact) => (isStock(fact) || fact.excerpt === String(fact.value) ? null : fact.excerpt);

const howOf = (fact) => formatFacts([said(fact.nature, locale.value), said(fact.method, locale.value)], locale.value);
/** How most of them were found is said once under them. */
const usualHow = computed(() => theUsual(one.value.facts.map(howOf)));
const versions = computed(() => [...one.value.versions].reverse().map((version) => ({
    key: version.number, name: day(version.observed_at), when: t(`strategy.fetch.versions.because.${version.because}`), note: version.published_on ? t('strategy.fetch.versions.publishedOn', { day: day(version.published_on) }) : null, isNow: version.number === newest.value.number,
})));

const mayTranslate = computed(() => auth.can('strategy.use_ai') && one.value.facts.length > 0);
const wanted = computed(() => (locale.value === 'ar' ? 'ar' : 'en'));
const translate = async () => { if (await run(() => center.post(`/sources/pages/${id.value}/translation`, { language: wanted.value }))) await read.load(); };
</script>

<template>
  <RecordState page :resource="read" :title="t('strategy.fetch.page.missing')" :body="t('strategy.fetch.page.missingBody')">
    <StrategyPage v-if="one" :title="one.title || one.host" :subtitle="t('strategy.fetch.page.subtitle')" :within="{ label: one.host }">
      <template #actions><UiButton v-if="mayTranslate" :loading="busy" @click="translate">{{ t('strategy.fetch.page.translate') }}</UiButton></template>
      <Gripping form="step" :rows="[124, 150]" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="versions.length > 0 ? tn('strategy.fetch.versions.note', versions.length) : t('strategy.fetch.versions.title')" :wide="12" :grips="grips">
            <VersionLine v-if="versions.length > 0" class="line" :versions="versions" :label="t('strategy.fetch.versions.title')" />
            <p v-else class="line none">{{ t('strategy.fetch.versions.none') }}</p>
            <template #foot><a class="address" :href="one.address" target="_blank" rel="noopener noreferrer"><bdi>{{ one.address }}</bdi></a></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="asks ? 'signal' : null" :title="t('strategy.fetch.page.state')" :wide="12" :grips="grips">
            <p class="state">{{ said(one.state, locale) }}</p>
            <p v-if="one.reason" class="why">{{ said(one.reason, locale) }}</p>
            <p v-for="sign in signs" :key="sign.code" class="why">{{ said(sign, locale) }}</p>
            <p v-for="doubt in doubted.slice(0, 2)" :key="doubt.key" class="why">{{ doubt.says }}</p>
          </Tile>
        </template>
        <Tile :title="t('strategy.fetch.page.days')" :wide="12"><FactList :facts="facts" /></Tile>
      </Gripping>
      <RefusalNote :reasons="refusals" />

      <PageSection :title="t('strategy.fetch.page.facts')" :subtitle="one.facts_in_all > one.facts.length ? t('strategy.fetch.page.firstFacts', { shown: formatNumber(one.facts.length, { locale }), all: formatNumber(one.facts_in_all, { locale }) }) : t('strategy.fetch.page.factsNote')">
        <NothingYet v-if="things.length === 0" :text="t('strategy.fetch.page.noFacts')" />
        <FirstFew v-else v-slot="{ rows }" :rows="things" :most="12">
          <ul class="things">
            <li v-for="thing in rows" :key="thing.key" class="thing">
              <h3 v-if="thing.name"><bdi>{{ thing.name }}</bdi></h3>
              <dl>
                <div v-for="fact in thing.rows" :key="fact.id" class="fact">
                  <dt>{{ said(fact.attribute, locale) }}</dt>
                  <dd>
                    <bdi class="fact__value">{{ valueOf(fact) }}</bdi>
                    <span v-if="howOf(fact) !== usualHow" class="fact__how">{{ howOf(fact) }}</span>
                    <StatusChip v-for="doubt in fact.doubts" :key="doubt.code" tone="warning" :label="said(doubt, locale)" />
                    <q v-if="quoted(fact) && quoted(fact) !== thing.name" :lang="fact.language"><bdi dir="auto">{{ quoted(fact) }}</bdi></q>
                    <p v-for="other in fact.translations" :key="other.language" class="fact__translated"><bdi :lang="other.language">{{ other.words }}</bdi><span>{{ t('strategy.fetch.page.translatedBy', { name: other.by, date: day(other.on) }) }}</span></p>
                  </dd>
                </div>
              </dl>
            </li>
          </ul>
        </FirstFew>
        <ListNotes v-if="usualHow" :notes="[usualHow]" />
      </PageSection>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.address { font-size: var(--type-1); color: var(--text-2); overflow-wrap: anywhere; }
.line { margin-block: auto; }
.state { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.why, .none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.things { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.thing { padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.thing h3 { margin: 0 0 var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.thing dl { margin: 0; }
.fact { display: grid; grid-template-columns: minmax(6rem, 9rem) minmax(0, 1fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-1); }
.fact dt { font-size: var(--type-1); color: var(--text-3); }
.fact dd { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; min-width: 0; font-size: var(--type-1); }
.fact__value { font-size: var(--type-2); font-weight: var(--weight-name); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.fact__how { font-size: var(--type-1); color: var(--text-3); }
.fact q::before, .fact q::after { content: none; }
.fact q bdi::before { content: open-quote; }
.fact q bdi::after { content: close-quote; }
.fact q bdi:dir(ltr) { quotes: '“' '”'; }
.fact q bdi:dir(rtl) { quotes: '«' '»'; }
.fact q, .fact__translated { flex-basis: 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.fact__translated span { margin-inline-start: var(--space-2); }
@media (max-width: 560px) { .fact { grid-template-columns: 1fr; } }
</style>
