<script setup>
/*
 * How the public web is read for every company here: whether it is read at all, each way to it with its
 * state, the public lists that are searched, and the sites that were read.
 */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import ClosedPart from '../../../components/ClosedPart.vue';
import PageSection from '../../../components/PageSection.vue';
import PublicLists from '../../../components/strategy/fetch/PublicLists.vue';
import ReadSites from '../../../components/strategy/fetch/ReadSites.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import WaysToTheWeb from '../../../components/strategy/fetch/WaysToTheWeb.vue';
import { formatNumber } from '../../../lib/format.js';
import { useAct } from '../../../composables/useAct.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const center = useStrategyApi();
const sources = useStrategyResource((ask) => ask('/sources'));
const now = computed(() => sources.data.value?.data ?? null);
const { busy, refusals, run } = useAct();

const isRead = computed(() => now.value.is_allowed_here && !now.value.is_paused);
const COUNTED = ['hosts', 'pages', 'visits_in_a_day', 'resting', 'closed'];
const counted = computed(() => COUNTED.map((key) => ({ key, label: t(`strategy.fetch.counts.${key}`), value: formatNumber(now.value.counts[key], { locale: locale.value }) })));

const turn = async () => { if (await run(() => center.put('/sources/pause', { paused: !now.value.is_paused }))) await sources.load(); };
</script>

<template>
  <StrategyPage :title="t('strategy.fetch.title')" :subtitle="t('strategy.fetch.subtitle')">
    <ResourceState :resource="sources" :rows="8">
      <section class="standing">
        <div class="standing__row">
          <StatusChip :tone="isRead ? 'positive' : 'warning'" :label="t(isRead ? 'strategy.fetch.isRead' : 'strategy.fetch.isHeld')" />
          <p>{{ t(isRead ? 'strategy.fetch.isReadNote' : now.is_allowed_here ? 'strategy.fetch.isHeldNote' : 'strategy.fetch.notAllowedNote') }}</p>
          <UiButton v-if="now.may_manage && now.is_allowed_here" :variant="now.is_paused ? 'primary' : 'danger-quiet'" :loading="busy" @click="turn">{{ t(now.is_paused ? 'strategy.fetch.resume' : 'strategy.fetch.pause') }}</UiButton>
        </div>
        <RefusalNote :reasons="refusals" />
        <dl class="counts">
          <div v-for="one in counted" :key="one.key"><dt>{{ one.label }}</dt><dd class="num">{{ one.value }}</dd></div>
        </dl>
      </section>

      <WaysToTheWeb :ways="now.adapters" :services="now.services" :may-manage="now.may_manage" @changed="sources.load()" />
      <PublicLists :lists="now.lists" :known="now.known_lists" :may-manage="now.may_manage" @changed="sources.load()" />
    </ResourceState>

    <ClosedPart part="sites" />
    <ReadSites v-if="now?.may_manage" @changed="sources.load()" />

    <PageSection :title="t('strategy.fetch.never.title')">
      <AlertBanner tone="info" :body="t('strategy.fetch.never.body')" />
    </PageSection>
  </StrategyPage>
</template>

<style scoped>
.standing { display: grid; gap: var(--space-3); }
.standing__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.standing__row p { flex: 1 1 260px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; padding-block: var(--space-3); border-block: 1px solid var(--border); }
.counts dt { font-size: var(--type-1); color: var(--text-muted); }
.counts dd { margin: 0; font-size: var(--type-3); font-weight: 500; font-variant-numeric: tabular-nums; }
</style>
