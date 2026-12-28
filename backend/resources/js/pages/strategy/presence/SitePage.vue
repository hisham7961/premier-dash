<script setup>
/* One of our sites: what was found on it first, then how it answers, how long it takes, its pages, and those of competitors beside it. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FindingList from '../../../components/strategy/presence/FindingList.vue';
import FindingRecord from '../../../components/strategy/presence/FindingRecord.vue';
import LookNow from '../../../components/strategy/presence/LookNow.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SiteBeside from '../../../components/strategy/presence/SiteBeside.vue';
import SitePages from '../../../components/strategy/presence/SitePages.vue';
import SiteStanding from '../../../components/strategy/presence/SiteStanding.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import WebLink from '../../../components/strategy/presence/WebLink.vue';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed((before) => (route.params.site ? Number(route.params.site) : before));
const opened = useOpened('finding');
const site = useStrategyResource((ask) => ask(`/presence/sites/${id.value}`), { also: () => id.value });
const one = computed(() => site.data.value?.data ?? null);
const name = computed(() => inLocale(one.value, 'name', locale.value) ?? one.value.host);
const about = computed(() => formatFacts([countryName(one.value.country, locale.value), languageName(one.value.language, locale.value)].filter(Boolean), locale.value));
</script>

<template>
  <RecordState page :resource="site" :title="t('strategy.presence.missing')" :body="t('strategy.presence.missingBody')">
    <StrategyPage v-if="one" :title="name" :subtitle="t('strategy.presence.site.subtitle')">
      <template #actions>
        <OpenableLink class="way" :to="`/strategy/presence-advice?place=${one.id}`">{{ t('strategy.presence.site.advice') }}</OpenableLink>
        <LookNow :place="one.id" />
      </template>
      <p class="about"><WebLink :address="one.address" /><span v-if="about">{{ about }}</span></p>
      <FindingRecord v-if="opened.id.value" :id="opened.id.value" @back="opened.close()" />
      <template v-else>
        <FindingList :site="one.id" />
        <SiteStanding :site="one" />
        <SitePages :site="one.id" />
        <CenterRegion :title="t('strategy.presence.site.beside')" :subtitle="one.beside_peers.peers.length > 0 ? t('strategy.presence.site.besideSubtitle') : null"><SiteBeside :beside="one.beside_peers" /></CenterRegion>
      </template>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
