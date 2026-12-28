<script setup>
/*
 * Where somebody comes to who followed an address to a page that is not theirs.
 *
 * No menu, search or link leads here: they leave out what the reader may not open. An address typed,
 * kept or sent by a colleague does, and it is told why. The page exists, so this never says that it
 * does not. The server names the permissions that are missing, in plain words, and who can give them.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StateBlock from '../components/StateBlock.vue';
import { auth as authApi } from '../api/endpoints.js';
import { asWritten, saidIn } from '../lib/bilingual.js';
import { formatList } from '../lib/format.js';
import { IN_NO_TABLE } from '../lib/pages.js';
import { useI18n } from '../i18n/index.js';
import { isInTheirPart } from '../lib/outsider.js';
import { useAuthStore } from '../stores/auth.js';
import { useResource } from '../composables/useResource.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

/** What they asked for, as typed, or nothing when the guard named no page. */
const attempted = computed(() => {
    const next = route.query.next;

    return typeof next === 'string' && /^\/(?!\/)/.test(next) ? next : null;
});
const page = computed(() => (attempted.value === null ? undefined : router.resolve(attempted.value).name));

const told = useResource((signal) => authApi.whyClosed(page.value, signal));
const answer = computed(() => told.data.value?.data ?? null);

watch(page, (name) => { if (!auth.isFromOutside && !IN_NO_TABLE.includes(name)) told.load(); }, { immediate: true });

/** It was given to them since this address was refused, so they are let through to it. */
watch(answer, async (now) => {
    if (now?.state !== 'open') return;
    await auth.reread().catch(() => {});
    if (auth.pageOf(page.value) !== null) router.replace(attempted.value);
});

/** For an adviser: a page of a kind they are engaged for, of which nothing was given to them. */
const isTheirPart = computed(() => auth.isFromOutside && attempted.value !== null && isInTheirPart(auth.engagement, router.resolve(attempted.value).name));

const why = computed(() => {
    if (auth.isFromOutside) return t(isTheirPart.value ? 'legal.portal.assigned.askFor' : 'legal.portal.notPartBody');
    if (told.isLoading.value) return '';

    const { needs = [], ask = [], one_is_enough: oneIsEnough } = answer.value ?? {};
    if (needs.length === 0) return t('states.forbiddenBody');

    const names = formatList(needs.map((one) => asWritten(saidIn(one.name, locale.value))), locale.value);

    return [
        oneIsEnough ? t('states.forbiddenNeedsOne', { names }) : tn('states.forbiddenNeeds', needs.length, { names }),
        ask.length > 0 ? t('states.askOwnerNamed', { people: formatList(ask.map(asWritten), locale.value) }) : t('states.askOwner'),
    ].join(' ');
});
</script>

<template>
    <div class="forbidden">
        <StateBlock
            page
            state="forbidden"
            :title="t(isTheirPart ? 'legal.portal.assigned.none' : auth.isFromOutside ? 'legal.portal.notPart' : 'states.forbiddenTitle')"
            :body="why"
            :retryable="false"
        />
        <p v-if="attempted" class="forbidden__path">{{ attempted }}</p>
        <!-- Somebody refused at the start has no page of their own to be sent to. -->
        <router-link v-if="attempted !== '/'" to="/" class="forbidden__link">{{ t(auth.isFromOutside ? 'legal.portal.title' : auth.pageOf('dashboard') ? 'nav.dashboard' : 'states.start') }}</router-link>
    </div>
</template>

<style scoped>
.forbidden {
    padding: var(--space-7) var(--space-5);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--space-2);
}
.forbidden__path {
    /* The address, as an address: Latin and left-to-right even on an Arabic screen. */
    direction: ltr;
    unicode-bidi: isolate;
    font-family: var(--font-mono);
    font-size: var(--type-1);
    color: var(--text-muted);
    margin: 0;
}
.forbidden__link {
    color: var(--brand-ink);
    text-decoration-line: underline;
    font-weight: 500;
    font-size: var(--type-1);
}
</style>
