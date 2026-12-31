<script setup>
/*
 * The head of every page: its name, large; whose figures and which days, joined in one capsule; the state of the figures in a
 * word; the search; and the assistant, the notices and the person together. What the page puts there comes after the bar itself, and
 * takes its room from beside the name: what is the same on every page keeps its place. Under them the pages that belong with this one
 * (the slot), as pills.
 *
 * The name, the scope and the state are the page's own and are put here by it (`frame/InBar.vue`). In a small window it is
 * one row: the map, the name of the page, the search and the person.
 */
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useAreas } from '../composables/useAreas.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n, LOCALES } from '../i18n/index.js';
import DropMenu from './ui/DropMenu.vue';
import UiIcon from './UiIcon.vue';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const route = useRoute();
const { t, locale, setLocale } = useI18n();
const opens = useOpenable();
const narrow = useNarrow();

const THEMES = ['dark', 'light', 'system'];
/** So many letters stand in one line beside whose figures these are, at the size of a name. */
const LONG = 26;

/** What the page is called in the menu, where it has no head of its own to say it or none yet. A page within another is called by its own name,
 *  which the ways back write amid a line and which begins one here. */
const { here } = useAreas();
const atHead = (words) => words.charAt(0).toUpperCase() + words.slice(1);
const called = computed(() => atHead((route?.meta?.within && route.meta.label ? t(route.meta.label) : null) ?? [...here.value?.pages ?? [], ...(here.value?.groups ?? []).flatMap(({ pages }) => pages)].find(({ current }) => current)?.label
    ?? (route?.meta?.label ? t(route.meta.label) : '')));
const role = computed(() => (locale.value === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name));
/** The round button of the person is called by the person as well: it shows a sign and no name. */
const whose = computed(() => [t('nav.person'), auth.user?.name].filter(Boolean).join(': '));

/** The search is a place of its own: the map with its field in hand. */
const look = () => ui.openMap({ looks: true });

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

    <div class="bar__page" :class="{ 'bar__page--under': auth.demoMode, 'bar__page--long': called.length > LONG }">
      <div id="bar-name" class="bar__name" />
      <p class="bar__called" aria-hidden="true">{{ called }}</p>
      <p v-if="auth.demoMode" class="bar__under">{{ t('freshness.demo') }}</p>
    </div>

    <div id="bar-scope" class="bar__scope" />
    <div id="bar-state" class="bar__state" />

    <!-- It looks through the whole of the business, which nobody from outside is answered for. -->
    <button v-if="!auth.isFromOutside" type="button" class="bar__find" aria-haspopup="dialog" aria-keyshortcuts="Control+K" @click="look"><UiIcon name="search" :size="18" /><span>{{ t('app.search') }}</span><kbd aria-hidden="true"><bdi dir="ltr">Ctrl K</bdi></kbd></button>

    <div class="bar__own">
    <router-link v-if="!narrow && opens('/assistant')" to="/assistant" class="bar__round" :aria-label="t('nav.assistant')" :title="t('nav.assistant')"><UiIcon name="assistant" /></router-link>
    <router-link v-if="!narrow && opens('/notifications')" to="/notifications" class="bar__round" :aria-label="t('nav.notifications')" :title="t('nav.notifications')"><UiIcon name="notifications" /></router-link>

    <DropMenu look="round" class="bar__person" :label="whose">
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
    </div>

    <div class="bar__pages"><slot /></div>
  </header>
</template>

<style scoped>
.bar {
    position: sticky;
    inset-block-start: 0;
    z-index: 30;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-2);
    padding: var(--space-3) 0 var(--space-3);
    /* What scrolls under it is gone before it comes to a word. */
    background: linear-gradient(var(--page) calc(100% - 14px), transparent);
}
.bar__page { flex: 1 1 200px; display: grid; align-content: center; min-width: 0; margin-inline-start: var(--space-1); container: called / inline-size; }
/* With a line under the name it is as high from the first moment as it is once the name stands there, large or a size smaller, and the line stands at its foot. */
.bar__page--under { align-content: end; min-block-size: calc((var(--type-5) + var(--type-0)) * var(--leading-head) + var(--space-1)); }
.bar__name :deep(h1), .bar__called { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; text-wrap: balance; }
.bar__name:has(h1) + .bar__called { display: none; }
.bar__under { margin: var(--space-1) 0 0; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }

