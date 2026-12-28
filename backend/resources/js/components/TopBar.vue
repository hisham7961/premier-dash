<script setup>
/*
 * The command bar: which page this is, the search, whose figures and which days where the page has them, the state of the
 * figures in a word, the assistant, the notices, and the person with their language and theme.
 *
 * The name, the scope and the state are the page's own and are put here by it (`frame/InBar.vue`). In a small window the bar is
 * one row: the map, the name of the page, the search and the person.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useAreas } from '../composables/useAreas.js';
import { useNamedPages } from '../composables/useNamedPages.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n, LOCALES } from '../i18n/index.js';
import SearchBox from './SearchBox.vue';
import DropMenu from './ui/DropMenu.vue';
import UiIcon from './UiIcon.vue';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const route = useRoute();
const { t, locale, setLocale } = useI18n();
const opens = useOpenable();
const narrow = useNarrow();
const { everywhere } = useNamedPages();
const finder = ref(null);

const THEMES = ['dark', 'light', 'system'];

/** What the page is called in the menu, where it has no head of its own to say it. */
const { here } = useAreas();
const called = computed(() => [...here.value?.pages ?? [], ...(here.value?.groups ?? []).flatMap(({ pages }) => pages)].find(({ current }) => current)?.label
    ?? (route?.meta?.label ? t(route.meta.label) : ''));
const role = computed(() => (locale.value === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name));

function look() {
    if (narrow.value) ui.openMap({ looks: true });
    else finder.value?.focusField();
}

function onKeydown(event) {
    if (event.key.toLowerCase() !== 'k' || !(event.ctrlKey || event.metaKey) || auth.isFromOutside) return;
    event.preventDefault();
    look();
}
onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));

async function signOut() {
    await auth.signOut();
    router.push('/login');
}
</script>

<template>
  <header class="bar">
    <button type="button" class="bar__round bar__map" aria-haspopup="dialog" :aria-label="t('nav.map')" @click="ui.openMap()"><UiIcon name="menu" /></button>

    <div class="bar__page">
      <div id="bar-name" class="bar__name" />
      <p class="bar__called" aria-hidden="true">{{ called }}</p>
      <p v-if="auth.demoMode" class="bar__under">{{ t('freshness.demo') }}</p>
    </div>

    <!-- It looks through the whole of the business, which nobody from outside is answered for. -->
    <SearchBox v-if="!auth.isFromOutside && !narrow" ref="finder" class="bar__find" keys="Ctrl K" :pages="everywhere" />
    <button v-if="!auth.isFromOutside && narrow" type="button" class="bar__round" aria-haspopup="dialog" :aria-label="t('app.search')" @click="look"><UiIcon name="search" /></button>

    <div id="bar-scope" class="bar__scope" />
    <div id="bar-state" class="bar__state" />

    <router-link v-if="!narrow && opens('/assistant')" to="/assistant" class="bar__round" :aria-label="t('nav.assistant')" :title="t('nav.assistant')"><UiIcon name="assistant" /></router-link>
    <router-link v-if="!narrow && opens('/notifications')" to="/notifications" class="bar__round" :aria-label="t('nav.notifications')" :title="t('nav.notifications')"><UiIcon name="notifications" /></router-link>

    <DropMenu look="round" class="bar__person" :label="t('nav.person')">
      <template #opener><UiIcon name="person" /></template>
      <template #default="{ close }">
        <span class="who">
          <span class="who__name" dir="auto">{{ auth.user?.name }}</span>
          <span class="who__role">{{ role }}</span>
        </span>
        <span class="who__choice" role="group" :aria-label="t('app.language')">
          <button v-for="entry in LOCALES" :key="entry.key" type="button" class="who__one" :aria-pressed="locale === entry.key ? 'true' : 'false'" :lang="entry.key" @click="setLocale(entry.key)">{{ entry.label }}</button>
        </span>
        <span class="who__choice" role="group" :aria-label="t('app.theme')">
          <button v-for="option in THEMES" :key="option" type="button" class="who__one" :aria-pressed="ui.theme === option ? 'true' : 'false'" :aria-label="t(`app.themes.${option}`)" :title="t(`app.themes.${option}`)" @click="ui.setTheme(option)"><UiIcon :name="option" :size="18" /></button>
        </span>
        <router-link v-if="narrow && opens('/assistant')" to="/assistant" @click="close()"><UiIcon name="assistant" :size="18" />{{ t('nav.assistant') }}</router-link>
        <router-link v-if="narrow && opens('/notifications')" to="/notifications" @click="close()"><UiIcon name="notifications" :size="18" />{{ t('nav.notifications') }}</router-link>
        <router-link to="/settings" @click="close()"><UiIcon name="sliders" :size="18" />{{ t('nav.settings') }}</router-link>
        <button type="button" @click="signOut"><UiIcon name="leave" :size="18" />{{ t('app.signOut') }}</button>
      </template>
    </DropMenu>
  </header>
</template>

