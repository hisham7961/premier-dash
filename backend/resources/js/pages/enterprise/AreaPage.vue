<script setup>
/*
 * One of the nine areas of the center: its pages as a short table of contents, and the one that is open. The first
 * opens first, and the last one read when somebody comes back. The server says whether the area is open to this reader
 * and what stands in it; while nothing does, the page says why and where the first step is. The tower shows the other
 * areas and the companies as well.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AreasOfTheCenter from '../../components/enterprise/AreasOfTheCenter.vue';
import CompaniesOfTheCenter from '../../components/enterprise/CompaniesOfTheCenter.vue';
import EnterprisePage from '../../components/enterprise/EnterprisePage.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import StateBlock from '../../components/StateBlock.vue';
import NoAnswer from '../../components/enterprise/opening/NoAnswer.vue';
import ViewContents from '../../components/enterprise/ViewContents.vue';
import ViewPage from '../../components/enterprise/ViewPage.vue';
import WaitingOpening from '../../components/enterprise/opening/WaitingOpening.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { pagesWithin } from '../../lib/enterprise/center.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useCompaniesInView, useEnterpriseResource, useEnterpriseView } from '../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../stores/enterprise.js';
import { useEnterpriseViewsStore } from '../../stores/enterpriseViews.js';
import { useI18n } from '../../i18n/index.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useOpenable } from '../../composables/useOpenable.js';

const { t, locale } = useI18n();
const opens = useOpenable();
const isNarrow = useNarrow();
const store = useEnterpriseStore();
const read = useEnterpriseViewsStore();
const route = useRoute();
const router = useRouter();
const { id, key } = route.meta.page;
const here = route.path;
const inView = useCompaniesInView();
const { scope } = useEnterpriseView();

const area = computed(() => store.told?.data?.areas.find((one) => one.key === key) ?? null);
const isReady = computed(() => area.value?.state === 'ready');
const isTower = key === 'tower';
/** Where systems are connected the way to connect one stands at the head, for whoever may. */
const begins = computed(() => (key === 'integrations' && scope.value?.kind === 'company' && opens('/enterprise/integrations/catalogue', 'connect') !== null ? { path: '/enterprise/integrations/catalogue', query: { entity: String(scope.value.id) } } : null));
/** What an area with nothing in it waits for, each said of the companies it is true of and of no other. */
const waits = computed(() => {
    const of = { noSource: [], notActive: [], noView: [] };
    inView.value.forEach((one) => of[one.sources === 0 ? 'noSource' : one.sources_active === 0 ? 'notActive' : 'noView'].push(asWritten(inLocale(one, 'name', locale.value))));

    return Object.entries(of).filter(([, names]) => names.length > 0).map(([why, names]) => ({ why, said: t(`enterprise.base.area.${why}`, { companies: formatList(names, locale.value) }) }));
});
const hasFirstStep = computed(() => key !== 'integrations' && waits.value.some(({ why }) => why !== 'noView'));
const said = (words) => words?.[locale.value] ?? words?.en ?? null;
/**
 * An area with nothing in it says what it would hold, and not only that it is empty: the reader is here because they
 * wanted an answer, and "nothing here yet" without the question it would have answered tells them nothing about
 * whether it is worth connecting anything. The server's own sentence for the area is that question.
 */
const wouldHold = computed(() => sentenceOf(area.value?.about, locale.value));

const offered = useEnterpriseResource((ask) => ask('/views', { area: key }), { ready: () => isReady.value });
const views = computed(() => offered.data.value?.data?.views ?? []);
/** Pages of their own that belong here too, each where this reader may open it. */
const besides = computed(() => pagesWithin(id).filter(({ to }) => opens(to) !== null).map(({ to, name }) => ({ to, name: t(name) })));
const isAnswered = computed(() => !['idle', 'loading'].includes(offered.state.value));
/** Not before the views are known, or the list would grow under the eyes of whoever reads it. */
const isListed = computed(() => (!isReady.value || offered.data.value !== null) && (besides.value.length > 0 || views.value.length > 1));
const whose = computed(() => (scope.value === null ? null : scope.value.kind === 'group' ? scope.value.ids.join(',') : String(scope.value.id)));

