<script setup>
/*
 * The way from a name to an account that is read, one step after the other. The server says at every step what is done,
 * what that proves and what it does not; so the way can be left anywhere, and stands where it stood when somebody comes back.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import PreviewResult from '../../../components/enterprise/builder/PreviewResult.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SourcesFound from '../../../components/enterprise/connect/SourcesFound.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatItAsks from '../../../components/enterprise/connect/WhatItAsks.vue';
import { STEP, rightBody, rightFields, settingFields } from '../../../lib/enterprise/connecting.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.steps.${key}`, values);
const route = useRoute();
const api = useEnterpriseApi();
const store = useEnterpriseStore();
const ui = useUiStore();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const at = computed(() => `/accounts/${route.params.account}`);

const told = useEnterpriseResource(async (ask) => {
    const [account, life] = await Promise.all([ask(at.value), ask(`${at.value}/life`)]);
    const connector = await ask(`/connectors/${account.data.provider.key}`);

    return { account: account.data, life: life.data, connector: connector.data };
}, { also: () => route.params.account });
const account = computed(() => told.data.value?.account ?? null);
const connector = computed(() => told.data.value?.connector ?? null);
const steps = computed(() => told.data.value?.life.steps ?? []);
const next = computed(() => steps.value.find(({ state }) => state === 'now')?.key ?? null);
const given = computed(() => (account.value?.sources ?? []).filter(({ state }) => state === 'given'));

/** One that was done can be opened again and corrected. */
const opened = ref(null);
const isOpen = (one) => one.state === 'now' || one.state === 'waits' || opened.value === one.key;
const bodies = ref({});
/* Whoever goes the way with the keyboard or by ear is taken to what the next step asks for, under its name, and not back to the head of the page. */
watch(next, async (key, before) => {
    if (before === undefined || before === null || key === before) return;
    opened.value = null;
    await nextTick();
    bodies.value[key]?.querySelector?.('input, select, textarea, button, a')?.focus();
});

const reread = () => told.load();
const dialog = useDialog(reread);
const versioned = (body = {}) => ({ ...body, lock_version: account.value.lock_version });
const busy = ref(null);
const refused = ref({ of: null, lines: [] });
/** A step that is one press: what was refused is said beneath it, and not in a corner that goes away. */
async function press(key, send) {
    if (busy.value !== null) return;
    busy.value = key;
    refused.value = { of: null, lines: [] };

    try {
        const answer = await send();
        await reread();

        return answer;
    } catch (error) {
        refused.value = { of: key, lines: refusalsOf(error, t, locale.value) };
        // Somebody else did something meanwhile, so what stands here is no longer true.
        if (error.status === 409) await reread();
    } finally {
        busy.value = null;
    }

    return null;
}

const nameFields = computed(() => [{ key: 'name', type: 'text', label: t('enterprise.center.provider.name'), required: true, wide: true }, ...settingFields(connector.value, named)]);
const describe = ({ name, ...settings }) => api.patch(at.value, versioned({ name, settings: Object.fromEntries(Object.entries(settings).map(([key, value]) => [key, value ?? ''])) }));
const isTyped = computed(() => connector.value.connect.secrets.length > 0);
const isWhole = computed(() => account.value.secrets.filter(({ is_optional: optional }) => !optional).every(({ is_there: there }) => there));
const giveRight = (body) => api.put(`${at.value}/secrets`, versioned(rightBody(body)));
const consent = () => press('right', async () => { const { data } = await api.post(`${at.value}/consent`, versioned()); window.location.assign(data.address); });
const look = () => press('looked', () => api.post(`${at.value}/sources`));

const seen = ref(null);
const tryFields = computed(() => [
    ...(given.value.length > 1 ? [{ key: 'source_id', type: 'choice', label: word('whichSource'), required: true, options: given.value.map((one) => ({ value: String(one.id), label: one.name })) }] : []),
    { key: 'dataset', type: 'choice', label: word('which'), required: true, options: connector.value.datasets.map((one) => ({ value: one.key, label: named(one) })) },
]);
const readOne = async (body) => { seen.value = await api.post(`${at.value}/test`, body); return seen.value; };
const confirm = (isTrial) => press('proof', async () => { await api.post(`${at.value}/proof`, { change: seen.value.change, is_trial: isTrial }); ui.toast(word('provenDone'), 'success'); seen.value = { ...seen.value, isConfirmed: true }; });
const turnOn = () => press('on', async () => { await api.post(`${at.value}/activate`, versioned()); ui.toast(word('onDone'), 'success'); });
const reach = computed(() => (account.value.secrets.flatMap(({ scopes }) => scopes ?? [])));
</script>

