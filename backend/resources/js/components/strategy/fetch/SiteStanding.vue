<script setup>
/* What a site wants of us: what nobody has said of it yet, or that it is to be read again; with the acts that change how it stands together. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { onSignal } from '../../../lib/signal.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ site: { type: Object, required: true }, busy: { type: Boolean, default: false }, grips: { type: Object, default: () => ({}) } });
defineEmits(['reopen', 'ask']);
const { t, locale } = useI18n();
const isOpen = computed(() => props.site.standing.code === 'open');
const wants = computed(() => !isOpen.value || props.site.limits.length > 0);
</script>

<template>
  <Tile v-bind="wants ? onSignal(true) : { hue: 'teal' }" class="wants" :title="t('strategy.fetch.site.wants')" :wide="12" :grips="grips">
    <p v-if="!isOpen" class="wants__says">{{ t(`strategy.fetch.site.${site.standing.code}Note`) }}</p>
    <p v-for="limit in site.limits" :key="limit.code" :class="{ wants__says: isOpen }">{{ said(limit, locale) }}</p>
    <p v-if="!wants" class="wants__says">{{ t('strategy.fetch.site.wantsNothing') }}</p>
    <div class="wants__acts">
      <UiButton v-if="!isOpen" size="sm" variant="primary" :loading="busy" @click="$emit('reopen')">{{ t('strategy.fetch.site.open') }}</UiButton>
      <UiButton size="sm" :variant="isOpen && wants ? 'primary' : 'secondary'" @click="$emit('ask', 'rules')">{{ t('strategy.fetch.site.change') }}</UiButton>
      <UiButton v-if="isOpen" size="sm" @click="$emit('ask', 'paused')">{{ t('strategy.fetch.site.pause') }}</UiButton>
      <UiButton v-if="site.standing.code !== 'excluded'" size="sm" @click="$emit('ask', 'excluded')">{{ t('strategy.fetch.site.exclude') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.wants p { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.wants .wants__says { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.wants__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; }
</style>
