<script setup>
/*
 * The pages of one module, under its title. The center's navigation holds one entry for them all.
 *
 * The first is the module's own address, so it is current only on that address and on a record
 * opened from it that no other tab claims.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch, watchEffect } from 'vue';
import { useRoute } from 'vue-router';
import { tabShown } from '../../composables/useWindowName.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    /** `[{ to, label }]` */
    tabs: { type: Array, required: true },
    label: { type: String, required: true },
});

const route = useRoute();
const opens = useOpenable();
/** Those this reader can open. One alone is no choice. */
const shown = computed(() => props.tabs.filter(({ to }) => opens(to) !== null));
const current = computed(() => shown.value
    .filter(({ to }) => route.path === to || route.path.startsWith(`${to}/`))
    .sort((a, b) => b.to.length - a.to.length)[0]?.to ?? null);

/* They stand under one title, so the window is called after the tab as well. */
watchEffect(() => { tabShown.value = shown.value.length > 1 ? shown.value.find(({ to }) => to === current.value)?.label ?? null : null; });
onBeforeUnmount(() => { tabShown.value = null; });

/* On a phone the strip is wider than the screen, and the page one is on has to be the one in sight. */
const strip = ref(null);
watch(current, async () => {
    await nextTick();
    strip.value?.querySelector?.('[aria-current]')?.scrollIntoView?.({ block: 'nearest', inline: 'center' });
}, { immediate: true });
</script>

<template>
  <nav v-if="shown.length > 1" ref="strip" class="tabs" :aria-label="label">
    <router-link
      v-for="tab in shown"
      :key="tab.to"
      :to="tab.to"
      class="tabs__tab"
      :class="{ 'tabs__tab--current': tab.to === current }"
      :aria-current="tab.to === current ? 'page' : undefined"
    >{{ tab.label }}</router-link>
  </nav>
</template>

<style scoped>
.tabs {
    display: flex;
    gap: var(--space-1) var(--space-4);
    overflow-x: auto;
    scrollbar-width: none;
    border-block-end: 1px solid var(--border);
}
.tabs::-webkit-scrollbar { display: none; }
.tabs__tab {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    border-block-end: 2px solid transparent;
    color: var(--text-muted);
    font-size: var(--type-1);
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
}
.tabs__tab:hover { color: var(--text); }
.tabs__tab--current {
    border-block-end-color: var(--brand-ink);
    color: var(--text);
    font-weight: 500;
}
</style>
