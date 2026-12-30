<script setup>
/*
 * The pages of one module, over its page, in one row. The center's navigation holds one entry for them all.
 *
 * The first is the module's own address, so it is current only on that address and on a record
 * opened from it that no other tab claims.
 *
 * What the list under them is narrowed by goes into the slot: it stands at their end where there is room, and under them on
 * a phone, so that one row stands over the first line and not two.
 */
import { computed, onBeforeUnmount, watchEffect } from 'vue';
import PagesRow from '../frame/PagesRow.vue';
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

const pages = computed(() => shown.value.map((tab) => ({ ...tab, current: tab.to === current.value })));
</script>

<template>
  <div v-if="$slots.default" class="tabs">
    <PagesRow v-if="shown.length > 1" class="tabs__pages" look="tabs" :pages="pages" :label="label" />
    <div class="tabs__end"><slot /></div>
  </div>
  <PagesRow v-else-if="shown.length > 1" look="tabs" :pages="pages" :label="label" />
</template>

<style scoped>
.tabs { display: flex; align-items: center; justify-content: flex-end; gap: var(--space-3) var(--space-5); }
.tabs__pages { flex: 1 1 0; min-width: 0; }
.tabs__end { flex: 0 1 auto; min-width: 0; max-inline-size: 64%; }
@media (max-width: 759px) { .tabs { flex-direction: column; align-items: stretch; } .tabs__pages { flex: none; } .tabs__end { max-inline-size: none; } }
</style>
