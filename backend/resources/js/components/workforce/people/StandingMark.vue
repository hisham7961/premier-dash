<script setup>
/* How a colleague stands, in the words they chose themselves. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { standingOf } from '../../../lib/workforce/colleagues.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const said = computed(() => standingOf(props.one, t, locale.value));
</script>

<template>
  <span class="stands"><template v-if="said"><StatusChip :tone="said.tone" :label="said.label" /><small v-if="said.until">{{ isolateFigures(said.until) }}</small></template><small v-else>{{ t('workforce.people.people.notSaid') }}</small></span>
</template>

<style scoped>
.stands { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.stands small { font-size: var(--type-0); color: var(--text-muted); }
</style>
