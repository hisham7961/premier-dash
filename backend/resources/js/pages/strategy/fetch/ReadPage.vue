<script setup>
/* One public page as it was read: what it said and when, each fact with the words it was read from. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { readValue } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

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
    { key: 'state', label: t('strategy.fetch.page.state'), value: said(one.value.state, locale.value), note: said(one.value.reason, locale.value), sentence: true },
    { key: 'canonical', label: t('strategy.fetch.page.canonical'), value: one.value.canonical_address === one.value.address ? null : one.value.canonical_address },
    { key: 'visited', label: t('strategy.fetch.page.visited'), value: at(one.value.visited_at), sentence: true },
    { key: 'read', label: t('strategy.fetch.page.read'), value: at(one.value.read_at) ?? t('strategy.fetch.neverYet'), sentence: true },
    { key: 'published', label: t('strategy.fetch.page.published'), value: day(newest.value?.published_on), sentence: true },
    { key: 'changed', label: t('strategy.fetch.page.changed'), value: at(one.value.changed_at), sentence: true },
]);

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

const columns = computed(() => ['number', 'observed', 'published', 'why'].map((key) => ({ key, label: t(`strategy.fetch.versions.${key}`), nothing: (row) => !row[key] })));
const versions = computed(() => one.value.versions.map((version) => ({
    id: version.number, number: formatNumber(version.number, { locale: locale.value }), observed: at(version.observed_at), published: day(version.published_on), why: t(`strategy.fetch.versions.because.${version.because}`),
})));

const mayTranslate = computed(() => auth.can('strategy.use_ai') && one.value.facts.length > 0);
const wanted = computed(() => (locale.value === 'ar' ? 'ar' : 'en'));
const translate = async () => { if (await run(() => center.post(`/sources/pages/${id.value}/translation`, { language: wanted.value }))) await read.load(); };
</script>

<template>
  <RecordState page :resource="read" :title="t('strategy.fetch.page.missing')" :body="t('strategy.fetch.page.missingBody')">
    <StrategyPage v-if="one" :title="one.title || one.host" :subtitle="t('strategy.fetch.page.subtitle')" :within="{ label: one.host }">
      <template #actions><UiButton v-if="mayTranslate" :loading="busy" @click="translate">{{ t('strategy.fetch.page.translate') }}</UiButton></template>
      <a class="address" :href="one.address" target="_blank" rel="noopener noreferrer"><bdi>{{ one.address }}</bdi></a>
      <RefusalNote :reasons="refusals" />
      <FactList :facts="facts" />
      <AlertBanner v-for="sign in newest?.signs ?? []" :key="sign.code" :body="said(sign, locale)" />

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
                    <span class="fact__how">{{ formatFacts([said(fact.nature, locale), said(fact.method, locale)], locale) }}</span>
                    <StatusChip v-for="doubt in fact.doubts" :key="doubt.code" tone="warning" :label="said(doubt, locale)" />
                    <q v-if="quoted(fact)" :lang="fact.language"><bdi>{{ quoted(fact) }}</bdi></q>
                    <p v-for="other in fact.translations" :key="other.language" class="fact__translated"><bdi :lang="other.language">{{ other.words }}</bdi><span>{{ t('strategy.fetch.page.translatedBy', { name: other.by, date: day(other.on) }) }}</span></p>
                  </dd>
                </div>
              </dl>
            </li>
          </ul>
        </FirstFew>
      </PageSection>

      <PageSection framed :title="t('strategy.fetch.versions.title')" :subtitle="tn('strategy.fetch.versions.note', versions.length)">
        <DataTable :columns="columns" :rows="versions" :state="versions.length === 0 ? 'empty' : 'ready'" :empty-text="t('strategy.fetch.versions.none')" />
      </PageSection>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.address { font-size: var(--type-1); overflow-wrap: anywhere; }
.things { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.thing { padding: var(--space-3) var(--space-4); }
.thing + .thing { border-block-start: 1px solid var(--border); }
.thing h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.thing dl { margin: 0; }
.fact { display: grid; grid-template-columns: minmax(8rem, 12rem) 1fr; gap: var(--space-1) var(--space-4); padding-block: var(--space-1); }
.fact dt { font-size: var(--type-1); color: var(--text-muted); }
.fact dd { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; min-width: 0; font-size: var(--type-1); }
.fact__value { font-weight: 500; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.fact__how { font-size: var(--type-1); color: var(--text-muted); }
.fact q, .fact__translated { flex-basis: 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.fact__translated span { margin-inline-start: var(--space-2); }
@media (max-width: 560px) { .fact { grid-template-columns: 1fr; } }
</style>
