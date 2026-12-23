<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskPanel from './components/AskPanel.vue';
import SideNav from './components/SideNav.vue';
import TopBar from './components/TopBar.vue';
import ToastHost from './components/ToastHost.vue';
import ReauthDialog from './components/ReauthDialog.vue';
import AlertBanner from './components/AlertBanner.vue';
import { setAdviceHandler } from './api/client.js';
import { permissionGuard } from './router.js';
import { useAuthStore } from './stores/auth.js';
import { useUiStore } from './stores/ui.js';
import { useI18n, applyDocumentLocale } from './i18n/index.js';
import { isEnding, minutesLeft } from './lib/session.js';

const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const { t, tn } = useI18n();

const bare = computed(() => route.meta.layout === 'bare' || !auth.isAuthenticated);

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

/*
 * The same for somebody from outside whose engagement ends, or opens less, while they are on a page of
 * it: the way to that page is asked for again, and leads to the one that says what became of it.
 */
watch(
    () => auth.user?.engagements,
    async (now, before) => {
        if (!now || !before || !auth.isFromOutside) return;
        const way = await permissionGuard(route);
        if (way !== true) router.replace(way);
    },
);

watch(() => route.path, () => auth.recountWaiting());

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
    <div class="shell" :class="{ 'shell--bare': bare }">
        <SideNav v-if="!bare" />
        <div v-if="!bare && ui.navOpen" class="scrim" @click="ui.toggleNav(false)" />

        <div class="shell__main">
            <TopBar v-if="!bare" />

            <AlertBanner
                v-if="!ui.online"
                tone="warning"
                icon="!"
                :title="t('states.offlineTitle')"
                :body="t('states.offlineFigures')"
            />

            <AlertBanner
                v-else-if="sessionEnding"
                tone="warning"
                icon="!"
                :title="tn('session.endingTitle', minutes)"
                :body="t('session.endingBody')"
            />

            <main class="shell__content">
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

        <ToastHost />
        <ReauthDialog v-if="auth.isAuthenticated" />
    </div>
</template>

<style scoped>
.shell {
    display: flex;
    min-height: 100vh;
    align-items: stretch;
}
.shell__main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}
.shell__content {
    flex: 1;
    min-width: 0;
}
.shell--bare .shell__content {
    display: grid;
    place-items: center;
    padding: 24px 16px;
}
.scrim {
    position: fixed;
    inset: 0;
    background: var(--scrim-soft);
    z-index: 45;
}
@media (min-width: 900px) {
    .scrim { display: none; }
}
</style>
