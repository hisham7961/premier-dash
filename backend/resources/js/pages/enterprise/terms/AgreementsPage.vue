<script setup>
/* Every term of the contracts of a company the reader may open: drafts first, then what holds, then what held. */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { inLine } from '../../../lib/enterprise/agreed.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useTermForm } from '../../../components/enterprise/terms/useTermForm.js';

const { t, locale } = useI18n();
const { word, say, named } = useTermForm();
const route = useRoute();
const router = useRouter();
const api = useEnterpriseApi();
const day = (value) => (value ? formatDate(value, locale.value) : null);
const chosen = computed(() => (route.query.paper ? Number(route.query.paper) : null));
const answer = useEnterpriseResource((ask) => ask('/terms', chosen.value ? { paper: chosen.value } : {}));
const meta = computed(() => answer.data.value?.meta ?? {});
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const TONES = { verified: 'positive', asked: 'warning', draft: 'info' };
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: one.partner ? `${say(one.kind.title)}: ${one.partner}` : say(one.kind.title), to: { path: `/enterprise/agreements/${one.id}`, query: entity.value }, state: say(one.state.title), tone: TONES[one.state.value] ?? 'neutral',
    about: [
        inLine([one.paper?.title, one.section], locale.value), one.from ? (one.last_day ? word('days', { from: day(one.from), to: day(one.last_day) }) : word('since', { from: day(one.from) })) : null,
        one.lacks.length > 0 ? word('lacks', { names: formatList(one.lacks.map(({ title }) => say(title)), locale.value) }) : null,
    ],
})));
const GROUPS = { drafts: ['draft', 'asked'], hold: ['verified'], over: ['replaced', 'ended'], aside: ['dropped'] };
const groups = computed(() => Object.entries(GROUPS).map(([key, states]) => ({ key, rows: lines.value.filter(({ one }) => states.includes(one.state.value)) })).filter(({ rows }) => rows.length > 0));
const waits = computed(() => lines.value.some(({ one }) => one.approval_id));
const papers = computed(() => (meta.value.papers ?? []).map(({ id, title }) => ({ value: id, label: title })));

/** The contract that was chosen, sentence by sentence. All of its text is read where somebody asks for it, and that is written down. */
const paper = ref(null);
const readPaper = async () => { paper.value = (await api.get(`/terms/papers/${chosen.value}`)).data; };
watch(chosen, () => { paper.value = null; });
const choose = async (id) => { await router.replace({ query: { ...route.query, paper: id || undefined } }); answer.load(); };

const dialog = useDialog(answer.load);
const read = () => dialog.ask({
    title: word('readTitle'), action: word('read'), body: word('readMeans'), said: null, held: { paper: chosen.value }, fields: [{ key: 'paper', type: 'choice', label: word('contract'), options: papers.value, required: true }],
    send: ({ paper: id }) => api.post(`/terms/papers/${id}/read`, {}).then((told) => ({ ...told, id })),
    after: async ({ data, id }) => {
        await choose(id);
        dialog.tell(word('readTitle'), [word(data.made > 0 ? 'found' : 'foundNothing', { n: data.made }), data.known > 0 ? word('foundKnown', { n: data.known }) : null, data.thrown_away > 0 ? word('thrownAway', { n: data.thrown_away }) : null].filter(Boolean));
    },
});
const write = (sentence) => dialog.ask({
    title: word('writeTitle'), action: word('write'), body: sentence.words, fields: [{ key: 'kind', type: 'choice', label: word('kind'), options: named(meta.value.kinds), required: true }],
    send: ({ kind }) => api.post(`/terms/papers/${chosen.value}/write`, { at: sentence.at, kind }), after: ({ data }) => router.push({ path: `/enterprise/agreements/${data.id}`, query: entity.value }),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.terms.pages.agreements')" :subtitle="word('subtitle')">
    <template v-if="meta.may_keep && papers.length > 0" #actions><UiButton variant="primary" @click="read">{{ word('read') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="6">
      <UiField v-if="papers.length > 1" class="which" :label="word('contract')" for-id="which-contract"><UiSelect id="which-contract" :model-value="chosen ?? ''" :options="papers" :placeholder="word('everyContract')" @update:model-value="choose" /></UiField>
      <NothingYet v-if="lines.length === 0" :text="word('none')">{{ word(papers.length > 0 ? 'noneMeans' : 'noContract') }}</NothingYet>
      <PageSection v-for="group in groups" :key="group.key" :title="word(`groups.${group.key}`)" :subtitle="group.key === 'drafts' ? word('draftsMean') : null">
        <RowList :rows="group.rows" />
        <ApprovalsLink v-if="group.key === 'drafts' && waits" />
      </PageSection>
      <AlertBanner v-if="paper?.why_not" tone="info" :body="paper.why_not.said" />
      <PageSection v-if="chosen && meta.may_keep && !paper?.why_not" :title="word('sentences')" :subtitle="word('sentencesMean')">
        <UiButton v-if="paper === null" size="sm" @click="readPaper">{{ word('showText') }}</UiButton>
        <FoldedPart v-else :label="word('readSentences', { n: paper.sentences.length })">
          <ol class="sentences">
            <li v-for="sentence in paper.sentences" :key="sentence.at"><p dir="auto">{{ sentence.words }}</p><UiButton size="sm" variant="ghost" @click="write(sentence)">{{ word('makeOne') }}</UiButton></li>
          </ol>
        </FoldedPart>
      </PageSection>
      <p class="ways"><OpenableLink :to="{ path: '/enterprise/supply', query: { view: 'supply.agreements', ...entity } }">{{ word('openSupply') }}</OpenableLink><OpenableLink :to="{ path: '/enterprise/commerce', query: { view: 'commerce.agreements', ...entity } }">{{ word('openCommerce') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.which { max-width: 28rem; margin-block-end: var(--space-4); }
.sentences { margin: 0; padding: 0; list-style: none; }
.sentences li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-3); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.sentences p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
@media (max-width: 560px) { .sentences li { grid-template-columns: 1fr; } }
</style>
