<script setup>
/* The address of the center itself, where no page stands yet: it leads to the first one that is this reader's. */
import { useRouter } from 'vue-router';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { wayIntoStrategy } from '../../lib/strategy/center.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const router = useRouter();
const way = wayIntoStrategy(useOpenable());
if (way !== null) router.replace(way);
</script>

<template>
  <PageBody>
    <StateBlock v-if="way === null" state="forbidden" page :title="t('strategy.web.closed.firstTitle')" :body="t('strategy.web.closed.firstBody')" />
    <StateBlock v-else state="loading" page />
  </PageBody>
</template>
