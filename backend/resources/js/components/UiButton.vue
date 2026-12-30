<script setup>
/*
 * What is pressed. Four ranks, and what each is for:
 *
 *     signal      lime: the one act a window waits for. At most one, and none beside a block of lime.
 *     primary     the act of a piece or a dialog: bone, as whatever is chosen
 *     secondary   beside it
 *     ghost       a way back, or out
 *
 * `danger` cannot be undone; `danger-quiet` says so where it is not what the page is for. `icon` stands before the words, `done`
 * puts a tick in its place for as long as it is told.
 *
 * A button that waits for its answer keeps the keyboard. One that is switched off meanwhile drops it,
 * and whoever pressed it by a key begins again at the top of the page, also after the form it opened.
 */
import { RouterLink } from 'vue-router';
import UiIcon from './UiIcon.vue';

const props = defineProps({
    variant: { type: String, default: 'secondary' }, // signal | primary | secondary | ghost | danger | danger-quiet
    size: { type: String, default: 'md' }, // sm | md | lg
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
    icon: { type: String, default: null },
    done: { type: Boolean, default: false },
    /** Where it leads, for a way that weighs as much as an act: it is a link then, and is read as one. */
    to: { type: [String, Object], default: null },
});

/** A second press while the first is waiting is none. */
function whileItWaits(event) {
    if (!props.loading) return;
    event.preventDefault();
    event.stopImmediatePropagation();
}
</script>

<template>
    <component
        :is="to ? RouterLink : 'button'"
        :to="to ?? undefined"
        :type="to ? null : type"
        class="btn"
        :class="[`btn--${variant}`, `btn--${size}`, { 'btn--block': block }]"
        :disabled="to ? null : disabled"
        :aria-disabled="loading ? 'true' : null"
        :aria-busy="loading ? 'true' : 'false'"
        @click.capture="whileItWaits"
    >
        <span v-if="loading" class="btn__spinner" aria-hidden="true" />
        <UiIcon v-else-if="done || icon" :name="done ? 'check' : icon" :size="size === 'sm' ? 15 : 17" class="btn__mark" />
        <slot />
    </component>
</template>

<style scoped>
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    min-height: 44px;
    padding: 0 var(--space-5);
    border: 0;
    border-radius: var(--corner-pill);
    font: inherit;
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    line-height: var(--leading-head);
    cursor: pointer;
    transition:
        background-color var(--time-quick) var(--spring),
        box-shadow var(--time-quick) var(--spring),
        opacity var(--time-quick) var(--spring),
        transform var(--time-quick) var(--spring);
}
.btn--sm {
    min-height: 34px;
    padding: 0 var(--space-4);
}
.btn--lg {
    min-height: 54px;
    padding: 0 var(--space-6);
    font-size: var(--type-2);
}
.btn--block { width: 100%; }
.btn__mark { flex: none; margin-inline-start: calc(-1 * var(--space-1)); }
.btn:active:not(:disabled, [aria-disabled='true']) { transform: scale(0.97); }

.btn[aria-disabled='true'] { cursor: progress; }
.btn:focus-visible { outline: 2px solid var(--text); outline-offset: 3px; border-radius: var(--corner-pill); }
/* The labels of these are measured in `contrast.test.mjs`, resting and under the pointer. */
.btn--signal {
    background: var(--signal);
    color: var(--on-signal);
    font-weight: var(--weight-name);
    box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.5);
}
.btn--signal:hover:not(:disabled) { background: color-mix(in srgb, var(--signal) 82%, #fff); }
.btn--primary {
    background: var(--bone);
    color: var(--on-bone);
    font-weight: var(--weight-name);
}
.btn--primary:hover:not(:disabled) { background: color-mix(in srgb, var(--bone) 86%, var(--edge)); }
.btn--secondary {
    background: var(--control);
    color: var(--text);
    box-shadow: var(--pebble-lit);
}
.btn--secondary:hover:not(:disabled) { background: var(--control-lit); }
.btn--ghost {
    background: transparent;
    color: var(--text-2);
}
.btn--ghost:hover:not(:disabled) {
    background: var(--control);
    color: var(--text);
}
.btn--danger {
    background: var(--danger-fill);
    color: var(--text-on-brand);
    font-weight: var(--weight-name);
}
.btn--danger:hover:not(:disabled) { background: var(--danger-fill-hover); }
/* What cannot be undone, where it is not what the page is for. */
.btn--danger-quiet {
    background: transparent;
    color: var(--critical);
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--critical) 34%, transparent);
}
.btn--danger-quiet:hover:not(:disabled) { background: var(--danger-tint); }
/* Shut: a quiet ground of its own whatever its rank, never the rank made pale. Lime stands on what can be pressed. */
.btn:disabled { background: var(--shut); color: var(--on-shut); box-shadow: none; cursor: not-allowed; }
.btn__spinner {
    width: 16px;
    height: 16px;
    border: 2px solid color-mix(in srgb, currentColor 28%, transparent);
    border-top-color: currentColor;
    border-radius: var(--corner-pill);
    animation: spin 700ms linear infinite;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
/* What a finger meets of a low button is as high as that of any other, and nothing of it is seen. */
@media (pointer: coarse) { .btn--sm { position: relative; } .btn--sm::after { content: ''; position: absolute; inset: -5px 0; } }
</style>
