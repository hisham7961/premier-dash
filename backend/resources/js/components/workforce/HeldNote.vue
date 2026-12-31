<script setup>
/*
 * The office in view is paused or stopped. It stands over every page of the office on a low piece of one hue, amber while it only
 * waits and coral once it was stopped: that it is so and since when, why, what it means for whoever reads, and where it is lifted.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import Piece from '../layout/Piece.vue';
import SinceWhen from './shared/SinceWhen.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ office: { type: Object, required: true } });

const { t } = useI18n();
const opens = useOpenable();
const route = useRoute();
const state = computed(() => (props.office.state === 'stopped' ? 'stopped' : 'paused'));
/** On that page itself there is nowhere to go. */
const way = computed(() => (route.path === '/workforce/emergency' ? null : opens('/workforce/emergency')));
</script>

<template>
  <Piece class="held" :hue="state === 'stopped' ? 'coral' : 'amber'" role="status">
    <span class="held__mark" aria-hidden="true"><UiIcon :name="state === 'stopped' ? 'stop' : 'pause'" :size="20" /></span>
    <div class="held__words">
      <p class="held__state">{{ t(`workforce.shell.held.${state}Name`) }} <SinceWhen v-if="office.state_at" class="held__since" :since="office.state_at" /></p>
      <p v-if="office.state_reason" class="held__why"><bdi dir="auto">{{ office.state_reason }}</bdi></p>
      <p class="held__means">{{ t(`workforce.shell.held.${state}`) }}</p>
    </div>
    <UiButton v-if="way" class="held__way" size="sm" :to="way">{{ t('workforce.shell.held.way') }}</UiButton>
  </Piece>
</template>

<style scoped>
.held { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-4); margin: 0 var(--space-4); padding: var(--space-3) var(--space-5); color: var(--text); }
.held__mark { flex: none; display: grid; place-items: center; inline-size: 40px; block-size: 40px; border-radius: var(--corner-pill); background: var(--on); color: var(--off); }
.held__words { flex: 1 1 200px; min-width: 0; display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.held__words p { margin: 0; overflow-wrap: anywhere; }
.held__state { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.held__since { font-size: var(--type-1); font-weight: var(--weight-text); }
.held__why { font-size: var(--type-2); }
@media (min-width: 900px) { .held { align-items: center; margin: 0 0 var(--space-2); } }
</style>
