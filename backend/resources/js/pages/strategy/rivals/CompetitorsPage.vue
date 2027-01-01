<script setup>
/*
 * Who takes customers from us: how near each stands to us, what weighed most at them lately, and then the list, first those of whom
 * something was seen. Whom the research suggested is no competitor before a person says so.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegister from '../../../components/strategy/CenterRegister.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NearField from '../../../components/marks/NearField.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PriceMove from '../../../components/strategy/rivals/PriceMove.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { changeAsMatter, labelOf, KIND_HUES, PARTY_TONES } from '../../../lib/strategy/rivals.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useComing } from '../../../composables/useComing.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const { choices, fields } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.directory.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const list = useStrategyList((ask, params) => ask('/rivals', params), ['state', 'kind', 'words'], { opens: { state: 'all' } });
const isComing = useComing(list.resource);
const { meta, filters, set } = list;
/** What weighed most at them, the newest first. */
const news = useStrategyResource((ask) => ask('/rival-changes', { weight: 'material', per_page: 3 }));
const lately = computed(() => (news.data.value?.data ?? []).slice(0, 3).map((one) => changeAsMatter(one, locale.value, word('news'))));
const dialog = useDialog((answer) => { if (answer?.data) router.push(`/strategy/competitors/${answer.data.id}`); });
const name = () => dialog.ask(() => ({ title: word('name'), body: word('nameNote'), size: 'lg', action: word('name'), said: word('named'), fields: fields.rival.value, send: (body) => center.post('/rivals', body) }));
const mayName = computed(() => auth.can('strategy.manage_watchlists'));

const lenses = computed(() => [{ key: '', label: word('live') }, ...choices('states', ['suggested', 'confirmed', 'excluded', 'rejected']).slice(1).map(({ value, label }) => ({ key: value, label })), { key: 'all', label: t('strategy.parts.region.everything') }]);
const near = ref(null);
const at = (id) => `/strategy/competitors/${id}`;
const placesOf = (codes) => (codes?.length ? formatList(codes.slice(0, 3).map((code) => countryName(code, locale.value)), locale.value) : t('strategy.parts.notKnown'));
const rows = computed(() => list.rows.value.map((one) => ({
    id: one.id, one, name: inLocale(one, 'name', locale.value), kind: labelOf(one.kind, locale.value), hue: KIND_HUES[one.kind.value] ?? 'graphite', markets: placesOf(one.markets),
    // One engine works out both. A kind that somebody said is no answer of it.
    before: sentenceOf(one.fit?.out_of_date ?? (one.kind.is_said_by_a_person ? null : one.kind.out_of_date), locale.value),
    read: one.last_read_at ? `${word('columns.read')}: ${formatDate(one.last_read_at, locale.value)}` : word(one.pages > 0 ? 'neverRead' : 'noPage'),
})));
/** Nothing was seen of them and nobody has to say anything about them: a name, and no row of nothings. */
const isOnlyNamed = ({ one, before }) => !one.fit?.value && !before && one.items === 0 && one.material_changes === 0 && one.pages === 0 && !one.our_company && one.state.value === 'confirmed';
const seen = computed(() => rows.value.filter((row) => !isOnlyNamed(row)).sort((row, other) => Number(other.one.fit?.value ?? -1) - Number(row.one.fit?.value ?? -1)));
const named = computed(() => {
    const groups = new Map();
    for (const row of rows.value.filter(isOnlyNamed)) groups.set(row.kind, [...(groups.get(row.kind) ?? []), row]);

    return [...groups].map(([kind, all]) => ({ kind, hue: all[0].hue, all }));
});
const columns = computed(() => [['name', { primary: true }], ['fit', { sentence: true, figure: true }], ['markets', { sentence: true }], ['seenOf', { sentence: true }]].map(([key, more]) => ({ key, label: key === 'seenOf' ? word(key) : word(`columns.${key}`), ...more })));

const marks = computed(() => rows.value.map(({ id, one, name: called, kind, hue }) => ({ key: id, name: called, kind, hue, fit: one.fit?.value ?? null, moved: one.material_changes > 0, to: at(id) })));
/** On a phone the first row is what the page is asked for, and what can be done stands in the piece that leads. */
const narrow = useNarrow('row');
const isInLead = computed(() => narrow.value && marks.value.length > 0);
const notWorkedOut = computed(() => marks.value.filter(({ fit }) => fit === null).length);
/** With more of them on other pages the field and its counts are of these alone. */
const isPart = computed(() => (meta.value?.total ?? 0) > rows.value.length);
const nearNote = computed(() => [word('nearNote'), isPart.value ? isolateFigures(word('ofThese', { n: count(rows.value.length), of: count(meta.value.total) })) : null].filter(Boolean).join(' '));
const kinds = computed(() => [...new Map(rows.value.map(({ kind, hue }) => [kind, hue]))].map(([kind, hue]) => ({ kind, hue, held: rows.value.filter((row) => row.kind === kind).length })));
</script>

