<script setup>
/*
 * One feasibility paper, read for what it wants decided: whether its conditions are met or what it lacks leads, and beside it where the paper
 * stands and the next step. Then what it says in short and its ways, the money of the chosen one month by month, and everything it takes. A version is never changed: a
 * new one is written part by part and tried on the server after each part, and kept only when somebody says so.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PaperMoney from '../../../components/strategy/chances/PaperMoney.vue';
import PaperOutcome from '../../../components/strategy/chances/PaperOutcome.vue';
import PaperStanding from '../../../components/strategy/chances/PaperStanding.vue';
import PaperTake from '../../../components/strategy/chances/PaperTake.vue';
import PaperVersions from '../../../components/strategy/chances/PaperVersions.vue';
import PaperWays from '../../../components/strategy/chances/PaperWays.vue';
import PaperWork from '../../../components/strategy/chances/PaperWork.vue';
import PaperWriting from '../../../components/strategy/chances/PaperWriting.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import Tile from '../../../components/layout/Tile.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { contentOf, usePaperForms } from '../../../composables/usePaperForms.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useChanceChoices } from '../../../composables/useChanceForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

/** Decided, waiting or over: then a new version is written only after the opportunity was taken up again. */
const CLOSED = ['awaiting_approval', 'rejected', 'deferred', 'completed', 'abandoned', 'learned'];
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);

const id = computed((before) => route.params.paper ?? before);
const asked = computed(() => (/^\d+$/.test(route.query.version ?? '') ? route.query.version : null));
const paper = useStrategyResource((ask) => ask(`/opportunities/papers/${id.value}${asked.value ? `/versions/${asked.value}` : ''}`), { also: () => [id.value, asked.value] });
const one = computed(() => paper.data.value?.data ?? null);
const isNewest = computed(() => one.value.shown.version === one.value.versions[0]?.version);

const mayWrite = computed(() => auth.can('strategy.prepare') && one.value !== null && isNewest.value && !CLOSED.includes(one.value.opportunity?.stage.value));
const people = useChanceChoices(() => auth.can('strategy.prepare'));
const offered = useStrategyResource((ask) => ask('/opportunities/papers/choices'), { ready: () => auth.can('strategy.prepare') });
const { forms } = usePaperForms({ people: people.people, criteria: computed(() => offered.data.value?.data.criteria ?? []), metrics: computed(() => offered.data.value?.data.metric_names ?? []) });

/** `{ name, content, shown, changed }` while somebody writes: `shown` is what the server made of it. */
const draft = ref(null);
const shown = computed(() => draft.value?.shown ?? one.value.shown);
const begin = () => { draft.value = { name: one.value.name, content: contentOf(one.value.shown), shown: one.value.shown, changed: false }; };
useUnsaved(() => draft.value?.changed === true);
watch([id, asked], () => { draft.value = null; });

const dialog = useDialog(() => {});
/** A part is taken into the draft once the server could work with the whole of it, and so is refused where it was typed. */
async function takeIn(next) {
    const body = { name: next.name ?? draft.value.name, content: next.content };
    const { data } = await center.post(`/opportunities/${one.value.opportunity.id}/papers/try`, body);
    draft.value = { ...body, shown: data, changed: true };

    return { data };
}
function write(part, about = null) {
    const { take, ...spec } = forms[part](draft.value, shown.value.evidence.rows, about);
    dialog.ask({ ...spec, send: (body) => takeIn(take(body)) });
}
const leaveOut = (list, its, name) => dialog.ask({
    title: word('leaveOut', { name }), body: word('leaveOutNote'), action: word('leaveOutDo'), danger: true, said: t('strategy.chances.write.taken'),
    send: () => takeIn({ content: { ...draft.value.content, [list]: draft.value.content[list].filter(({ key }) => key !== its.key) } }),
});

const toNewest = () => router.push({ query: { ...route.query, version: undefined } });
const { busy, refusals, run } = useAct();
async function keep() {
    const { name, content } = draft.value;
    if (!await run(() => center.put(`/opportunities/papers/${id.value}`, { after_version: one.value.version, name, content }))) return;
    draft.value = null;
    useUiStore().toast(word('kept'), 'success');
    if (asked.value) await router.replace({ query: { ...route.query, version: undefined } });
    else await paper.load();
}
</script>

<template>
  <RecordState page :resource="paper" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[210, 190]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="draft?.name ?? one.name" :subtitle="one.opportunity ? inLocale(one.opportunity, 'title', locale) : null">
      <template v-if="one.opportunity" #ways>
        <OpenableLink class="way" :to="`/strategy/pipeline/${one.opportunity.id}?tab=money`">{{ word('toOpportunity') }}</OpenableLink>
      </template>
      <template #actions><PaperTake v-if="!draft" :paper="one" /></template>
      <Gripping form="step" stacked :beside-first="draft !== null" :wide="8" :rows="[210, 190]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('outcome')" :wide="12" :grips="grips"><PaperOutcome :shown="shown" /></Tile></template>
        <template #beside="{ grips }"><PaperWriting v-if="draft" :draft="draft" :busy="busy" :refusals="refusals" :out-of-date="one.out_of_date ? sentenceOf(one.out_of_date, locale) : null" :grips="grips" @write="write" @remove="leaveOut" @keep="keep" @drop="draft = null" /><PaperStanding v-else :paper="one" :is-newest="isNewest" :may-write="mayWrite && !draft" :grips="grips" @write="begin" @newest="toNewest" /></template>
        <Tile v-if="!draft" :title="t('strategy.chances.write.summary')" :wide="12"><p class="summary" :class="{ 'is-short': (shown.content.summary ?? '').length < 160 }"><bdi>{{ shown.content.summary }}</bdi></p></Tile>
      </Gripping>
      <PaperWriting v-if="draft" part="rest" :draft="draft" @write="write" @remove="leaveOut" />
      <PaperWays :shown="shown" />
      <PaperMoney :shown="shown" />
      <PaperWork :shown="shown" />
      <PaperVersions v-if="!draft" :paper="one" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.summary { margin: 0; max-width: 60ch; font-size: var(--type-3); line-height: var(--leading-body); white-space: pre-line; }
/* A summary of a line or two is the paper in one breath, and is written as large as that. */
.summary.is-short { font-size: var(--type-4); font-weight: var(--weight-word); line-height: var(--leading-head); }
</style>
