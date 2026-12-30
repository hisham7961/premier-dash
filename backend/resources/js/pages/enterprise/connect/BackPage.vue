<script setup>
/*
 * Where the page of a provider leads back to after somebody said yes there. What it brings is good once and for a
 * minute, so it is taken out of the address before anything else is done, and goes to the server in a request that is
 * not written down anywhere on the way.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import { api } from '../../../api/client.js';
import { addressIn } from '../../../api/enterprise.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.back.${key}`);
const route = useRoute();
const router = useRouter();

/* The state begins with the numbers of the company and of the account it was asked for; the rest of it the server judges. */
const { state = '', code = '' } = Object.fromEntries(Object.entries(route.query).map(([key, value]) => [key, String([value].flat()[0] ?? '')]));
const [company, account] = /^(\d+)\.(\d+)\./.exec(state)?.slice(1).map(Number) ?? [null, null];
/** What came of it, and under it what that means here. */
const refused = ref(company === null ? { title: word('cut'), body: word('cutSays') } : null);
const onward = computed(() => (company === null ? null : { path: `/enterprise/integrations/accounts/${account}/connect`, query: { entity: String(company) } }));

onMounted(async () => {
    await router.replace({ path: route.path, query: {} });
    if (company === null) return;

    try {
        // Without a code the provider was told no, or it refused: the server closes what was begun.
        await api.put(addressIn({ kind: 'company', id: company }, `/accounts/${account}/consent`), { state, ...(code === '' ? {} : { code }) });
        useUiStore().toast(word('done'), 'success');
        await router.replace(onward.value);
    } catch (error) {
        refused.value = code === '' ? { title: word('refused'), body: word('refusedSays') } : { title: word('notTaken'), body: refusalsOf(error, t, locale.value).join(' ') };
    }
});
</script>

<template>
  <EnterprisePage :title="word('title')">
    <!-- What is under way has the shape of the page it leads to; what went wrong says first that nothing was lost. -->
    <div v-if="refused === null" role="status"><StateBlock state="loading" :title="word('works')" shape="links" page /></div>
    <StateBlock v-else state="error" :retryable="false" :title="refused.title" :body="refused.body" shape="links" page>
      <UiButton v-if="onward" variant="primary" :to="onward">{{ word('again') }}</UiButton>
      <OpenableLink v-else to="/enterprise/integrations">{{ word('home') }}</OpenableLink>
    </StateBlock>
  </EnterprisePage>
</template>
