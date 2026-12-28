<script setup>
/*
 * The pages of one module, over its page, in one row. The center's navigation holds one entry for them all.
 *
 * The first is the module's own address, so it is current only on that address and on a record
 * opened from it that no other tab claims.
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
  <PagesRow v-if="shown.length > 1" look="tabs" :pages="pages" :label="label" />
</template>
