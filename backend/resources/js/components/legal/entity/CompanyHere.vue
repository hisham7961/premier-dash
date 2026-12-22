<script setup>
/* What a page says of one company, once that company is known to be in reach, or why there is nothing to say. */
import StateBlock from '../../StateBlock.vue';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';

defineProps({ rows: { type: Number, default: 8 } });

const { t } = useI18n();
const { company } = useEntityRecord();
const directory = useLegalEntityStore();
</script>

<template>
  <slot v-if="company" />
  <StateBlock v-else-if="directory.state === 'ready'" state="empty" :title="t('legal.entities.notHere')" :body="t('legal.entities.notHereBody')" :retryable="false" />
  <StateBlock v-else :state="directory.state === 'idle' ? 'loading' : directory.state" :rows="rows" @retry="directory.load()" />
</template>