<template>
  <ResourceState :resource="told" :rows="8" page>
    <EnterprisePage :title="account.name" :subtitle="word('subtitle', { provider: named(connector), company: asWritten(inLocale(store.company, 'name', locale)) })" :within="{ label: word('openAccount') }">
      <p class="quiet">{{ word('leave') }}</p>
      <ol class="steps" :aria-label="word('list')">
        <li v-for="(one, nth) in steps" :key="one.key" class="step" :class="`step--${one.state}`" :aria-current="one.state === 'now' ? 'step' : undefined">
          <div class="step__head">
            <span class="step__nth" aria-hidden="true">{{ formatNumber(nth + 1, { locale }) }}</span>
            <h2 :id="`step-${one.key}`">{{ say(one.title, locale) }}</h2>
            <StatusChip v-if="one.state !== 'later'" :tone="STEP[one.state]" :label="word(one.state)" />
            <UiButton v-if="one.state === 'done' && one.key !== 'on' && one.key !== 'server'" size="sm" variant="ghost" :aria-expanded="opened === one.key" @click="opened = opened === one.key ? null : one.key">{{ t('enterprise.center.account.act.change') }}</UiButton>
          </div>
          <p class="step__says">{{ isolateFigures(say(one.says, locale)) }}</p>
          <div v-if="isOpen(one)" :ref="(it) => { bodies[one.key] = it; }" class="step__body" role="group" :aria-labelledby="`step-${one.key}`">
            <PlainForm v-if="one.key === 'described'" :action="word('save')" :fields="nameFields" :held="{ name: account.name, ...account.settings }" :send="describe" :about="account.lock_version" @done="opened = null; reread()" />
            <p v-else-if="one.key === 'server'">{{ word('serverWaits') }} <OpenableLink to="/enterprise/integrations/hosts">{{ word('servers') }}</OpenableLink></p>
            <template v-else-if="one.key === 'right'">
              <WhatItAsks :connector="connector" />
              <template v-if="isTyped && (!connector.has_consent || !isWhole || one.state === 'done')">
                <p>{{ word('rightOnce') }}</p>
                <PlainForm :action="word('right')" :fields="rightFields(connector, (key) => t(`enterprise.center.${key}`), named)" :send="giveRight" :about="account.lock_version" @done="opened = null; reread()" />
              </template>
              <template v-if="connector.has_consent && isWhole">
                <p>{{ word('consentSays') }}</p>
                <div><UiButton variant="primary" :loading="busy === 'right'" @click="consent">{{ word('consent', { provider: named(connector) }) }}</UiButton></div>
              </template>
            </template>
            <template v-else-if="one.key === 'looked'">
              <p>{{ word('looking') }}</p>
              <div><UiButton :variant="one.state === 'now' ? 'primary' : 'secondary'" :loading="busy === 'looked'" @click="look">{{ word(one.state === 'now' ? 'look' : 'lookAgain') }}</UiButton></div>
            </template>
            <template v-else-if="one.key === 'whose'">
              <p v-if="reach.length > 0">{{ word('reach') }}: <bdi class="mono">{{ reach.join(', ') }}</bdi></p>
              <p v-else-if="!connector.connect.reach_can_be_told">{{ word('reachNot') }}</p>
              <SourcesFound :sources="account.sources" @changed="reread" />
            </template>
            <template v-else-if="one.key === 'tried'">
              <p>{{ word('trying') }}</p>
              <PlainForm :action="word(seen ? 'tryAgain' : 'tryIt')" :fields="tryFields" :held="{ dataset: connector.datasets[0]?.key, source_id: String(given[0]?.id ?? '') }" :send="readOne" @done="opened = 'tried'; reread()" />
            </template>
            <template v-else-if="one.key === 'chosen'"><section v-for="source in given" :key="source.id" class="source"><h3 v-if="given.length > 1"><bdi>{{ source.name }}</bdi></h3><StreamList :source="source" on-the-way @changed="reread" /></section></template>
            <template v-else-if="one.key === 'on'">
              <div><UiButton variant="primary" :loading="busy === 'on'" @click="turnOn">{{ word('on') }}</UiButton></div>
            </template>
            <div v-if="refused.of === one.key" role="alert" class="refused"><p v-for="line in refused.lines" :key="line">{{ line }}</p></div>
          </div>
          <div v-if="one.key === 'tried' && seen" class="step__body">
            <p v-if="seen.page.rows_not_shown">{{ word('closedRows') }}</p>
            <PreviewResult :seen="{ ...seen.page, asked: true }" />
            <div v-if="!seen.isConfirmed && seen.page.taken > 0" class="acts"><UiButton size="sm" variant="secondary" :loading="busy === 'proof'" @click="confirm(false)">{{ word('rightPage') }}</UiButton><UiButton size="sm" variant="ghost" @click="confirm(true)">{{ word('trialPage') }}</UiButton></div>
            <div v-if="refused.of === 'proof'" role="alert" class="refused"><p v-for="line in refused.lines" :key="line">{{ line }}</p></div>
          </div>
        </li>
      </ol>
      <LegalDialog :dialog="dialog" />
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.steps { display: grid; margin: 0; padding: 0; list-style: none; max-width: 60rem; }
.step { position: relative; padding: 0 0 var(--space-5); padding-inline-start: var(--space-7); }
/* The line that holds the steps together, and stops at the last. */
.step:not(:last-child)::before { content: ''; position: absolute; inset-block: 32px 4px; inset-inline-start: 14px; width: 1px; background: var(--border-control); }
.step__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); min-height: 30px; }
.step__nth { position: absolute; inset-inline-start: 0; display: grid; place-items: center; width: 29px; height: 29px; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); border: 1.5px solid var(--border-control); border-radius: var(--corner-pill); }
.step--now .step__nth { color: var(--surface); background: var(--brand-ink); border-color: var(--brand-ink); }
.step--done .step__nth { color: var(--positive-text); border-color: var(--positive-text); }
h2 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.step--later h2 { color: var(--text-muted); font-weight: 500; }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); }
.step__says { margin: var(--space-1) 0 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.step__body { display: grid; gap: var(--space-3); margin-block-start: var(--space-3); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.step__body > p { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); }
.step__body a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.refused p { margin: 0; font-size: var(--type-1); color: var(--danger-text); }
.mono { font-size: var(--type-1); overflow-wrap: anywhere; }
.source + .source { padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
@media (max-width: 560px) { .step { padding-inline-start: 0; } .step__nth { position: static; } .step:not(:last-child)::before { content: none; } .step__body { padding: var(--space-4) var(--space-3); } }
</style>
