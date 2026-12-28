<script setup>
/* Under a list of facts: what holds of each of them beside which nothing else is said. */
import { computed } from 'vue';
import NoteLine from '../ui/NoteLine.vue';
import { formatDate, formatFacts } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What `provideUsual` gave. */
    usual: { type: Object, required: true },
});

const { t, locale } = useI18n();
const says = computed(() => [
    props.usual.standing ? t(`strategy.parts.standing.${props.usual.standing}`) : null,
    props.usual.as_of ? t('strategy.parts.fresh.asOf', { day: formatDate(props.usual.as_of, locale.value) }) : null,
].filter(Boolean));
</script>

<template>
  <NoteLine v-if="says.length > 0" :notes="[t('strategy.parts.usual', { what: formatFacts(says, locale) })]" />
</template>