/* A long name is a size smaller as soon as it would take a second line, and what the answer rests on is then its word alone. */
@container called (max-width: 620px) { .bar__page--long :is(.bar__name :deep(h1), .bar__called) { font-size: var(--type-4); } }
@container called (max-width: 340px) { .bar__name :deep(h1), .bar__called { font-size: var(--type-4); } }

/* A cluster is one capsule, and what is in it is chosen in it. */
.bar__scope { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); min-width: 0; }
.bar__scope, .bar__own { --one: calc(var(--frame-round) - 6px); }
.bar__scope:not(:has(> :nth-child(5))) { flex-wrap: nowrap; gap: 0; padding: var(--space-1); border-radius: var(--corner-pill); background: var(--tile); box-shadow: inset 0 1px 0 var(--lit-a), inset 0 0 0 1px var(--lit-b); }
.bar__scope:not(:has(> :nth-child(5))) :deep(:is(.pill, .btn, .choice > select, .choice > button)) { min-height: var(--one); background-color: transparent; box-shadow: none; white-space: nowrap; }
/* A long name of a company goes on in a second line, and the mark of the list keeps its place beside it. */
.bar__scope:not(:has(> :nth-child(5))) :deep(.choice > select) { padding-block: 0; line-height: var(--leading-head); white-space: normal; }
.bar__scope :deep(:is(.pill, .btn, .choice > select, .choice > button):hover) { background-color: var(--up); }
.bar__scope:empty, .bar__state:empty { display: none; }
.bar__scope:not(:has(> *)) { display: none; }
.bar__state { display: flex; min-width: 0; }
.bar__own { display: flex; padding: var(--space-1); border-radius: var(--corner-pill); background: var(--tile); box-shadow: inset 0 1px 0 var(--lit-a), inset 0 0 0 1px var(--lit-b); }
.bar__round, .bar__person :deep(.drop__opener--round) { display: grid; place-items: center; flex: none; inline-size: var(--one, 44px); min-inline-size: 0; block-size: var(--one, 44px); min-block-size: 0; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text); cursor: pointer; transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring); }
.bar__round:is(:hover, .router-link-active), .bar__person :deep(.drop__opener--round:is(:hover, [aria-expanded='true'])) { background: var(--bone); color: var(--on-bone); }
.bar__map { display: none; }
.bar__find { display: flex; align-items: center; gap: var(--space-2); flex: none; min-height: var(--frame-round); padding: 0 var(--space-2) 0 var(--space-4); padding-inline: var(--space-4) var(--space-2); border: 0; border-radius: var(--corner-pill); background: var(--tile); box-shadow: inset 0 1px 0 var(--lit-a), inset 0 0 0 1px var(--lit-b); color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; transition: color var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring); }
.bar__find:hover { background: var(--up); color: var(--text); }
.bar__find kbd { margin-inline-start: var(--space-3); padding: var(--space-2) var(--space-3); border-radius: var(--corner-pill); background: var(--up); color: var(--text-3); font: inherit; font-size: var(--type-0); line-height: var(--leading-body); }

/* The pages that belong together, under the name of the one being read. */
.bar__pages { flex: 1 1 100%; min-width: 0; }
.bar__pages:not(:has(a, button)) { display: none; }

.who { display: grid; padding: var(--space-2) var(--space-3) var(--space-3); }
.who__name { font-weight: var(--weight-word); font-size: var(--type-2); overflow-wrap: anywhere; }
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

/*
 * Two choices of a page stand in the first row, on a desk three, from 1440 four, and long names give way there before anything leaves it. More take a line of
 * their own, and so do four of which two are rows of words, until the desk is a wide one.
 */