<template>
  <StrategyPage :title="t('strategy.rivals.pages.competitors')" :subtitle="word('subtitle')">
    <template v-if="!isInLead" #actions>
      <OpenableLink class="way" to="/strategy/comparisons">{{ t('strategy.rivals.pages.comparisons') }}</OpenableLink>
      <OpenableLink class="way" to="/strategy/changes">{{ t('strategy.rivals.pages.changes') }}</OpenableLink>
      <UiButton v-if="mayName" variant="primary" @click="name">{{ word('name') }}</UiButton>
    </template>

    <Gripping v-if="marks.length > 0" form="step" :rows="[232, 176]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('near')" :wide="12" :grips="grips">
          <template v-if="isInLead && mayName" #acts><UiButton size="sm" @click="name">{{ word('name') }}</UiButton></template>
          <NearField v-model:near="near" class="nearest" :items="marks" :label="word('near')" :us="word('us')" :unknown="word('noFit')" />
          <template #foot>
            <ul class="kinds"><li v-for="one in kinds" :key="one.kind" :class="`hue-${one.hue}`"><i aria-hidden="true" />{{ one.kind }} <b class="num">{{ count(one.held) }}</b></li><li v-if="notWorkedOut > 0" class="kinds__open"><i aria-hidden="true" />{{ isolateFigures(word('notNear', { n: count(notWorkedOut) })) }}</li></ul>
            <p class="note">{{ nearNote }}</p>
            <p v-if="isInLead" class="ways"><OpenableLink class="way" to="/strategy/comparisons">{{ t('strategy.rivals.pages.comparisons') }}</OpenableLink><OpenableLink class="way" to="/strategy/changes">{{ t('strategy.rivals.pages.changes') }}</OpenableLink></p>
          </template>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <NeedsYou v-if="news.data.value" :title="word('news')" :items="lately" :nothing="word('noNews')" :grips="grips" :more="{ label: word('allChanges'), to: '/strategy/changes' }">
          <template #first="{ item }"><PriceMove v-if="item.one.is?.amount" class="moved" :was="item.one.was" :is="item.one.is" :percent="item.one.percent" bars /></template>
        </NeedsYou>
        <Tile v-else :title="word('news')" :wide="12"><ResourceState :resource="news" :rows="2" /></Tile>
      </template>
      <Tile v-if="lately.length > 1" :title="word('newest')" :wide="12">
        <ol class="before"><li v-for="item in lately.slice(1)" :key="item.key"><span class="before__day">{{ item.when }}</span><OpenableLink :to="item.to">{{ item.title }}</OpenableLink><PriceMove v-if="item.one.is?.amount" :was="item.one.was" :is="item.one.is" /></li></ol>
      </Tile>
    </Gripping>
    <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[525]" />
    <!-- What weighed at them is no part of the list: it stands where nobody is drawn and where the list does not come. -->
    <NeedsYou v-else-if="news.data.value && (lately.length > 0 || !list.isFirst?.value)" :title="word('news')" :items="lately" :nothing="word('noNews')" :more="{ label: word('allChanges'), to: '/strategy/changes' }">
      <template #first="{ item }"><PriceMove v-if="item.one.is?.amount" class="moved" :was="item.one.was" :is="item.one.is" :percent="item.one.percent" bars /></template>
    </NeedsYou>
    <Tile v-else-if="!news.data.value" :title="word('news')" :wide="12"><ResourceState :resource="news" :rows="2" /></Tile>

    <CenterRegister opening="line" :label="word('title')" :list="list" :lenses="lenses" :on="filters.state" :withheld="meta?.withheld === true" @lens="set({ state: $event })">
      <template #bar>
        <FilterBar>
          <SearchField id="rivals-search" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
          <UiField :label="word('columns.kind')" for-id="rivals-kind"><UiSelect id="rivals-kind" :options="choices('kinds', ['direct', 'indirect', 'aspirational', 'open'])" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
        </FilterBar>
      </template>
      <DataTable v-if="seen.length > 0" :columns="columns" :rows="seen" :row-to="(row) => at(row.id)">
        <template #cell-name="{ row }">
          <span class="who" :class="`hue-${row.hue}`" @pointerenter="near = row.id" @pointerleave="near = null"><OpenableLink class="name" :to="at(row.id)"><bdi>{{ row.name }}</bdi></OpenableLink>
            <span class="line">{{ row.kind }}<template v-if="row.one.domain">{{ locale === 'ar' ? '، ' : ', ' }}<bdi dir="ltr">{{ row.one.domain }}</bdi></template></span>
            <span v-if="row.one.our_company" class="line">{{ t('strategy.rivals.standing.ourCompany', { name: inLocale(row.one.our_company, 'name', locale) }) }}</span>
            <StatusChip v-if="row.one.state.value !== 'confirmed'" :tone="PARTY_TONES[row.one.state.value]" :label="labelOf(row.one.state, locale)" />
          </span>
        </template>
        <template #cell-fit="{ row }">
          <div v-if="row.one.fit?.value" class="fit"><b class="num">{{ pointsOf(row.one.fit.value, locale) }}</b><small>{{ isolateFigures(t('strategy.parts.coverage.says', { share: shareOf(row.one.fit.coverage, locale) })) }}</small></div>
          <span v-else class="line">{{ word('noFit') }}</span>
          <span v-if="row.before" class="line">{{ row.before }}</span>
        </template>
        <template #cell-seenOf="{ row }"><div><span v-if="row.one.material_changes > 0" class="moves"><i aria-hidden="true" />{{ isolateFigures(word('moved', { n: count(row.one.material_changes) })) }}</span>{{ isolateFigures(word('itemsSeen', { n: count(row.one.items) })) }}<span class="line">{{ row.read }}</span><span v-if="row.one.pages_not_read > 0" class="line">{{ word('notRead', { n: count(row.one.pages_not_read), of: count(row.one.pages) }) }}</span></div></template>
      </DataTable>
      <NothingHere v-if="rows.length === 0" :list="list" :none="word('none')" :opens-with="word('live')"><UiButton v-if="mayName" size="sm" @click="name">{{ word('name') }}</UiButton></NothingHere>
      <section v-if="named.length > 0" class="named">
        <h3>{{ word('namedOnly.title') }}</h3><p class="note">{{ word('namedOnly.note') }}</p>
        <div v-for="group in named" :key="group.kind" class="named__kind" :class="`hue-${group.hue}`">
          <h4><i aria-hidden="true" />{{ group.kind }}</h4>
          <ul><li v-for="row in group.all" :key="row.id"><OpenableLink :to="at(row.id)" @pointerenter="near = row.id" @pointerleave="near = null"><bdi>{{ row.name }}</bdi><small>{{ row.markets }}</small></OpenableLink></li></ul>
        </div>
      </section>
      <FoldedPart v-if="meta?.readiness.gaps.length > 0" class="gaps" :label="word('gaps', { n: count(meta.readiness.gaps.length) })"><p class="note">{{ word('gapsNote') }}</p><GapsNote :gaps="meta.readiness.gaps" /><OpenableLink class="way" to="/strategy/knowledge">{{ word('toProfile') }}</OpenableLink></FoldedPart>
    </CenterRegister>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); margin: var(--space-2) 0 0; }
