<script setup>
/*
 * How one outside service stands, and the one step that comes next: setting it up, turning it on, or trying it. What a test sends is said
 * beside its button, because the only way to prove an address is to send something to it.
 *
 *     <ServiceNext :service="one" :busy="busy" :refused="…" :tried="…" @write @toggle @verify />
 */
import UiButton from '../UiButton.vue';
import UiSwitch from '../UiSwitch.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `{ key, does, standing, why, state, takesReports, isSetUp, isOn }` */
    service: { type: Object, required: true },
    /** Which act waits for its answer: `enabled`, `verify`. */
    busy: { type: String, default: null },
    refused: { type: String, default: null },
    /** What the last test came to: `{ ok, says }`. */
    tried: { type: Object, default: null },
    /** The head of the piece names the service already, and its state is what is written large. */
    inRow: { type: Boolean, default: false },
});
defineEmits(['write', 'toggle', 'verify']);
const { t } = useI18n();
</script>

<template>
  <div class="next">
    <p v-if="!inRow" class="next__stands">{{ service.standing }}</p>
    <p dir="auto">{{ service.why ?? service.does }}</p>
    <!-- What is wrong with it does not take the place of what it is for. -->
    <p v-if="service.why" class="next__quiet" dir="auto">{{ service.does }}</p>
    <p v-if="refused" class="next__wrong" role="alert">{{ refused }}</p>
    <p v-if="tried" role="status" :class="{ next__wrong: !tried.ok }">{{ tried.says }}</p>
    <div class="next__acts">
      <UiButton v-if="!service.isSetUp" variant="primary" :aria-label="`${t('admin.integrations.setUp')}: ${service.name}`" @click="$emit('write')">{{ t('admin.integrations.setUp') }}</UiButton>
      <template v-else>
        <UiButton v-if="service.takesReports" :variant="service.isOn && service.state !== 'on' ? 'primary' : 'secondary'" :loading="busy === 'verify'" @click="$emit('verify')">{{ t('admin.integrations.verify') }}</UiButton>
        <UiButton :aria-label="`${t('app.edit')}: ${service.name}`" @click="$emit('write')">{{ t('app.edit') }}</UiButton>
        <UiSwitch :model-value="service.isOn" :label="t(service.takesReports ? 'admin.integrations.enabled' : 'admin.integrations.signInEnabled')" :disabled="busy === 'enabled'" @update:model-value="$emit('toggle', $event)" />
      </template>
    </div>
    <!-- An address can be tried before it is turned on, and is better tried then. -->
    <p v-if="service.isSetUp && (service.isOn || service.takesReports)" class="next__quiet">{{ service.takesReports ? t('admin.integrations.verifySends') : t('admin.integrations.errors.needs_a_real_sign_in') }}</p>
  </div>
</template>

<style scoped>
.next { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-2); }
.next p { margin: 0; max-inline-size: 40rem; line-height: var(--leading-body); color: var(--text-2); }
.next .next__stands { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next .next__wrong { color: var(--critical); }
.next .next__quiet { font-size: var(--type-1); color: var(--text-3); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: auto; padding-block-start: var(--space-3); }
</style>