<style scoped>
.bar {
    position: sticky;
    inset-block-start: 0;
    z-index: 30;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 68px;
}
/* What passes beneath is veiled, not cut. */
.bar::before { content: ''; position: absolute; inset-block: 0 -14px; inset-inline: -260px -16px; z-index: -1; background: linear-gradient(var(--page) 62%, transparent); pointer-events: none; }
@media (max-width: 1239px) { .bar::before { inset-inline: 0; } }
/* The name has its room before the field beside it. */
.bar__page { flex: 1 1 auto; min-width: 0; margin-inline-end: var(--space-2); }
@media (min-width: 1240px) { .bar__page { flex: 0 0 auto; max-width: 620px; margin-inline-end: auto; } }
.bar__name :deep(h1), .bar__called {
    display: -webkit-box;
    overflow: hidden;
    margin: 0;
    font-size: 24px;
    font-weight: 700;
    line-height: var(--leading-head);
    overflow-wrap: anywhere;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 1;
}
.bar__name:has(h1) + .bar__called { display: none; }
.bar__under { margin: 0; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
.bar__find { flex: 0 1 240px; min-width: 116px; }
.bar__scope, .bar__state { display: flex; align-items: center; gap: var(--space-2); min-width: 0; }
.bar__scope { flex: 0 1 auto; }
.bar__scope :deep(.btn) { min-height: 48px; background: var(--tile); white-space: nowrap; }
.bar__scope :deep(.btn:hover) { background: var(--up); }
.bar__scope:empty, .bar__state:empty { display: none; }
.bar__round {
    display: grid;
    place-items: center;
    flex: none;
    width: 44px;
    height: 44px;
    padding: 0;
    border: 0;
    border-radius: var(--corner-pill);
    background: linear-gradient(165deg, var(--tile-a), var(--tile-b));
    box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a);
    color: var(--text);
    cursor: pointer;
    transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring);
}
.bar__round:is(:hover, .router-link-active) { background: var(--bone); color: var(--on-bone); }
.bar__scope :deep(.company__name) { color: var(--text); }
.bar__scope :deep(.pill), .bar__state :deep(.drop__opener), .bar :deep(.search__field), .bar__person :deep(.drop__opener) { min-height: 44px; background: linear-gradient(165deg, var(--tile-a), var(--tile-b)); box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a); }
.bar__map { display: none; }

.who { display: grid; padding: var(--space-2) var(--space-3) var(--space-3); }
.who__name { font-weight: 500; font-size: var(--type-2); overflow-wrap: anywhere; }
.who__role { font-size: var(--type-0); color: var(--text-3); }
.who__choice { display: flex; gap: var(--space-1); margin: 0 var(--space-1) var(--space-2); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--tile); }
.who__one {
    display: grid;
    place-items: center;
    flex: 1;
    min-height: 36px;
    padding: 0 var(--space-3);
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
}
.who__one:hover { color: var(--text); }
.who__one[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }

/* Whose figures and which days take a line of their own where the window, or what a page lets choose, leaves no room for one. */
@media (min-width: 900px) {
    .bar:has(.bar__scope > :nth-child(3)) { flex-wrap: wrap; padding-block: var(--space-3) var(--space-2); }
    .bar:has(.bar__scope > :nth-child(3)) .bar__scope { order: 8; flex-wrap: wrap; }
    .bar:has(.bar__scope > :nth-child(3)) .bar__state { order: 9; }
    .bar:has(.bar__scope > :nth-child(3))::after { content: ''; order: 7; flex-basis: 100%; }
}
@media (min-width: 900px) and (max-width: 1239px) {
    .bar { flex-wrap: wrap; padding-block: var(--space-3) var(--space-2); }
    .bar__page { flex-basis: 220px; }
    .bar__find { flex: 0 0 48px; }
    .bar__scope { order: 8; }
    .bar__state { order: 9; }
    .bar::after { content: ''; order: 7; flex-basis: 100%; }
    .bar:not(:has(.bar__scope > *, .bar__state > *))::after { display: none; }
}
@media (max-width: 899px) {
    .bar { min-height: 56px; gap: var(--space-1); padding-inline: var(--space-3); }
    .bar__map { display: grid; }
    .bar__round, .bar__person :deep(.drop__opener--round) { width: 40px; height: 40px; }
    .bar__page { margin-inline: var(--space-2); }
    .bar__name :deep(h1), .bar__called { font-size: var(--type-2); font-weight: 500; -webkit-line-clamp: 2; }
    .bar__name :deep(h1) { line-height: var(--leading-tight); }
}
/* Beside the rail there is room for all of it in one line: the name of the company gives way first. */
@media (min-width: 1240px) {
    .bar:not(:has(.bar__scope > :nth-child(4))):has(.bar__scope > :nth-child(3)) { flex-wrap: nowrap; padding-block: 0; }
    .bar:not(:has(.bar__scope > :nth-child(4))):has(.bar__scope > :nth-child(3))::after { display: none; }
    .bar:not(:has(.bar__scope > :nth-child(4))):has(.bar__scope > :nth-child(3)) :is(.bar__scope, .bar__state) { order: 0; flex-wrap: nowrap; }
    .bar__scope :deep(.btn) { min-height: 44px; padding-inline: 14px; background: linear-gradient(165deg, var(--tile-a), var(--tile-b)); box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a); }
    .bar:not(:has(.bar__scope > :nth-child(4))):has(.bar__scope > :nth-child(3)) .bar__find { flex: 0 1 200px; }
}
@media print { .bar > :not(.bar__page, .bar__scope, .bar__state) { display: none; } }
</style>
