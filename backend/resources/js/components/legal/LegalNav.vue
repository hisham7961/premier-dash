<script setup>
/*
 * The Legal & Compliance Center's own navigation: V4 §3, owner §35.
 *
 * A page the reader may not open is absent, as it is from the main menu, and so is one that is turned
 * off for every company they can open. A tax register that is off is still read, so it stays and says
 * that it is off. What is listed, in which group and for whom, is `lib/legalModules.js`.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterNav from '../center/CenterNav.vue';
import { legalChoices as choicesApi } from '../../api/endpoints.js';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useAuthStore } from '../../stores/auth.js';
import { LEGAL_CENTER, legalNavigation } from '../../lib/legalModules.js';

const auth = useAuthStore();
const route = useRoute();
const opens = useOpenable();
const { ofTheCenter } = useNamedPages();

/** Somebody from outside has their own pages first, and after them the ones their engagement opens. */
const groups = computed(() => (auth.isFromOutside
    ? [
        { key: 'yours', to: '/legal/portal', current: Boolean(route.meta.fromOutside), pages: [{ to: '/legal/portal', key: 'yours', current: Boolean(route.meta.fromOutside) }] },
        ...legalNavigation(opens, route.path, auth.user.legal_parts_resting),
    ]
    : legalNavigation(opens, route.path, auth.user?.legal_parts_resting)));

/** A search looks through everything a reader may open, and an adviser is answered for one entity at a time. */
const maySearch = computed(() => auth.can('legal.view') && !auth.isFromOutside);
</script>

<template>
  <CenterNav :center="LEGAL_CENTER" :groups="groups" :ask="maySearch ? choicesApi.search : null" :named="ofTheCenter" />
</template>
