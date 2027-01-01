<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskPanel from './components/AskPanel.vue';
import PagesRow from './components/frame/PagesRow.vue';
import SideNav from './components/SideNav.vue';
import HueDefs from './components/charts/HueDefs.vue';
import TopBar from './components/TopBar.vue';
import ToastHost from './components/ToastHost.vue';
import LeaveSheet from './components/LeaveSheet.vue';
import ReauthDialog from './components/ReauthDialog.vue';
import AlertBanner from './components/AlertBanner.vue';
import { setAdviceHandler } from './api/client.js';
import { useAreas } from './composables/useAreas.js';
import { sayWhoMayAct } from './composables/useMayAct.js';
import { useOwnRights } from './composables/useOwnRights.js';
import { useAuthStore } from './stores/auth.js';
import { useUiStore } from './stores/ui.js';
import { useI18n, applyDocumentLocale } from './i18n/index.js';
import { centerOf } from './lib/centerOf.js';
import { isEnding, minutesLeft } from './lib/session.js';

const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const { t, tn } = useI18n();

const bare = computed(() => route.meta.layout === 'bare' || !auth.isAuthenticated);

/** The pages that belong with this one. A center has a row of its own, inside its frame. */
const { here } = useAreas();
const beside = computed(() => (here.value?.pages.length > 1 ? here.value : null));

/** The two hues and the pattern of light of the center it is of, for every part that reads them (`tokens.css`). */
watch(() => centerOf(route.path), (center) => { document.documentElement.dataset.center = center; }, { immediate: true });

const sessionEnding = computed(() => auth.isAuthenticated && isEnding(auth.sessionRemainingMs));
const minutes = computed(() => minutesLeft(auth.sessionRemainingMs));

/*
 * The route guard only runs on navigation, so a session that ends while the reader is sitting
 * on a page left them there, signed out, looking at figures they could no longer refresh
 * (SEC-09). This takes them to the sign-in screen and remembers where they were.
 */
watch(
    () => auth.status,
    (status) => {
        // Where the server did not answer, the page that says so goes on to the sign-in by itself.
        if (status !== 'guest' || route.meta.guest || route.name === 'unreached') return;
        router.replace({
            name: 'login',
            query: route.fullPath === '/' ? {} : { next: route.fullPath },
        });
    },
);

useOwnRights();

/** Lime is for whoever can take the step: whoever may only look at a center sees the same words on graphite. */
sayWhoMayAct();

/** What a policy said about something that went ahead, whichever page it was done from. */
setAdviceHandler((message) => ui.toast(message, 'warning'));

let stopSessionWatch = null;

onMounted(() => {
    ui.applyTheme();
    ui.watchConnectivity();
    applyDocumentLocale();
    stopSessionWatch = auth.watchSession();
});

onBeforeUnmount(() => stopSessionWatch?.());
</script>

<template>
    <div class="shell" :class="{ 'shell--bare': bare, 'shell--named': ui.railOpen }">
        <HueDefs />
        <a v-if="!bare" class="shell__skip" href="#page">{{ t('nav.toPage') }}</a>
        <SideNav v-if="!bare" />

        <div class="shell__main">
            <TopBar v-if="!bare">
                <div class="shell__row">
                    <PagesRow v-if="beside" :key="beside.key" class="shell__pages" :pages="beside.pages" :label="beside.name" />
                    <div id="row-pages" />
                    <div class="shell__marks"><div id="bar-kept" /><div id="bar-purpose" /></div>
                    <div id="bar-acts" class="shell__acts" />
                </div>
            </TopBar>
            <!-- In a small window: whose figures and over which days. One row, in the same place on every page. -->
            <div v-if="!bare" class="shell__asked">
                <section class="shell__scope" :aria-label="t('app.scopeRow')"><div id="row-scope" /><div id="row-kept" /></section>
                <div id="row-acts" class="shell__acts" />
            </div>

            <AlertBanner
                v-if="!ui.online"
                tone="warning"
                :title="t('states.offlineTitle')"
                :body="t('states.offlineFigures')"
            />

            <AlertBanner
                v-else-if="sessionEnding"
                tone="warning"
                :title="tn('session.endingTitle', minutes)"
                :body="t('session.endingBody')"
            />

            <main id="page" class="shell__content" data-page tabindex="-1">
                <!--
                    One page giving way to the next: the outgoing page fades out, the incoming
                    one fades and lifts in. Keyed on the PATH rather than the full route, so
                    moving the date range or switching company — which only changes the query —
                    refreshes the figures in place instead of replaying the whole page.

                    A section with pages of its own is keyed on the section, which then moves
                    between them itself: its navigation must not leave and return on every step.
                -->
                <router-view v-slot="{ Component, route: current }">
                    <Transition name="fade" mode="out-in">
                        <component
                            :is="Component"
                            :key="current.matched.length > 1 ? current.matched[0].path : current.path"
                        />
                    </Transition>
                </router-view>
            </main>
        </div>

        <!--
            The contextual assistant, mounted once in the shell rather than per page: a reader
            who follows a source link out of an answer should still have the answer open when
            they arrive.
        -->
        <AskPanel v-if="!bare" />

        <LeaveSheet />
        <ToastHost />
        <ReauthDialog v-if="auth.isAuthenticated" />
    </div>
</template>

