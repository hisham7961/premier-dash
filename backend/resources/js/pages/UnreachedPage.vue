<script setup>
/*
 * The server did not answer when the application was opened, and there is a session to go on with.
 *
 * Nobody is asked for a password they need not type. It is tried again by itself, and at once when
 * the connection comes back, and then the page that was asked for opens.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EntranceFrame from '../components/frame/EntranceFrame.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { useWindowName } from '../composables/useWindowName.js';
import { formatTime } from '../lib/format.js';
import { LOCALES, useI18n } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';

const EVERY_MS = 15_000;

const { t, locale, setLocale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const isOffline = computed(() => auth.unreached?.status === 0);
const trying = ref(false);
/** When it was asked last, so that whoever waits sees that somebody goes on asking. */
const lastTried = ref(Date.now());
useWindowName(() => [t('nav.unreached')]);

/** An address of this application, and no other. */
const next = computed(() => {
    const asked = route.query.next;

    return typeof asked === 'string' && /^\/(?!\/)/.test(asked) ? asked : '/';
});

async function tryAgain() {
    if (trying.value) return;
    trying.value = true;
    await auth.bootstrap();
    trying.value = false;
    lastTried.value = Date.now();

    if (auth.isAuthenticated) router.replace(next.value);
    else if (auth.status === 'guest') toSignIn();
}

function toSignIn() {
    router.replace({ name: 'login', query: next.value === '/' ? {} : { next: next.value } });
}

function signOut() {
    auth.forceSignOut();
    toSignIn();
}

let again = null;

onMounted(() => {
    again = setInterval(tryAgain, EVERY_MS);
    window.addEventListener('online', tryAgain);
});
onBeforeUnmount(() => {
    clearInterval(again);
    window.removeEventListener('online', tryAgain);
});
</script>

<template>
  <EntranceFrame :name="t('app.name')" :notice="t('auth.privateNotice')" :languages="LOCALES" :locale="locale" :label="t('app.language')" @choose="setLocale">
    <div class="asked">
      <div class="asked__head" role="status">
        <UiIcon :name="isOffline ? 'offline' : 'alert'" :size="28" class="mark" :class="{ 'mark--offline': isOffline }" />
        <h1 class="asked__title">{{ t('nav.unreached') }}</h1>
        <p>{{ t(isOffline ? 'session.unreachedOffline' : 'session.unreachedBody') }}</p>
      </div>
      <UiButton variant="primary" block :loading="trying" @click="tryAgain">{{ t('app.retry') }}</UiButton>
      <div class="foot">
        <p class="asked__quiet">{{ t('session.lastTried', { when: formatTime(lastTried, locale) }) }}</p>
        <button type="button" class="asked__way" @click="signOut">{{ t('session.signInAgain') }}</button>
      </div>
    </div>
  </EntranceFrame>
</template>

<style scoped>
.mark { color: var(--critical); }
.mark--offline { color: var(--watch); }
.foot { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
</style>
