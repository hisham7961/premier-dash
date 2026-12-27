<script setup>
/* Money that seems to be missing: what was expected and what is there, what makes it right, who follows it, and what may be done. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/enterprise/figures.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const { params } = useRoute();
const router = useRouter();
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/leaks/${params.leak}`));
const one = computed(() => read.data.value?.data ?? null);
const dialog = useDialog(() => read.load());

const isSuspected = computed(() => one.value.state === 'open' && one.value.reason === 'suspected');
const standing = computed(() => (one.value.state === 'open' || one.value.state === 'explained' ? word(`reasons.${one.value.reason}`) : word(`leakStates.${one.value.state}`)));
const amounts = computed(() => ['expected', 'observed', 'exposure', 'suspected', 'recovered'].filter((key) => one.value[key]).map((key) => [key, one.value[key]]));
const facts = computed(() => [
    ['place', word('place'), word(`places.${one.value.place}`)], ['source', word('source'), one.value.about.source], ['period', word('period'), one.value.about.period], ['day', word('theDay'), day(one.value.on_day)], ['due', word('dueOn'), day(one.value.due_on)],
]);
const evidence = computed(() => one.value.evidence.map((its, at) => [at, say(its.label), its.value.key ? say(its.value) : written(its.value, { t, tn, locale: locale.value })]));

const follow = () => dialog.ask({ title: word('followDo'), action: word('followDo'), body: word('followSays'), fields: [], send: async () => {
    const { data } = await api.post('/leaks/follow', { kind: 'leak', id: one.value.id, area: 'treasury' });
    router.push(`/enterprise/excellence/improvements/${data.id}?entity=${scope.value.id}`);

    return { data };
} });
const accept = () => dialog.ask({ title: word('acceptDo'), action: word('acceptDo'), body: word('acceptMeans'), danger: true, fields: [{ key: 'why', type: 'long', label: word('why'), required: true, wide: true }], send: (body) => api.post(`/leaks/${one.value.id}/accept`, { ...body, lock_version: one.value.lock_version }) });
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="say(one.title)" :subtitle="isSuspected ? word('leakSays') : null" :whose="say(one.title)">
    <template #actions>
      <UiButton v-if="one.may.includes('accept')" variant="secondary" @click="accept">{{ word('acceptDo') }}</UiButton>
      <UiButton v-if="one.may.includes('follow')" variant="primary" @click="follow">{{ word('followDo') }}</UiButton>
    </template>
    <AlertBanner v-if="one.waits" tone="info">{{ word('acceptWaits') }} <OpenableLink :to="one.waits">{{ word('openRequest') }}</OpenableLink></AlertBanner>
    <AlertBanner v-if="one.state === 'accepted'" tone="info" :body="word('letGoBy', { name: one.accepted_by ?? word('somebody'), why: one.why ?? '' })" />
    <div class="stands"><StatusChip :label="standing" :tone="isSuspected ? 'warning' : one.state === 'settled' ? 'positive' : 'neutral'" /></div>
    <dl class="amounts"><div v-for="[key, metric] in amounts" :key="key"><dt>{{ word(key) }}</dt><dd><ViewFigure :metric="metric" /></dd></div></dl>
    <FactsOf :facts="facts" />
    <PageSection v-if="evidence.length > 0" :title="word('evidence')"><FactsOf :facts="evidence" /></PageSection>
    <PageSection v-if="one.followed" :title="word('followedBy')">
      <RowList v-if="one.followed.link" :rows="[{ key: 1, name: say(one.followed.title), to: one.followed.link, state: word(`stages.${one.followed.stage}`) }]" />
      <p v-else class="quiet">{{ word('followedHidden') }}</p>
    </PageSection>
    <p class="quiet">{{ word('nothingOwed') }}</p>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.amounts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
dt, .quiet { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-3); font-weight: 500; }
.quiet { margin: 0; }
</style>
