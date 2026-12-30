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
    gap: var(--space-2);
    min-height: 40px;
    padding: 0 var(--space-3);
    border: 0;
    border-radius: var(--corner-pill);
    background: var(--control-lit);
    box-shadow: var(--pebble-lit);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    cursor: pointer;
    white-space: nowrap;
    transition: background-color var(--time-quick) var(--spring);
}
.ask-btn:hover { background: var(--control); }
</style>
