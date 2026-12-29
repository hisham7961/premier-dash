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
import CopyButton from '../components/CopyButton.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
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

const names = computed(() => formatList((answer.value?.needs ?? []).map((one) => asWritten(saidIn(one.name, locale.value))), locale.value));

/** Why it stays closed, in one sentence. */
const why = computed(() => {
    if (auth.isFromOutside) return t(isTheirPart.value ? 'legal.portal.assigned.askFor' : 'legal.portal.notPartBody');
    if (told.isLoading.value) return '';

    const { needs = [], one_is_enough: oneIsEnough } = answer.value ?? {};
    if (needs.length === 0) return t('states.forbiddenBody');

    return oneIsEnough ? t('states.forbiddenNeedsOne', { names: names.value }) : tn('states.forbiddenNeeds', needs.length, { names: names.value });
});

/** What to do about it, for whoever was told what is missing. */
const whom = computed(() => {
    if (auth.isFromOutside || names.value === '') return null;
    // An account that is only called after its role has no name to ask for: the reader's own word for the role is said instead.
    const ask = (answer.value.ask ?? []).filter((one) => !/^owner$/i.test(String(one).trim()));

    return ask.length > 0 ? t('states.askOwnerNamed', { people: formatList(ask.map(asWritten), locale.value) }) : t('states.askOwner');
});

/** The words to send to them: which permission, and for which page. */
const request = computed(() => t('states.askInWords', { names: names.value, address: `${globalThis.location?.origin ?? ''}${attempted.value ?? ''}` }));
</script>

<template>
  <StateBlock
    page
    state="forbidden"
    :title="t(isTheirPart ? 'legal.portal.assigned.none' : auth.isFromOutside ? 'legal.portal.notPart' : 'states.forbiddenTitle')"
    :body="why"
    :retryable="false"
  >
    <div v-if="!auth.isFromOutside && told.isLoading.value" class="coming" aria-busy="true"><span class="skeleton" /><span class="skeleton" /></div>
    <p v-if="whom" class="whom">{{ whom }}</p>
    <p v-if="attempted" class="attempted"><bdi dir="ltr" data-code>{{ attempted }}</bdi></p>
    <!-- Somebody refused at the start has no page of their own to be sent to. -->
    <div class="ways">
      <UiButton v-if="attempted !== '/'" to="/" variant="primary">{{ t(auth.isFromOutside ? 'legal.portal.title' : auth.pageOf('dashboard') ? 'nav.dashboard' : 'states.start') }}</UiButton>
      <CopyButton v-if="whom" :text="request" :label="t('states.askCopy')" :copied="t('app.copied')" />
    </div>
  </StateBlock>
</template>

<style scoped>
.coming { display: grid; gap: var(--space-2); width: min(100%, 420px); }
.coming > * { height: 16px; }
.coming > :last-child { width: 60%; }
.whom { margin: var(--space-2) 0 0; color: var(--text); line-height: var(--leading-body); }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-5); }
/* The address, as an address: Latin and left-to-right even on an Arabic screen. */
.attempted { margin: var(--space-4) 0 0; color: var(--text-3); font-family: var(--font-mono); font-size: var(--type-1); overflow-wrap: anywhere; }
</style>
