<script setup>
/* One brief as it was written, as far as it is open to this reader. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BriefBody from '../../../components/strategy/office/BriefBody.vue';
import BriefHead from '../../../components/strategy/office/BriefHead.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useBriefWork } from '../../../composables/useBriefWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed((before) => (route.name === 'strategy.brief' || !before ? Number(route.params.brief) : before));
const read = useStrategyResource((ask) => ask(`/office/briefs/${id.value}`), { also: () => id.value });
const brief = computed(() => read.data.value?.data ?? null);
const work = useBriefWork(() => brief.value);
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="t('strategy.office.brief.missing')" :body="t('strategy.office.brief.missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read" :rows="8">
    <StrategyPage v-if="brief" :title="sentenceOf(brief.title, locale)">
      <BriefHead :brief="brief" :work="work" @done="read.load()" />
      <BriefBody :brief="brief" :work="work" />
    </StrategyPage>
  </ResourceState>
</template>
