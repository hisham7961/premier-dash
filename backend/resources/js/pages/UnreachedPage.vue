<script setup>
/*
 * The server did not answer when the application was opened, and there is a session to go on with.
 *
 * Nobody is asked for a password they need not type. It is tried again by itself, and at once when
 * the connection comes back, and then the page that was asked for opens.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import { useI18n } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';

const EVERY_MS = 15_000;

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const isOffline = computed(() => auth.unreached?.status === 0);
const trying = ref(false);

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
    <div class="unreached">
        <StateBlock
            page
            :state="isOffline ? 'offline' : 'error'"
            :title="t('nav.unreached')"
            :body="t(isOffline ? 'session.unreachedOffline' : 'session.unreachedBody')"
            @retry="tryAgain"
        />
        <UiButton variant="ghost" @click="signOut">{{ t('session.signInAgain') }}</UiButton>
    </div>
</template>

<style scoped>
.unreached { display: grid; justify-items: center; gap: var(--space-1); }
</style>