.nearest { margin-block-start: auto; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.kinds { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-2); padding: 0; list-style: none; font-size: var(--type-1); }
.kinds li { display: inline-flex; align-items: center; gap: var(--space-2); }
.kinds i, .named h4 i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--hue); }
.kinds__open i { background: none; box-shadow: inset 0 0 0 2px var(--text-3); }
.moved { margin-block-start: var(--space-3); }
.before { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.before li { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-2); line-height: var(--leading-head); }
.before a { color: var(--text); font-weight: var(--weight-name); text-decoration: none; overflow-wrap: anywhere; }
.before a:hover, .name:hover { text-decoration: underline; }
.before__day { font-size: var(--type-1); color: var(--text-3); }
.who { display: block; }
.name { font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.line { display: block; width: fit-content; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.moves { display: flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-name); }
.moves i { flex: none; inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); box-shadow: 0 0 0 2px var(--signal-ink); }
.fit { display: grid; justify-items: start; line-height: var(--leading-head); }
.fit b { font-size: var(--type-4); font-weight: var(--weight-figure); }
.fit small, .moves { white-space: nowrap; }
.fit small { font-size: var(--type-0); color: var(--text-3); }
.named { display: grid; gap: var(--space-3); padding: var(--space-5) var(--space-5) var(--space-5); }
/* In a row of a phone every value stands at the far edge, and so do the words under it. */
@media (max-width: 640px) { .named { padding-inline: var(--space-4); } .fit { justify-items: end; } .moves { justify-content: flex-end; } :deep(td:not(.td--primary)) .line { margin-inline-start: auto; } }
.named h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.named h3 + .note { margin-block-start: calc(-1 * var(--space-2)); }
.named__kind { display: grid; gap: var(--space-2); }
.named h4 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.named ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.named a { display: grid; align-content: center; min-block-size: 52px; padding: var(--space-1) var(--space-4); border-radius: var(--corner-inner); background: var(--up); color: var(--text); font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); text-decoration: none; }
.named a:hover { box-shadow: inset 0 0 0 1.5px var(--hue); }
.named small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }
.gaps { margin-block-start: var(--space-4); }
@media (min-width: 900px) { .named__kind { grid-template-columns: 12rem minmax(0, 1fr); align-items: start; } .named h4 { min-block-size: 52px; } }
</style>
