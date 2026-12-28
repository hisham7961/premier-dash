<script setup>
/* The company as a stranger finds it, at one glance: whether its sites answer, what is wrong on them, and which channels can be seen at all. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import FindingList from '../../../components/strategy/presence/FindingList.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { dayOf, labelOf, lookOf, percentOf } from '../../../lib/strategy/presence.js';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.home.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const presence = useStrategyResource((ask) => ask('/presence'));
const now = computed(() => presence.data.value?.data ?? null);
const isBare = computed(() => now.value.sites.length === 0 && now.value.channels.length === 0);

const columns = computed(() => [
    { key: 'site', label: word('site'), primary: true, prose: true }, { key: 'answers', label: word('answers') }, { key: 'worst', label: word('worst') },
    { key: 'walked', label: word('walked') }, { key: 'certificate', label: word('certificate') },
]);
const SEVERITIES = ['critical', 'high', 'medium', 'low'];
const pathOf = (row) => `/strategy/presence/${row.id}`;
const lookAt = (one) => { const { key, tone } = lookOf(one); return { state: t(`strategy.presence.looks.${key}`), tone }; };
const sites = computed(() => now.value.sites.map((one) => ({ ...one, title: inLocale(one, 'name', locale.value) ?? one.host })));
const channels = computed(() => now.value.channels.map((one) => ({
    key: one.id, name: inLocale(one, 'name', locale.value) ?? one.host, to: `/strategy/channels?channel=${one.id}`, ...lookAt(one),
    about: [labelOf(one.kind, locale.value), sentenceOf(one.why_not_read, locale.value), one.tried_at ? word('lastLook', { when: formatDateTime(one.tried_at, locale.value) }) : null],
})));
/** How many findings are open, by how much they weigh: the worst first, and none that is not there. */
const open = computed(() => formatList(SEVERITIES.filter((one) => now.value.open_findings[one] > 0).map((one) => word('openOf', { n: count(now.value.open_findings[one]), severity: t(`strategy.parts.severity.${one}`) })), locale.value));
const standing = computed(() => [
    { key: 'score', label: word('score'), value: now.value.score?.value ? word('scoreIs', { value: pointsOf(now.value.score.value, locale.value) }) : word('noScore'), note: now.value.score?.value ? word('scoreOn', { day: dayOf(now.value.score.on, locale.value) }) : null, to: '/strategy/brand-score' },
    { key: 'open', label: word('openFindings'), value: sites.value.length > 0 ? open.value || word('noneOpen') : null, sentence: true },
    { key: 'mentions', label: word('mentions'), value: count(now.value.mentions_to_look_at), to: '/strategy/reputation?issue=any&state=open' },
    { key: 'advice', label: word('advice'), value: count(now.value.advice_to_decide), to: '/strategy/presence-advice?state=proposed' },
]);
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.presence')" :subtitle="word('subtitle')">
    <ResourceState :resource="presence" :rows="6">
      <div class="parts">
        <NothingYet v-if="isBare" :text="word('nothing')"><OpenableLink class="way" to="/strategy/onboarding">{{ word('toProfile') }}</OpenableLink></NothingYet>
        <template v-else>
          <CenterRegion :title="word('elsewhere')"><FactList :facts="standing" /></CenterRegion>
          <CenterRegion :title="word('sites')" :is-empty="() => sites.length === 0" :empty="word('noSite')">
            <DataTable :columns="columns" :rows="sites" :row-to="pathOf">
              <template #cell-site="{ row }">
                <router-link class="name" :to="pathOf(row)" @click.stop><bdi>{{ row.title }}</bdi></router-link>
                <span class="more"><bdi>{{ row.host }}</bdi></span>
              </template>
              <template #cell-answers="{ row }">
                <div v-if="row.answered.percent !== null">{{ isolateFigures(percentOf(row.answered.percent, locale)) }} <span class="more">{{ isolateFigures(tn('strategy.presence.home.answersOf', row.answered.known)) }}</span></div>
                <template v-else>{{ lookAt(row).state }}</template>
              </template>
              <template #cell-worst="{ row }"><span v-if="row.worst" class="worst"><SeverityChip :severity="row.worst" /> {{ count(row.open_findings) }}</span><template v-else>{{ word('noneOpen') }}</template></template>
              <template #cell-walked="{ row }">
                <div>
                  {{ row.walked_at ? dayOf(row.walked_at, locale) : word('never') }}
                  <span v-if="row.walked_at" class="more">{{ isolateFigures(tn(`strategy.presence.home.${row.is_walk_whole ? 'whole' : 'partly'}`, row.pages_read)) }}</span>
                </div>
              </template>
              <template #cell-certificate="{ row }">{{ dayOf(row.certificate_until, locale) ?? t('strategy.presence.notKnown') }}</template>
            </DataTable>
          </CenterRegion>
          <FindingList v-if="sites.length > 0" />
          <CenterRegion :title="word('channels')" :is-empty="() => channels.length === 0" :empty="word('noChannel')"><RowList :rows="channels" /></CenterRegion>
        </template>
        <section v-if="now.readiness.state !== 'ready' && !isBare" class="open">
          <p>{{ word('exploratory') }}</p>
          <GapsNote :gaps="now.readiness.gaps" />
          <OpenableLink class="way" to="/strategy/onboarding">{{ word('toProfile') }}</OpenableLink>
        </section>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); min-width: 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.worst { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.open { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.open p { margin: 0 0 var(--space-2); }
</style>
