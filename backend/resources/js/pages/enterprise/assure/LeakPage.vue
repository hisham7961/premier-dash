<script setup>
/*
 * Money that seems to be missing. How much is it, is it really missing, and who sees to it? What was expected and what is there are one band
 * with the gap hatched, and what becomes of it stands beside: who follows it, or that nobody does. Under that where it was seen and what it rests on.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LeakAnswer from '../../../components/enterprise/assure/LeakAnswer.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import WhatIsMissing from '../../../components/enterprise/assure/WhatIsMissing.vue';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { notLateBefore } from '../../../lib/enterprise/improvements.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/enterprise/figures.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
/** A month is told as a month; any other period as its source names it. */
const periodOf = (said) => (/^\d{4}-\d{2}$/.test(said ?? '') ? formatBucket(`${said}-01`, 'month', locale.value, { long: true }) : said);
const { params } = useRoute();
const router = useRouter();
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/leaks/${params.leak}`));
const one = computed(() => read.data.value?.data ?? null);
const dialog = useDialog(() => read.load());

const title = computed(() => (one.value ? say(one.value.title) : word('pages.leak')));
const seen = computed(() => [
    { key: 'source', label: word('source'), value: one.value.about.source }, { key: 'period', label: word('period'), value: periodOf(one.value.about.period) },
    { key: 'day', label: word('theDay'), value: day(one.value.on_day) }, { key: 'due', label: word('dueOn'), value: notLateBefore(one.value) ? null : day(one.value.due_on) },
]);
const evidence = computed(() => one.value.evidence.map((its, at) => [at, say(its.label), its.value.key ? say(its.value) : written(its.value, { t, tn, locale: locale.value })]));

const follow = () => dialog.ask({ title: word('followDo'), about: title.value, action: word('followDo'), body: word('followSays'), fields: [], send: async () => {
    const { data } = await api.post('/leaks/follow', { kind: 'leak', id: one.value.id, area: 'treasury' });
    router.push(`/enterprise/excellence/improvements/${data.id}?entity=${scope.value.id}`);

    return { data };
} });
const accept = () => dialog.ask({ title: word('acceptDo'), about: title.value, action: word('acceptDo'), body: word('acceptMeans'), danger: true, fields: [{ key: 'why', type: 'long', label: word('why'), required: true, wide: true }], send: (body) => api.post(`/leaks/${one.value.id}/accept`, { ...body, lock_version: one.value.lock_version }) });
</script>

<template>
  <EnterprisePage :title="title" :whose="one ? title : null" :subtitle="one ? word(`places.${one.place}`) : null">
    <ResourceState :resource="read" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[380]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="8" :rows="[200, 160]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word(one.state === 'settled' ? 'recovered' : 'exposure')" :wide="12" :grips="grips"><WhatIsMissing :one="one" /></Tile></template>
        <template #beside="{ grips }"><LeakAnswer :one="one" :grips="grips" @follow="follow" @accept="accept" /></template>
        <Tile :title="word('seenAt')" :wide="12"><FactList class="told" :facts="seen" /></Tile>
      </Gripping>
      <TileGrid v-if="evidence.length > 0" class="under"><Tile :title="word('evidence')" :wide="12"><FactsOf class="told" :facts="evidence" /></Tile></TileGrid>
      <p class="quiet">{{ word('nothingOwed') }}</p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.told { margin-block-start: var(--space-3); }
.under { margin-block-start: var(--space-2); }
.quiet { margin: var(--space-3) var(--space-5); font-size: var(--type-1); color: var(--text-2); }
</style>
