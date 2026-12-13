<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import SideNav from './components/SideNav.vue';
import TopBar from './components/TopBar.vue';
import ToastHost from './components/ToastHost.vue';
import ReauthDialog from './components/ReauthDialog.vue';
import AlertBanner from './components/AlertBanner.vue';
import { useAuthStore } from './stores/auth.js';
import { useUiStore } from './stores/ui.js';
import { useI18n, applyDocumentLocale } from './i18n/index.js';

const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const { t } = useI18n();

const bare = computed(() => route.meta.layout === 'bare' || !auth.isAuthenticated);

onMounted(() => {
    ui.applyTheme();
    ui.watchConnectivity();
    applyDocumentLocale();
});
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
                :body="t('states.offlineBody')"
            />

            <main class="shell__content">
                <router-view v-slot="{ Component }">
                    <component :is="Component" />
                </router-view>
            </main>
        </div>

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
    background: rgba(15, 23, 42, 0.4);
    z-index: 45;
}
@media (min-width: 900px) {
    .scrim { display: none; }
}
</style>
