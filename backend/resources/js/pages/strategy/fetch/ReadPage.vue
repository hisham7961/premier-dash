<script setup>
/* One public page as it was read: what it said leads, each fact with the words it was read from, beside how the last visit went and its days. */
import { computed } from 'vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import SaidOnPage from '../../../components/strategy/fetch/SaidOnPage.vue';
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
    { key: 'changed', label: t('strategy.fetch.page.changed'), value: at(one.value.changed_at), sentence: true, note: versions.value.length === 1 && things.value.length > 0 && !isShort.value ? versions.value[0].when : null },
]);
const signs = computed(() => newest.value?.signs ?? []);
const doubted = computed(() => one.value.facts.flatMap((fact) => fact.doubts.map((doubt) => ({ key: `${fact.id}-${doubt.code}`, says: said(doubt, locale.value) }))));
/** A page that could not be read, or of which something is doubted, asks for a look. */
const asks = computed(() => one.value.reason !== null || signs.value.length > 0 || doubted.value.length > 0);

/** What it costs and whether it is to be had are what a page of a thing is opened for. */
const rankOf = (fact) => ['price', 'availability'].indexOf(fact.attribute.code) + 1 || 3;
/** The facts about one thing stand together, and the thing the page says most of comes first. */
const things = computed(() => {
    const found = new Map();
    one.value.facts.forEach((fact) => found.set(fact.item, [...(found.get(fact.item) ?? []), fact]));

    return [...found].map(([key, all]) => {
        const name = all.find(({ about }) => about)?.about ?? null;
        // A name that only repeats the heading over it says nothing, unless it is all that is said.
        const rows = all.filter((fact) => !['name', 'title'].includes(fact.attribute.code) || fact.value !== name).sort((some, other) => rankOf(some) - rankOf(other));

        return { key, name, rows: (rows.length > 0 ? rows : all).map((fact) => ({
            id: fact.id, label: said(fact.attribute, locale.value), value: valueOf(fact), how: howOf(fact) === usualHow.value ? null : howOf(fact), doubts: fact.doubts.map((doubt) => ({ key: doubt.code, says: said(doubt, locale.value) })),
            quoted: quoted(fact) === name ? null : quoted(fact), language: fact.language, translations: fact.translations.map((other) => ({ ...other, by: t('strategy.fetch.page.translatedBy', { name: other.by, date: day(other.on) }) })),
        })) };
    }).sort((some, other) => other.rows.length - some.rows.length);
});
/** A page that says little has room for its course under what it says; under more than that the course has a place of its own. */
const isShort = computed(() => versions.value.length > 0 && things.value.reduce((sum, { rows }) => sum + rows.length, 0) <= 3);
/** The two things most is said of lead; the rest stand under them. */
const further = computed(() => things.value.slice(2));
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
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[124, 150]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.title || one.host" :within="{ label: one.host }">
      <template #actions><UiButton v-if="mayTranslate" :loading="busy" @click="translate">{{ t('strategy.fetch.page.translate') }}</UiButton></template>
      <Gripping form="step" :rows="[124, 150]" :wide="8">
        <template #lead="{ grips }">
          <Tile v-if="things.length > 0" rank="lead" :title="t('strategy.fetch.page.facts')" :period="one.facts_in_all > one.facts.length ? t('strategy.fetch.page.firstFacts', { shown: formatNumber(one.facts.length, { locale }), all: formatNumber(one.facts_in_all, { locale }) }) : null" :wide="12" :grips="grips">
            <SaidOnPage leads :things="things.slice(0, 2)" />
            <VersionLine v-if="isShort" class="line" :versions="versions" :label="t('strategy.fetch.versions.title')" />
            <template #foot><p class="note">{{ [`${t('strategy.fetch.page.subtitle')}.`, t('strategy.fetch.page.factsNote'), usualHow && t('strategy.fetch.page.usually', { how: usualHow })].filter(Boolean).join(' ') }}</p><a class="address" :href="one.address" target="_blank" rel="noopener noreferrer"><bdi>{{ one.address }}</bdi></a></template>
          </Tile>
          <Tile v-else rank="lead" :title="versions.length > 1 ? tn('strategy.fetch.versions.note', versions.length) : t('strategy.fetch.versions.title')" :wide="12" :grips="grips">
            <template v-if="versions.length > 0"><VersionLine class="line" :versions="versions" :label="t('strategy.fetch.versions.title')" /><p class="note">{{ t('strategy.fetch.page.noFacts') }}</p></template>
            <p v-else class="line never">{{ t('strategy.fetch.versions.none') }}</p>
            <template #foot><p class="note">{{ t('strategy.fetch.page.subtitle') }}</p><a class="address" :href="one.address" target="_blank" rel="noopener noreferrer"><bdi>{{ one.address }}</bdi></a></template>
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

      <PageSection v-if="further.length > 0" :title="t('strategy.fetch.page.further')">
        <FirstFew v-slot="{ rows }" :rows="further" :most="12"><SaidOnPage :things="rows" /></FirstFew>
      </PageSection>
      <PageSection v-if="things.length > 0 && versions.length > 1 && !isShort" :title="t('strategy.fetch.versions.title')"><VersionLine :versions="versions" :label="t('strategy.fetch.versions.title')" /></PageSection>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.address { font-size: var(--type-1); color: var(--text-2); overflow-wrap: anywhere; }
.line { margin-block: auto; padding-block-start: var(--space-4); }
.state { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.why, .note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note { color: var(--text-3); }
.never { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
</style>
