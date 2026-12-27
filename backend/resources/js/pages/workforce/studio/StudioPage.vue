<script setup>
/*
 * The studio: who is on the way to work and what each waits for, who could be taken in and why, and who approves the
 * fields that weigh most. A name here is no employee at work: tests and an approval stand between.
 */
import { computed, ref } from 'vue';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useRoute, useRouter } from 'vue-router';
import ApproversPart from '../../../components/workforce/studio/ApproversPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ProposalsPart from '../../../components/workforce/studio/ProposalsPart.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StageRows from '../../../components/workforce/studio/StageRows.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { hasTerms } from '../../../lib/workforce/studio.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const route = useRoute();
const router = useRouter();
const office = useWorkforceApi();
const resource = useWorkforceResource((ask) => ask('/studio'));
const now = computed(() => resource.data.value?.data ?? null);
const begins = computed(() => now.value?.may.includes('begin') ?? false);

const chosen = ref(null);
/** The first stage where somebody waits, until one is chosen. */
const at = computed(() => chosen.value ?? now.value?.stages.find(({ count }) => count > 0)?.key ?? 'draft');
const stage = computed(() => now.value?.stages.find(({ key }) => key === at.value) ?? null);
const tabs = computed(() => (now.value?.stages ?? []).map(({ key, count }) => ({ value: key, label: word('tab', { stage: t(`workforce.parts.states.deployment.${key}`), n: count }) })));
const held = computed(() => (now.value?.held ?? []).filter(({ count }) => count > 0));

/** What somebody at work does is changed by a new version, which is tested and approved like the first. */
const advised = useAdvice();
const dialog = useDialog(async (answer) => { await advised.done(); router.push(`/workforce/studio/versions/${answer.data.id}`); });
const nameOf = (one) => `${inLocale(one, 'name', locale.value)}, ${inLocale(one, 'title', locale.value) ?? ''}`;
const change = (who = null) => dialog.ask(async () => {
    const { data } = await office.get('/employees', { per_page: 100 });
    const here = data.filter(hasTerms);
    // An advice was put away with its form: a version begun by hand after it is nobody's advice.
    advised.advice.value = null;

    return {
        title: word('change.title'), body: word('change.body'), action: word('change.act'),
        fields: [{ key: 'who', type: 'choice', label: word('change.who'), options: here.map((one) => ({ value: String(one.id), label: nameOf(one) })), required: true, wide: true }],
        held: { who },
        send: ({ who: id }) => office.post(`/deployments/${id}/versions`, { lock_version: here.find((one) => String(one.id) === id).lock_version, terms: {} }),
    };
}, 'change');
/** What an advice says goes into a new version of whoever it was worked out for, and of nobody else. */
const changeAsAdvised = (id, terms) => dialog.ask(async () => {
    const { data } = await office.get('/employees', { per_page: 100 });
    const one = data.find((its) => its.id === id) ?? (await office.get(`/deployments/${id}`)).data;

    return {
        title: word('change.title'), body: [`${nameOf(one)}.`, ...advised.reasons(), word('change.body')].join(' '), action: word('change.act'), fields: [],
        send: () => office.post(`/deployments/${id}/versions`, { lock_version: one.lock_version, terms }),
    };
}, 'change');

// Another page leads here with the employee whose version is to be written.
if (/^\d+$/.test(String(route.query.change ?? ''))) {
    if (advised.key === null) change(String(route.query.change));
    else advised.begin(({ filled }) => changeAsAdvised(Number(route.query.change), filled.terms ?? {}));
}
</script>

<template>
  <WorkforcePage :title="word('pages.studio')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="begins" :loading="dialog.opening.value === 'change'" @click="change()">{{ word('change.open') }}</UiButton>
      <UiButton v-if="begins" variant="primary" @click="router.push('/workforce/studio/new')">{{ word('begin') }}</UiButton>
    </template>

    <div class="parts">
      <WorkforceRegion :title="word('waits')" :resource="resource" :rows="5">
        <p v-if="held.length > 0" class="held">
          <template v-for="one in held" :key="one.state"><span>{{ tn(`workforce.studio.held.${one.state}`, one.count) }}</span>{{ ' ' }}</template>
          <OpenableLink to="/workforce/employees">{{ word('held.open') }}</OpenableLink>
        </p>
        <SegmentedTabs v-if="tabs.length > 0" :model-value="at" :options="tabs" :aria-label="word('waits')" @update:model-value="(key) => { chosen = key; }" />
        <StageRows v-if="stage?.count > 0" :key="at" :rows="stage.employees" />
        <NothingYet v-else :text="word(`none.${at}`)"><UiButton v-if="begins && at === 'draft'" @click="router.push('/workforce/studio/new')">{{ word('begin') }}</UiButton></NothingYet>
        <p class="ways"><OpenableLink to="/workforce/studio/templates">{{ now.templates === 0 ? word('templatesNone') : tn('workforce.studio.templatesHere', now.templates) }}</OpenableLink></p>
      </WorkforceRegion>
      <ProposalsPart v-if="begins" @changed="resource.load()" />
      <ApproversPart />
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); }
.held { margin: 0 0 var(--space-3); line-height: var(--leading-body); }
.held a, .ways a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.ways { margin: var(--space-3) 0 0; }
.ways a { display: inline-flex; align-items: center; min-height: 40px; }
</style>
