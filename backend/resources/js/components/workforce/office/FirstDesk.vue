<script setup>
/*
 * The house on its first day: its rooms stand lit and nobody sits in them. In the place of whoever needs somebody stands the first step.
 * Whoever may not take it reads the same on the ground of the page, without the lime.
 */
import { computed } from 'vue';
import SideCard from './SideCard.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const STUDIO = '/workforce/studio';
const { t } = useI18n();
const opens = useOpenable();
const mayBegin = computed(() => opens(STUDIO) !== null);
</script>

<template>
  <SideCard class="desk" :title="t('workforce.office.firstDesk.title')" :look="mayBegin ? 'need' : null">
    <p class="desk__what">{{ t(`workforce.office.firstDesk.${mayBegin ? 'what' : 'waits'}`) }}</p>
    <UiButton v-if="mayBegin" class="desk__act" variant="primary" :to="STUDIO">{{ t('workforce.office.toStudio') }}</UiButton>
  </SideCard>
</template>

<style scoped>
.desk {
    --bone: var(--hq-on-need);
    --on-bone: var(--hq-need-b);
}
.desk :deep(h2) { text-wrap: balance; font-size: var(--type-5); line-height: var(--leading-head); }
.desk__what { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.desk__act { margin-block-start: var(--space-5); }
/* In a hand it stands over the house: the step first, and then where it leads. */
@media (max-width: 999px) { .desk.desk { order: -1; } }
</style>
