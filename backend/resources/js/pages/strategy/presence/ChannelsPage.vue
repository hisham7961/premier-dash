<script setup>
/* Our channels as anybody sees them: how often each publishes, or why what it shows is not known. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChannelRecord from '../../../components/strategy/presence/ChannelRecord.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { dayOf, labelOf, lookOf } from '../../../lib/strategy/presence.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const opened = useOpened('channel');
const channels = useStrategyResource((ask) => ask('/presence/channels'), { ready: () => opened.id.value === null, also: () => opened.id.value === null });
const rows = computed(() => (channels.data.value?.data ?? []).map((one) => {
    const { key, tone } = lookOf(one);

    return {
        key: one.id, name: inLocale(one, 'name', locale.value) ?? one.host, to: opened.at(one.id), state: t(`strategy.presence.looks.${key}`), tone,
        about: [
            labelOf(one.kind, locale.value),
            one.rhythm ? `${word('aWeek', { n: one.rhythm.a_week })}. ${word('lastOn', { day: dayOf(one.rhythm.last_on, locale.value) })}` : word('unread'),
            sentenceOf(one.why_not_read, locale.value),
        ],
    };
}));
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.channels')" :subtitle="word('subtitle')">
    <ChannelRecord v-if="opened.id.value" :id="opened.id.value" :key="opened.id.value" @back="opened.close()" />
    <CenterRegion v-else :title="t('strategy.presence.home.channels')" :resource="channels" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <template #empty><OpenableLink class="way" to="/strategy/assets">{{ word('toAssets') }}</OpenableLink></template>
      <RowList :rows="rows" />
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
