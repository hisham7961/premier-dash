<script setup>
/*
 * An address that leads nowhere. Whoever stands here mistyped it, or follows one that is of the past, and wants to go on: so it
 * says the address back, names the pages it may have meant, and opens the search over all of them.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import { useNamedPages } from '../composables/useNamedPages.js';
import { nearestPages } from '../lib/nearestPages.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const { everywhere } = useNamedPages();

// Leaving changes the address before this page is gone.
const asked = route.path;
const meant = computed(() => (auth.isFromOutside ? [] : nearestPages(asked, everywhere.value)));
</script>

<template>
  <StateBlock page state="missing" :title="t('states.notFound')" body="">
    <p class="asked"><bdi dir="ltr">{{ asked }}</bdi></p>

    <nav v-if="meant.length > 0" class="meant" aria-labelledby="meant">
      <h2 id="meant" class="meant__name">{{ t('states.meant') }}</h2>
      <router-link v-for="page in meant" :key="page.to" :to="page.to" class="meant__page">{{ page.title }}<span v-if="page.within && page.within !== page.title" class="meant__within">{{ page.within }}</span></router-link>
    </nav>

    <div class="ways">
      <UiButton v-if="!auth.isFromOutside" variant="primary" @click="ui.openMap({ looks: true })">{{ t('states.lookForIt') }}</UiButton>
      <router-link to="/" class="ways__start">{{ t(auth.isFromOutside ? 'legal.portal.title' : 'nav.dashboard') }}</router-link>
    </div>
  </StateBlock>
</template>

<style scoped>
.asked { margin: var(--space-3) 0 0; color: var(--text-2); font-family: var(--font-mono); font-size: var(--type-1); overflow-wrap: anywhere; }
.meant { display: grid; justify-items: start; margin-block-start: var(--space-5); }
.meant__name { margin: 0 0 var(--space-1); color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
.meant__page { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-height: 44px; align-content: center; color: var(--text); font-size: var(--type-3); }
.meant__within { color: var(--text-3); font-size: var(--type-1); }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-5); margin-block-start: var(--space-5); }
.ways__start { display: inline-flex; align-items: center; min-height: 44px; color: var(--text); }
</style>
