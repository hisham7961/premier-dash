<script setup>
/*
 * The Legal & Compliance Center: its navigation, and the page being read beside it — V4 §3.
 *
 * Each child states its own permission; this states none, because the tax settings are finance's as
 * well and do not ask for `legal.view`. A part of the center that is turned off for everything the
 * reader can open says that, and asks nothing.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import LegalNav from '../../components/legal/LegalNav.vue';
import CenterFrame from '../../components/center/CenterFrame.vue';
import PageBody from '../../components/PageBody.vue';
import StateBlock from '../../components/StateBlock.vue';
import { legalModuleAt } from '../../lib/legalModules.js';
import { useAuthStore } from '../../stores/auth.js';
import { useNamedEntity } from '../../composables/useNamedEntity.js';
import { useNamedView } from '../../composables/useLegalScope.js';

const auth = useAuthStore();
const route = useRoute();
const { state, forget } = useNamedEntity();
useNamedView();

const isOff = computed(() => (auth.user?.legal_parts_off ?? []).includes(legalModuleAt(route.path)?.key));
</script>

<template>
  <CenterFrame :state="state" @forget="forget">
    <template #nav><LegalNav /></template>
    <template v-if="isOff" #instead><PageBody><StateBlock state="off" /></PageBody></template>
  </CenterFrame>
</template>
