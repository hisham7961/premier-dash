<script setup>
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const ui = useUiStore();
const { t } = useI18n();
</script>

<template>
    <div class="toasts" aria-live="polite" aria-atomic="false">
        <div v-for="toast in ui.toasts" :key="toast.id" class="toast" :class="`toast--${toast.tone}`">
            <span class="toast__text">{{ toast.message }}</span>
            <button type="button" class="toast__close" :aria-label="t('app.close')" @click="ui.dismissToast(toast.id)">
                &times;
            </button>
        </div>
    </div>
</template>

<style scoped>
.toasts {
    position: fixed;
    inset-block-end: 16px;
    inset-inline-end: 16px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    z-index: 80;
    max-width: min(420px, calc(100vw - 32px));
}
.toast {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: var(--radius-md);
    box-shadow: var(--e3);
    background: var(--surface-raised);
    border: 1px solid var(--border);
    animation: toast-in var(--motion-base) var(--enter);
}
/* Over an open sheet it stands at the top of a phone, so that it covers no button at the foot of the sheet. */
@media (max-width: 640px) {
    body:has([aria-modal='true']) .toasts {
        inset-block: 16px auto;
    }
}
@keyframes toast-in {
    from { transform: translateY(8px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.toast--success { border-color: color-mix(in srgb, var(--positive) 40%, transparent); }
.toast--danger { border-color: color-mix(in srgb, var(--danger) 40%, transparent); }
.toast--warning { border-color: color-mix(in srgb, var(--warning) 40%, transparent); }
.toast__text {
    flex: 1;
    font-size: 13.5px;
    line-height: 20px;
    color: var(--text);
}
.toast__close {
    flex: none;
    min-inline-size: 28px;
    min-block-size: 28px;
    margin-block: -4px;
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
}
</style>
