<script setup>
/*
 * Where the navigation guard sends a reader who may not open a page.
 *
 * Deliberately not the not-found page. A page the reader's role does not include is a page
 * that exists and is not theirs, and saying "that page does not exist" to an executive who was
 * shown the link is both untrue and unhelpful — `StateBlock`'s own note says a forbidden page
 * "explains the missing permission instead of pretending the page is missing". The address
 * they asked for is named, so the reader can tell the owner what to grant, and nothing else
 * about it is said: a permission's description would be a disclosure of its own.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import StateBlock from '../components/StateBlock.vue';
import { useI18n } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();

/** What they asked for, as typed, or nothing when the guard named no page. */
const attempted = computed(() => {
    const next = route.query.next;

    return typeof next === 'string' && next.startsWith('/') ? next : null;
});
</script>

<template>
    <div class="forbidden">
        <StateBlock
            state="forbidden"
            :title="t(auth.isFromOutside ? 'legal.portal.notPart' : 'states.forbiddenTitle')"
            :body="t(auth.isFromOutside ? 'legal.portal.notPartBody' : 'states.forbiddenBody')"
            :retryable="false"
        />
        <p v-if="attempted" class="forbidden__path">{{ attempted }}</p>
        <!-- Somebody refused at the start has no page of their own to be sent to. -->
        <router-link v-if="attempted !== '/'" to="/" class="forbidden__link">{{ t(auth.isFromOutside ? 'legal.portal.title' : auth.can('dashboard.view') ? 'nav.dashboard' : 'states.start') }}</router-link>
    </div>
</template>

<style scoped>
.forbidden {
    padding: 48px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}
.forbidden__path {
    /* The address, as an address: Latin and left-to-right even on an Arabic screen. */
    direction: ltr;
    unicode-bidi: isolate;
    font-family: var(--font-mono);
    font-size: 13px;
    color: var(--text-muted);
    margin: 0;
}
.forbidden__link {
    color: var(--brand-ink);
    font-weight: 600;
    font-size: 14px;
}
</style>
