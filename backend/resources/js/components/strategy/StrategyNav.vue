<script setup>
/*
 * The navigation of the strategic center: the pages of its groups this reader may open, and its search.
 * Every group is drawn, also one with a single page.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterNav from '../center/CenterNav.vue';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { STRATEGY_CENTER, strategyNavigation } from '../../lib/strategy/center.js';

defineProps({
    /** Asks the server for records, or null while no company is open to be searched. */
    ask: { type: Function, default: null },
});

const route = useRoute();
const opens = useOpenable();
const { ofStrategy } = useNamedPages();
const groups = computed(() => strategyNavigation(opens, route.path));
</script>

<template>
  <CenterNav :center="STRATEGY_CENTER" :groups="groups" :ask="ask" :named="ofStrategy" even-one />
</template>
