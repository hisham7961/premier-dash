<script setup>
/* What is not known yet: the gaps of a profile, `[{ section, kind, said }]`, or the sentences themselves. */
import SaidLines from './SaidLines.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({ gaps: { type: Array, default: () => [] } });

const { t } = useI18n();
</script>

<template>
  <SaidLines :said="gaps" :title="t('strategy.parts.gaps')" />
</template>
