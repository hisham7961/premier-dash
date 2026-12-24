<script setup>
/* What could be done about the sites, the channels and what is said of us, by priority. Every step is a person's, and a draft stays a draft. */
import AdviceList from '../../../components/strategy/presence/AdviceList.vue';
import AdviceRecord from '../../../components/strategy/presence/AdviceRecord.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';

const { t } = useI18n();
const opened = useOpened('advice');
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.presenceAdvice')" :subtitle="t('strategy.presence.advice.subtitle')">
    <AdviceRecord v-if="opened.id.value" :id="opened.id.value" :key="opened.id.value" @back="opened.close()" />
    <AdviceList v-else :to="opened.at" />
  </StrategyPage>
</template>
