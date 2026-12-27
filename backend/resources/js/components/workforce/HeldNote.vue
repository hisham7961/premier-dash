<script setup>
/* The office in view is paused or stopped: what that means for whoever reads it, and where it is lifted. */
import { computed } from 'vue';
import OpenableLink from '../legal/OpenableLink.vue';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ office: { type: Object, required: true } });

const { t } = useI18n();
const isStopped = computed(() => props.office.state === 'stopped');
</script>

<template>
  <div class="held" :class="{ 'held--stopped': isStopped }" role="status">
    <UiIcon :name="isStopped ? 'stop' : 'pause'" :size="18" />
    <p>{{ t(isStopped ? 'workforce.shell.held.stopped' : 'workforce.shell.held.paused') }}<template v-if="office.reason"> <bdi>{{ office.reason }}</bdi></template></p>
    <OpenableLink class="held__way" to="/workforce/emergency">{{ t('workforce.shell.held.way') }}</OpenableLink>
  </div>
</template>

<style scoped>
.held {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-1) var(--space-2);
    max-width: 1256px;
    margin: var(--space-3) var(--space-4) 0;
    padding: var(--space-2) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--warning-text);
    background: var(--warning-tint);
    border-radius: var(--radius-md);
}
.held--stopped { color: var(--danger-text); background: var(--danger-tint); }
.held p { flex: 1 1 240px; margin: 0; overflow-wrap: anywhere; }
.held__way { display: inline-flex; align-items: center; min-height: 32px; font-weight: 500; color: inherit; }
@media (min-width: 900px) { .held { margin-inline: var(--space-6); } }
@media (min-width: 1320px) { .held { margin-inline: max(32px, calc(50% - 628px)); } }
</style>
