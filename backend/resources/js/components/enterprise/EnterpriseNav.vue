<script setup>
/* The navigation of the connectivity center: its nine areas, its settings, and the pages it leads to, each for who may open it. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterNav from '../center/CenterNav.vue';
import { ENTERPRISE_CENTER, enterpriseNavigation } from '../../lib/enterprise/center.js';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useOpenable } from '../../composables/useOpenable.js';

const route = useRoute();
const opens = useOpenable();
const { ofEnterprise } = useNamedPages();
const groups = computed(() => enterpriseNavigation(opens, route.path));
</script>

<template>
  <CenterNav :center="ENTERPRISE_CENTER" :groups="groups" :named="ofEnterprise" even-one />
</template>
