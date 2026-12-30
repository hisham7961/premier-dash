<script setup>
/*
 * What do I do now, and how far is it until it reads by itself?
 *
 * The step in hand leads, alone and whole; the way stands beside it, each step with what the server says is done there and
 * what that proves. A step that was done is opened again from the way and corrected in the same place. The way can be left
 * anywhere, and stands where it stood when somebody comes back.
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
import Tile from '../../../components/layout/Tile.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WhatItAsks from '../../../components/enterprise/connect/WhatItAsks.vue';
import { STEP, rightBody, rightFields, settingFields } from '../../../lib/enterprise/connecting.js';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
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
const body = ref(null);
const inHand = computed(() => steps.value.find(({ key }) => key === opened.value) ?? steps.value.find(({ state }) => state === 'now') ?? steps.value.find(({ state }) => state === 'waits') ?? steps.value.at(-1) ?? null);
const nthOf = (one) => formatNumber(steps.value.indexOf(one) + 1, { locale: locale.value });
const canChange = (one) => one.state === 'done' && one.key !== 'on' && one.key !== 'server';
const toHand = async () => { await nextTick(); body.value?.querySelector?.('input, select, textarea, button, a')?.focus(); };
const change = (one) => { opened.value = opened.value === one.key ? null : one.key; toHand(); };
/* Whoever goes the way with the keyboard or by ear is taken to what the next step asks for, under its name, and not back to the head of the page. */
watch(next, async (key, before) => {
    if (before === undefined || before === null || key === before) return;
    opened.value = null;
    await toHand();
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
      <div class="bench">
        <div class="bench__hand">
          <Tile v-if="inHand" rank="lead" :title="say(inHand.title, locale)" :period="t('enterprise.center.steps.nth', { n: nthOf(inHand), all: formatNumber(steps.length, { locale }) })" :wide="12">
            <span class="far" aria-hidden="true"><i v-for="one in steps" :key="one.key" :class="[`far--${one.state}`, { 'far--hand': one === inHand }]" /></span>
            <p class="says">{{ isolateFigures(say(inHand.says, locale)) }}</p>
            <div ref="body" class="hand" role="group" :aria-labelledby="`step-${inHand.key}`">
          <PlainForm v-if="inHand.key === 'described'" :action="word('save')" :fields="nameFields" :held="{ name: account.name, ...account.settings }" :send="describe" :about="account.lock_version" @done="opened = null; reread()" />
          <p v-else-if="inHand.key === 'server'">{{ word('serverWaits') }} <OpenableLink to="/enterprise/integrations/hosts">{{ word('servers') }}</OpenableLink></p>
          <template v-else-if="inHand.key === 'right'">
            <WhatItAsks :connector="connector" />
            <template v-if="isTyped && (!connector.has_consent || !isWhole || inHand.state === 'done')">
              <p>{{ word('rightOnce') }}</p>
              <PlainForm :action="word('right')" :fields="rightFields(connector, (key) => t(`enterprise.center.${key}`), named)" :send="giveRight" :about="account.lock_version" @done="opened = null; reread()" />
            </template>
            <template v-if="connector.has_consent && isWhole">
              <p>{{ word('consentSays') }}</p>
              <div><UiButton variant="primary" :loading="busy === 'right'" @click="consent">{{ word('consent', { provider: named(connector) }) }}</UiButton></div>
            </template>
          </template>
          <template v-else-if="inHand.key === 'looked'">
            <p>{{ word('looking') }}</p>
            <div><UiButton :variant="inHand.state === 'now' ? 'primary' : 'secondary'" :loading="busy === 'looked'" @click="look">{{ word(inHand.state === 'now' ? 'look' : 'lookAgain') }}</UiButton></div>
          </template>
          <template v-else-if="inHand.key === 'whose'">
            <p v-if="reach.length > 0">{{ word('reach') }}: <bdi class="mono">{{ reach.join(', ') }}</bdi></p>
            <p v-else-if="!connector.connect.reach_can_be_told">{{ word('reachNot') }}</p>
            <SourcesFound :sources="account.sources" @changed="reread" />
          </template>
          <template v-else-if="inHand.key === 'tried'">
            <p>{{ word('trying') }}</p>
            <PlainForm :action="word(seen ? 'tryAgain' : 'tryIt')" :fields="tryFields" :held="{ dataset: connector.datasets[0]?.key, source_id: String(given[0]?.id ?? '') }" :send="readOne" @done="opened = 'tried'; reread()" />
          </template>
          <template v-else-if="inHand.key === 'chosen'"><section v-for="source in given" :key="source.id" class="source"><h3 v-if="given.length > 1"><bdi>{{ source.name }}</bdi></h3><StreamList :source="source" on-the-way @changed="reread" /></section></template>
          <template v-else-if="inHand.key === 'on'">
            <div v-if="inHand.state === 'done'"><UiButton variant="primary" :to="`/enterprise/integrations/accounts/${account.id}`">{{ word('openAccount') }}</UiButton></div>
              <div v-else><UiButton variant="primary" :loading="busy === 'on'" @click="turnOn">{{ word('on') }}</UiButton></div>
          </template>
              <div v-if="refused.of === inHand.key" role="alert" class="refused"><p v-for="line in refused.lines" :key="line">{{ line }}</p></div>
            </div>
          </Tile>
          <Tile v-if="seen" :title="word('cameTitle')" :wide="12">
            <div class="hand">
              <p v-if="seen.page.rows_not_shown">{{ word('closedRows') }}</p>
              <PreviewResult :seen="{ ...seen.page, asked: true }" />
              <div v-if="!seen.isConfirmed && seen.page.taken > 0" class="acts"><UiButton size="sm" variant="secondary" :loading="busy === 'proof'" @click="confirm(false)">{{ word('rightPage') }}</UiButton><UiButton size="sm" variant="ghost" @click="confirm(true)">{{ word('trialPage') }}</UiButton></div>
              <div v-if="refused.of === 'proof'" role="alert" class="refused"><p v-for="line in refused.lines" :key="line">{{ line }}</p></div>
            </div>
          </Tile>
        </div>
        <div class="bench__way"><Tile :title="word('list')" :wide="12">
          <ol class="steps">
            <li v-for="one in steps" :key="one.key" class="step" :class="[`step--${one.state}`, { 'step--hand': one === inHand }]" :aria-current="one.state === 'now' ? 'step' : undefined">
              <span class="step__nth" aria-hidden="true"><UiIcon v-if="one.state === 'done'" name="check" :size="14" /><template v-else>{{ nthOf(one) }}</template></span>
              <div class="step__head">
                <h3 :id="`step-${one.key}`">{{ say(one.title, locale) }}</h3>
                <StatusChip v-if="one.state === 'waits'" :tone="STEP.waits" :label="word('waits')" /><span v-else class="asUsual">{{ word(one.state) }}</span>
                <UiButton v-if="canChange(one)" size="sm" variant="ghost" :aria-expanded="opened === one.key" :aria-label="calledBy(t('enterprise.center.account.act.change'), say(one.title, locale), locale)" @click="change(one)">{{ t('enterprise.center.account.act.change') }}</UiButton>
              </div>
              <p v-if="one !== inHand">{{ isolateFigures(say(one.says, locale)) }}</p>
              <p v-if="one.key === 'server' && one.state === 'waits' && one !== inHand">{{ word('serverWaits') }} <OpenableLink to="/enterprise/integrations/hosts">{{ word('servers') }}</OpenableLink></p>
            </li>
          </ol>
          <template #foot><p class="says">{{ word('leave') }}</p></template>
        </Tile></div>
      </div>
      <LegalDialog :dialog="dialog" />
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.bench { display: grid; grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr); align-items: start; gap: var(--space-2); }
.bench__hand { display: grid; gap: var(--space-2); min-inline-size: 0; }
.says { margin: 0; max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.far { display: flex; gap: var(--space-1); margin-block: var(--space-2) var(--space-4); }
.far i { flex: 1; block-size: 12px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--border-control); }
.far .far--done { background: var(--teal-hue); box-shadow: none; }
.far .far--now { background: var(--lime-to); box-shadow: none; }
.far .far--hand { flex: 2; }
.hand { display: grid; gap: var(--space-4); margin-block-start: var(--space-4); }
.hand > p { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); }
.hand > p a, .step a { font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
.steps { display: grid; margin: 0; padding: 0; list-style: none; }
.step { position: relative; display: grid; gap: var(--space-1); padding-block-end: var(--space-4); padding-inline-start: var(--space-7); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.step p { margin: 0; }
/* The line that holds the steps together, and stops at the last. What lies ahead has not happened. */
.step:not(:last-child)::before { content: ''; position: absolute; inset-block: 32px 0; inset-inline-start: 13px; inline-size: 2px; background: var(--border-control); }
.step--done:not(:last-child)::before { background: var(--teal-hue); }
.step__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); min-block-size: 28px; }
.step__head h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.step--later h3 { color: var(--text-muted); }
.step__nth { position: absolute; inset-inline-start: 0; display: grid; place-items: center; inline-size: 28px; block-size: 28px; font-size: var(--type-1); font-weight: var(--weight-name); border: 2px solid var(--border-control); border-radius: var(--corner-pill); }
.step--done .step__nth { color: var(--teal-on); background: var(--teal-hue); border-color: var(--teal-hue); }
.step--now .step__nth { color: var(--lime-on); background: var(--lime-to); border-color: var(--lime-to); }
.step--waits .step__nth { border-style: dashed; }
.step--hand:not(.step--now) .step__nth { box-shadow: 0 0 0 3px var(--surface), 0 0 0 5px var(--text); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.refused p { margin: 0; font-size: var(--type-1); color: var(--danger-text); }
.mono { font-size: var(--type-1); overflow-wrap: anywhere; }
.source h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); }
.source + .source { padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
@media (max-width: 1000px) { .bench { grid-template-columns: minmax(0, 1fr); } }
</style>
