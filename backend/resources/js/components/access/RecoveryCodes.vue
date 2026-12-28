<script setup>
/* Recovery codes, said once: the server keeps digests of them and cannot say them again. */
import CopyButton from '../CopyButton.vue';

defineProps({
    codes: { type: Array, required: true },
    /** `(name) => string` for `keep`, `keepLead`, `copyCodes` and `copied`. */
    say: { type: Function, required: true },
    heading: { type: String, default: 'h3' },
});
</script>

<template>
    <section class="codes" aria-labelledby="codes">
        <component :is="heading" id="codes" class="t-label" tabindex="-1">{{ say('keep') }}</component>
        <p class="t-body-sm">{{ say('keepLead') }}</p>
        <ul dir="ltr" class="mono">
            <li v-for="one in codes" :key="one">{{ one }}</li>
        </ul>
        <div class="codes__acts">
            <CopyButton :text="codes.join('\n')" :label="say('copyCodes')" :copied="say('copied')" />
            <slot />
        </div>
    </section>
</template>

<style scoped>
.codes {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: var(--space-2);
}
.codes :is(h2, h3, p) { margin: 0; }
.codes :is(h2, h3):focus { outline: none; }
.codes ul {
    align-self: stretch;
    display: grid;
    padding: var(--space-4);
    border-radius: var(--corner-inner);
    background: var(--up);
    grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr));
    gap: var(--space-2) var(--space-4);
    margin: var(--space-1) 0;
    list-style: none;
    font-size: var(--type-3);
    font-weight: var(--weight-word);
}
.codes__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
</style>
