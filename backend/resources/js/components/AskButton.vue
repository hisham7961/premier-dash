<script setup>
/*
 * "Ask about this" — the entry to the assistant from inside a module (§33).
 *
 * It draws nothing unless the server says this reader may ask about this kind. That is a
 * courtesy rather than a defence — `Subjects::resolve` refuses the same thing again on every
 * question — but a button that always fails is worse than no button: a reader who presses it
 * twice learns to stop reading that row.
 *
 * The capability report is fetched once per page load and shared by every button on the
 * screen, because a detail page with four of these should not make four requests.
 */
import { computed, onMounted } from 'vue';
import UiIcon from './UiIcon.vue';
import { capabilities, loadCapabilities } from '../lib/aiCapabilities.js';
import { canAskAbout } from '../lib/askAbout.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** One of the kinds the server names: product, customer, supplier, order, invoice, … */
    kind: { type: String, required: true },
    /** The record's own id. Omitted for the dashboard, which has no record behind it. */
    id: { type: [String, Number], default: null },
    /** The page's own heading, for the panel's heading. Never sent to the server. */
    label: { type: String, default: '' },
    /** Set when the button sits on the dark hero panel rather than on the page surface. */
    onDark: { type: Boolean, default: false },
});

const { t } = useI18n();
const ui = useUiStore();

const offered = computed(() => canAskAbout(capabilities.value, props.kind));

onMounted(loadCapabilities);

function open() {
    ui.openAsk({ kind: props.kind, id: props.id, label: props.label });
}
</script>

<template>
    <button
        v-if="offered"
        type="button"
        class="ask-btn"
        :class="{ 'ask-btn--dark': onDark }"
        @click="open"
    >
        <UiIcon name="assistant" :size="15" />
        <span>{{ t('ask.open') }}</span>
    </button>
</template>

<style scoped>
.ask-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    padding: 0.375rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 0.8125rem;
    cursor: pointer;
    white-space: nowrap;
}

.ask-btn:hover,
.ask-btn:focus-visible {
    border-color: var(--hero);
    background: var(--surface-sunken, var(--brand-50));
}

/*
 * On the hero. The same control, drawn against a dark panel: a translucent fill rather than a
 * second colour, so it sits in the hero instead of on it.
 */
.ask-btn--dark {
    border-color: var(--border-on-brand);
    background: var(--surface-on-brand);
    color: var(--text-on-brand);
}

.ask-btn--dark:hover,
.ask-btn--dark:focus-visible {
    border-color: var(--border-on-brand-hover);
    background: var(--surface-on-brand-hover);
}
</style>