/** The one the address names, even where the contents do not: whether it is theirs is the server's to say. Else the last one read, else the first. */
const open = computed((before) => {
    if (route.path !== here) return before ?? null;
    if (typeof route.query.view === 'string' && route.query.view !== '') return route.query.view;

    return (views.value.find((one) => one.key === read.last[key]) ?? views.value[0])?.key ?? null;
});
/** The areas and the companies of the center stand with the view that is about them; where the tower has none, both stand here. */
const stands = (view) => !views.value.some((one) => one.key === view) || open.value === view;
watch([open, views], () => { if (views.value.some((one) => one.key === open.value)) read.remember(key, open.value); }, { immediate: true });
</script>

<template>
  <!-- Where the area cannot answer, its question is said once, by the state that explains why; not twice, 150px apart. -->
  <EnterprisePage :title="t(`enterprise.base.pages.${key}`)" :subtitle="area?.state === 'closed' ? wouldHold : null">
    <template v-if="begins && isAnswered && !isListed" #actions><UiButton size="sm" variant="primary" @click="router.push(begins)">{{ t('enterprise.center.pages.catalogue') }}</UiButton></template>
    <StateBlock v-if="area === null" state="missing" :title="t('enterprise.base.area.missing')" />
    <div v-else class="area" :class="{ 'area--listed': isListed }">
      <ViewContents v-if="isListed" :views="views" :besides="besides" :open="open"><template #end><div class="area__end"><UiButton v-if="begins && !isNarrow" size="sm" variant="primary" @click="router.push(begins)">{{ t('enterprise.center.pages.catalogue') }}</UiButton><div id="view-acts" class="area__acts" /></div></template></ViewContents>
      <NoAnswer v-if="area.state === 'closed'" state="forbidden" :title="t('enterprise.base.area.closed')" :body="said(area.needs)" />
      <!--
          Nothing here yet: what the area would answer, then why it cannot answer it for each company it is true of,
          each on its own line, and then the one step that changes it. Where this is the place systems are connected,
          that step is connecting one, and not a way back to the page the reader is already on.
      -->
      <NoAnswer v-else-if="area.state === 'empty'" state="empty" :title="t('enterprise.base.area.emptyTitle')" :body="wouldHold">
        <ul class="area__waits"><li v-for="one in waits" :key="one.why">{{ one.said }}</li></ul>
        <UiButton v-if="begins" size="sm" variant="primary" @click="router.push(begins)">{{ t('enterprise.center.pages.catalogue') }}</UiButton>
        <UiButton v-else-if="hasFirstStep && opens('/enterprise/integrations')" size="sm" variant="primary" @click="router.push('/enterprise/integrations')">{{ t('enterprise.base.area.toIntegrations') }}</UiButton>
      </NoAnswer>
      <!-- Which views there are is asked first, and the answer after it: both are waited for in the one shape. -->
      <WaitingOpening v-else-if="offered.data.value === null && ['idle', 'loading'].includes(offered.state.value)" state />
      <ResourceState v-else :resource="offered" :rows="6">
        <ViewPage v-if="open !== null && whose !== null" :key="open" class="area__view" :view="open" :companies="whose" :about="wouldHold" :beside="isListed" />
      </ResourceState>
      <!-- On a phone what is read comes first, and the step that adds to it stands at its end; it is among the contents over it as well. -->
      <UiButton v-if="isListed && begins && isNarrow" variant="primary" class="area__begins" @click="router.push(begins)">{{ t('enterprise.center.pages.catalogue') }}</UiButton>
    </div>

    <template v-if="isTower && store.told">
      <AreasOfTheCenter v-if="stands('tower.areas')" :areas="store.told.data.areas" />
      <CompaniesOfTheCenter v-if="stands('tower.companies')" :companies="store.companies" />
    </template>
  </EnterprisePage>
</template>

<style scoped>
.area__waits { max-inline-size: 60ch; margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.area__waits li + li { margin-block-start: var(--space-2); }
.area { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.area__view { min-width: 0; }
.area__begins { inline-size: 100%; }
.area__end { display: flex; flex: none; align-items: center; gap: var(--space-2); margin-inline-start: auto; }
.area__acts { display: flex; flex: none; gap: var(--space-1); }
/* What the view brings with it, two marks as a rule, has its place before it is there. */
@media (max-width: 899px) { .area__acts { min-block-size: 44px; } .area__acts:empty { inline-size: 92px; } }
</style>
