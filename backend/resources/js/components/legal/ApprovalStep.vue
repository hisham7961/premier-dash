<script setup>
/*
 * Which step of a second person's approval is next: asking for it, waiting for it, or carrying out
 * what was approved.
 *
 * It is decided under Approvals and not here, and an approval by itself changes nothing.
 */
import UiButton from '../UiButton.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `{ id, status }`, pending or approved, or null when nobody has asked. */
    approval: { type: Object, default: null },
    /** This reader may ask for it and carry it out. */
    may: { type: Boolean, default: false },
    /** What carrying it out does, as its button says it. */
    action: { type: String, required: true },
});
const emit = defineEmits(['ask', 'carry-out']);

const { t } = useI18n();
</script>

<template>
  <UiButton v-if="!approval && may" size="sm" @click="emit('ask')">{{ t('legal.shared.askApproval') }}</UiButton>
  <p v-else-if="approval" class="step">
    {{ isolateFigures(t(approval.status === 'pending' ? 'legal.shared.waits' : 'legal.shared.approved', { n: approval.id })) }}
    <router-link v-if="approval.status === 'pending'" to="/legal/approvals" class="step__go">{{ t('legal.shared.openApprovals') }}</router-link>
    <UiButton v-else-if="may" size="sm" variant="primary" @click="emit('carry-out')">{{ action }}</UiButton>
  </p>
</template>

<style scoped>
.step {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 12px;
    margin: 0;
    font-size: 13px;
    line-height: 1.6;
    color: var(--text-muted);
}
.step__go { font-weight: 600; color: var(--brand-ink); }
</style>
