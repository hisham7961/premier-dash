<script setup>
/* How grave a point is, as a mark before its name: a full stop for what is critical, a half one for what is high, a ring for what is medium, and an empty place where nothing presses. Its word is there for whoever cannot see it. */
import { GRAVITY_HUES } from '../../../lib/strategy/office.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ severity: { type: String, default: null } });
const { t } = useI18n();
</script>

<template>
  <span class="gravity" :class="[`is-${severity ?? 'low'}`, `hue-${GRAVITY_HUES[severity] ?? 'rest'}`]"><span v-if="severity && severity !== 'low'" class="sr-only">{{ t(`strategy.parts.severity.${severity}`) }}</span></span>
</template>

<style scoped>
.gravity { position: relative; flex: none; display: inline-block; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 2px var(--hue); }
.is-critical { background: var(--hue); }
.is-high { background: linear-gradient(0deg, var(--hue) 50%, transparent 50%); }
.is-low { scale: 0.45; background: var(--hue); }
</style>