<style scoped>
.shell { min-height: 100vh; }
.shell__main { display: flex; flex-direction: column; min-width: 0; min-height: 100vh; }
.shell__content { flex: 1; min-width: 0; outline: none; }
/* In a small window it keeps the edges of the pieces under it. */
@media (max-width: 899px) { .shell__main > .banner { margin-inline: var(--space-4); } }
.shell__row { display: flex; align-items: center; gap: var(--space-2); min-width: 0; }
.shell__pages { flex: 1; min-width: 0; }
.shell__row > #row-pages:not(:empty) { flex: 1; min-width: 0; }
.shell__marks { display: flex; flex: none; margin-inline-start: auto; }
.shell__marks > :not(:empty) { display: flex; align-items: center; }
/* What can be done on the page. Where the pages of the area leave it no room it has a row of its own. */
.shell__acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); max-width: 100%; }
.shell__acts:not(:has(*)) { display: none; }
/* A way to another page looks as the pages of the row do. */
.shell__acts :deep(a:not(.btn)) { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-3); border-radius: var(--corner-pill); color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-text); text-decoration: none; }
.shell__acts :deep(a:not(.btn):hover) { background: var(--up); color: var(--text); }
/* What is in it is as high as the pages beside it: the row stands as high from the first moment, and nothing under it moves when an act comes. */
@media (min-width: 900px) {
    .shell__acts :deep(.btn) { min-height: 40px; }
    .shell__acts :deep(.input) { block-size: 40px; min-block-size: 40px; }
    .shell__acts :deep(.seg__item) { min-height: 32px; }
}
/* What the page is asked for stands in one row, which runs on sideways: the first figure is what a small window is for. */
.shell__scope { position: relative; display: flex; gap: var(--space-2); overflow-x: auto; padding: var(--space-1) var(--space-3) var(--space-2); scrollbar-width: none; overscroll-behavior-x: contain; }
.shell__scope > * > :deep(*) { flex: none; }
/* A name of several lines keeps inside the corners of its pill. */
.shell__scope :deep(:is(.choice > *, .pill)) { border-radius: var(--corner-tile); }
/* Two of them share the row, or one of them and what can be done, and a long name goes on in a second line. From three on the row is moved along, and shows where it goes on. The mark of the kept views stays at its end. */
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)) :deep(:is(.choice, .scope > .pill, .btn)) { flex: 0 1 auto; min-inline-size: 0; }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)):has(> :last-child > *) :deep(.choice ~ :is(.choice, .btn)) { flex-shrink: .5; }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)):has(> :last-child > *) :deep(:is(.choice > *, .btn)) { padding-inline-start: var(--space-3); }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)):has(> :last-child > *) :deep(:is(.choice > button, .btn)) { padding-inline-end: var(--space-3); }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)):has(> :last-child > *) :deep(.choice > select) { padding-inline-end: calc(var(--space-5) + var(--space-1)); }
    @supports (appearance: base-select) { .shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)):has(> :last-child > *) :deep(.choice > select::picker-icon) { inset-inline-end: var(--space-2); } }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)) :deep(.scope > .pill) { padding-block: var(--space-1); }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)) :deep(:is(.scope > .pill .company, .choice > button > span, .btn)) { line-height: var(--leading-head); text-align: start; white-space: normal; }
.shell__scope:is(:has(> :first-child > :last-child:nth-child(2)), :has(+ .shell__acts *)) :deep(.choice > select) { inline-size: 100%; padding-block: var(--space-1); line-height: var(--leading-head); white-space: normal; }
.shell__scope:has(> :first-child > :nth-child(3)) :deep(:is(.choice, .scope > .pill)) { max-inline-size: 60vw; }
.shell__scope:not(:has(> * > *)) { display: none; }
.shell__scope > * { display: contents; }
/* What can be done stands at the end of that row where it has the room, so that the page begins a row higher. */
.shell__asked { display: flex; align-items: center; }
.shell__scope { flex: 1 1 auto; min-inline-size: 0; }
.shell__scope:has(+ .shell__acts *) { padding-inline-end: var(--space-2); }
.shell__asked > .shell__acts { flex: none; padding-inline-end: var(--space-3); }
.shell__scope:not(:has(> * > *)) + .shell__acts { padding: var(--space-1) var(--space-3) var(--space-2); }
.shell__skip {
    position: fixed;
    inset-block-start: var(--space-2);
    inset-inline-start: var(--space-4);
    z-index: 70;
    padding: var(--space-3) var(--space-5);
    border-radius: var(--corner-pill);
    background: var(--bone);
    color: var(--on-bone);
    transform: translateY(-200%);
}
.shell__skip:focus { transform: none; }
/* The rail stands beside the page, and the page takes the rest. */
@media (min-width: 900px) {
    .shell__row { flex-wrap: wrap; }
    .shell__pages, .shell__row > #row-pages:not(:empty) { flex: 1 1 0; min-width: 360px; }
    .shell:not(.shell--bare) {
        --beside-the-dock: calc(var(--frame-rail) + 2 * var(--space-3) + var(--space-1));
        max-width: 1800px;
        margin-inline: auto;
        padding-inline: var(--beside-the-dock) var(--space-4);
        transition: padding var(--time-slow) var(--spring);
    }
}
/* Beside the rail with its names the pages of the place hang in it, and need no row of their own. */
@media (min-width: 1240px) {
    .shell--named:not(.shell--bare) { --beside-the-dock: calc(var(--frame-open) + 2 * var(--space-3) + var(--space-1)); }
    .shell--named .shell__pages { display: none; }
    /* What is left of the row then is one mark, and it stands at the end of the line of the name. */
    .shell--named.shell--named :deep(.bar__pages:not(:has(.cnav, .shell__acts *))) { order: 0; flex: none; }
}
.shell--bare .shell__content { display: grid; }
@media print { .shell.shell { max-width: none; padding: 0; } }
</style>