.bar:has(.bar__scope > :nth-child(5)) .bar__scope { order: 1; flex: 1 1 100%; justify-content: flex-start; }
@media (max-width: 1239px) { .bar:has(.bar__scope > :nth-child(3)) .bar__scope.bar__scope { order: 1; flex: 0 1 auto; max-inline-size: 100%; } }
@media (max-width: 1439px) { .bar:has(.bar__scope > :nth-child(4)) .bar__scope.bar__scope { order: 1; flex: 0 1 auto; max-inline-size: 100%; } }
@media (max-width: 1679px) { .bar:has(.bar__scope > :nth-child(4)):has(.bar__scope > .seg ~ .seg) .bar__scope.bar__scope { order: 1; flex: 0 1 auto; max-inline-size: 100%; } }
@media (min-width: 900px) {
    .bar { --others: 450px; }
    .bar:has(.bar__state > *) { --others: 510px; }
    .bar:has(.bar__state .rests) { --others: 610px; }
    .bar__scope:not(:has(> :nth-child(5))) { max-inline-size: calc(100% - var(--others)); }
    .bar__scope:not(:has(> :nth-child(5))) :deep(.pill) { flex-shrink: 20; min-inline-size: 0; }
}
@media (min-width: 1240px) {
    .bar { --others: 570px; }
    .bar:has(.bar__state > *) { --others: 770px; }
    .bar:has(.bar__state .rests) { --others: 610px; }
}
@media (min-width: 1360px) and (max-width: 1559px) { .bar:has(.bar__page--long) .bar__state :deep(.rests__word) { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); } }
@media (min-width: 1240px) and (max-width: 1359px) { .bar:has(.bar__scope > :nth-child(3)) { --others: 450px; } }
@media (min-width: 1440px) and (max-width: 1679px) { .bar:has(.bar__scope > :nth-child(4)):not(:has(.bar__scope > .seg ~ .seg)) { --others: 450px; } }
@media (min-width: 1560px) { .bar:has(.bar__state .rests) { --others: 740px; } }
/* Where there is no room for a name in two lines beside what the answer rests on, the companies take a line of their own. */
@media (min-width: 900px) and (max-width: 1023px) { .bar:has(.bar__state .rests) .bar__scope.bar__scope { order: 1; flex: 0 1 auto; max-inline-size: 100%; } }
@media (min-width: 900px) and (max-width: 1239px) {
    .bar__find { inline-size: var(--frame-round); padding: 0; justify-content: center; }
    .bar__find > span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .bar__find > kbd { display: none; }
    .bar__name :deep(h1), .bar__called { font-size: var(--figure-middle); }
    .bar__page--under { min-block-size: calc((var(--figure-middle) + var(--type-0)) * var(--leading-head) + var(--space-1)); }
}
/* Where the companies stand in the bar with what is to be known of the answer, or with two or three choices more, the search is its mark: the bar stays one row, and the name of the page has its room. */
@media (min-width: 1240px) and (max-width: 1559px) {
    .bar:has(.bar__state .rests) .bar__find { inline-size: var(--frame-round); padding: 0; justify-content: center; }
    .bar:has(.bar__state .rests) .bar__find > span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .bar:has(.bar__state .rests) .bar__find > kbd { display: none; }
}
@media (min-width: 1240px) and (max-width: 1359px) {
    .bar:has(.bar__scope > :nth-child(3)) .bar__find { inline-size: var(--frame-round); padding: 0; justify-content: center; }
    .bar:has(.bar__scope > :nth-child(3)) .bar__find > span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .bar:has(.bar__scope > :nth-child(3)) .bar__find > kbd { display: none; }
}
@media (min-width: 1440px) and (max-width: 1679px) {
    .bar:has(.bar__scope > :nth-child(4)):not(:has(.bar__scope > .seg ~ .seg)) .bar__find { inline-size: var(--frame-round); padding: 0; justify-content: center; }
    .bar:has(.bar__scope > :nth-child(4)):not(:has(.bar__scope > .seg ~ .seg)) .bar__find > span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .bar:has(.bar__scope > :nth-child(4)):not(:has(.bar__scope > .seg ~ .seg)) .bar__find > kbd { display: none; }
}
@media (max-width: 899px) {
    .bar { gap: var(--space-2); padding: var(--space-2) var(--space-3); }
    .bar__map { display: grid; background: var(--tile); }
    .bar__find { inline-size: 44px; min-height: 44px; padding: 0; justify-content: center; }
    .bar__find > span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .bar__find > kbd { display: none; }
    .bar__own { padding: 0; background: none; box-shadow: none; --one: 44px; }
    .bar__person :deep(.drop__opener--round) { background: var(--tile); }
    .bar__page { flex-basis: 90px; margin-inline: var(--space-1); }
    .bar__page--under { min-block-size: calc((var(--type-3) + var(--type-0)) * var(--leading-head) + var(--space-1)); }
    .bar__name :deep(h1), .bar__called { font-size: var(--type-3); line-height: var(--leading-head); }
    /* Beside three or four rounds a long name has two lines, and not four of larger letters. */
    .bar__page--long :is(.bar__name :deep(h1), .bar__called) { font-size: var(--type-3); }
    @container called (max-width: 240px) { .bar__page--long :is(.bar__name :deep(h1), .bar__called) { font-size: var(--type-2); } }
}
@media print { .bar > :not(.bar__page, .bar__scope, .bar__state) { display: none; } }
</style>
