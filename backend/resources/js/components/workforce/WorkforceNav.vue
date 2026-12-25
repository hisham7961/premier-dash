<script setup>
/* The navigation of the center: the pages of its five groups this reader may open, and its search. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterNav from '../center/CenterNav.vue';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { WORKFORCE_CENTER, workforceNavigation } from '../../lib/workforce/center.js';

defineProps({
    /** Asks the server for records of the office in view, or null while none is open. */
    ask: { type: Function, default: null },
});

const route = useRoute();
const opens = useOpenable();
const isDrawn = computed(() => route.meta.page?.drawn === true);
const { ofWorkforce } = useNamedPages();
const groups = computed(() => workforceNavigation(opens, route.path));
</script>

<template>
  <CenterNav :center="WORKFORCE_CENTER" :groups="groups" :ask="ask" :named="ofWorkforce" :yields="isDrawn" even-one />
</template>
