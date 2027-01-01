<script setup>
/*
 * What the contracts of a company promise. Which of it is gone next, and what does each say in figures? What holds is a stair from today on,
 * a step down on each day something ends, with that day over it; beside it on lime what waits for a second person, or a draft nobody was asked
 * about. Under it each promise by its figure, those with suppliers beside those on selling. What no longer holds is folded.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import BarField from '../../../components/frame/BarField.vue';
import DaysAway from '../../../components/legal/DaysAway.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HoldingStairs from '../../../components/enterprise/terms/HoldingStairs.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PromiseDrawing from '../../../components/enterprise/terms/PromiseDrawing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TermRows from '../../../components/enterprise/terms/TermRows.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { inLine } from '../../../lib/enterprise/agreed.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { drawingOf } from '../../../lib/enterprise/promises.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { today } from '../../../lib/legalRisk.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useTermForm } from '../../../components/enterprise/terms/useTermForm.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const { t, tn, locale } = useI18n();
const { word, say, named } = useTermForm();
const { gistOf } = useTermSays();
const route = useRoute();
const router = useRouter();
const api = useEnterpriseApi();
const day = (value) => (value ? formatDate(value, locale.value) : null);
const count = (n) => formatNumber(n, { locale: locale.value });
const chosen = computed(() => (route.query.paper ? Number(route.query.paper) : null));
const answer = useEnterpriseResource((ask) => ask('/terms', chosen.value ? { paper: chosen.value } : {}));
const meta = computed(() => answer.data.value?.meta ?? {});
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const pageOf = (id) => ({ path: `/enterprise/agreements/${id}`, query: entity.value });
const all = computed(() => answer.data.value?.data ?? []);
const of = (...states) => all.value.filter(({ state }) => states.includes(state.value));
const near = ref(null);

/* What nearly all of them share is said once, and by none of them again: the contract they stand in and the day they hold from. */
const isSame = (list, read) => list.length > 1 && list.every((one) => read(one) === read(list[0]));
const holds = computed(() => of('verified').sort((one, other) => (one.last_day ?? '9999').localeCompare(other.last_day ?? '9999') || one.of.localeCompare(other.of)));
const sharesPaper = computed(() => isSame(holds.value, ({ paper }) => paper?.id) && Boolean(holds.value[0].paper));
const sharesFrom = computed(() => isSame(holds.value, ({ from }) => from) && Boolean(holds.value[0].from));
const shared = computed(() => [sharesPaper.value ? word('allIn', { paper: `\u2068${holds.value[0].paper.title}\u2069` }) : null, sharesFrom.value ? word('allFrom', { from: day(holds.value[0].from) }) : null].filter(Boolean).join(' '));
const titled = (one) => (one.partner ? `${say(one.kind.title)}: ${one.partner}` : say(one.kind.title));
const lacking = (one) => (one.lacks.length > 0 ? word('lacks', { names: formatList(one.lacks.map(({ title }) => say(title)), locale.value) }) : null);
/** From when to when it would hold, or nothing where no day is said. */
const daysOf = (one) => (one.from ? (one.last_day ? word('days', { from: day(one.from), to: day(one.last_day) }) : word('since', { from: day(one.from) })) : null);
const rowOf = (one) => {
    const isHeld = one.state.value === 'verified';
    const since = one.from ? word('since', { from: day(one.from) }) : null;

    return {
        key: one.id, to: pageOf(one.id), name: titled(one), gist: gistOf(one), until: isHeld ? one.last_day : null, over: !isHeld,
        about: [
            inLine([isHeld && sharesPaper.value ? null : one.paper?.title, one.section], locale.value),
            isHeld ? (sharesFrom.value ? null : since) : one.last_day && one.from ? word('days', { from: day(one.from), to: day(one.last_day) }) : since, lacking(one),
        ].filter(Boolean),
        state: ['replaced', 'ended'].includes(one.state.value) ? say(one.state.title) : null, tone: 'neutral',
    };
};
const SIDES = ['supply', 'commerce'];
const WAYS = { supply: { path: '/enterprise/supply', view: 'supply.agreements', key: 'openSupply' }, commerce: { path: '/enterprise/commerce', view: 'commerce.agreements', key: 'openCommerce' } };
const wayOf = (side) => ({ path: WAYS[side].path, query: { view: WAYS[side].view, ...entity.value } });
const sides = computed(() => SIDES.map((key) => ({ key, rows: holds.value.filter((one) => one.of === key).map(rowOf) })).filter(({ rows }) => rows.length > 0));
const past = computed(() => [{ key: 'over', rows: of('replaced', 'ended').map(rowOf) }, { key: 'aside', rows: of('dropped').map(rowOf) }].filter(({ rows }) => rows.length > 0));

/* The stair: those that end first, and how many end after them. */
const MOST = 10;
const HUES = { supply: 'amber', commerce: 'violet' };
const stairs = computed(() => holds.value.slice(0, MOST).map((one) => ({ key: one.id, name: titled(one), hue: HUES[one.of], until: one.last_day })));
const later = computed(() => holds.value.length - stairs.value.length);
const first = computed(() => holds.value[0]?.last_day ?? null);
const endThen = computed(() => holds.value.filter(({ last_day: last }) => last === first.value).length);

/* What waits for somebody: a second person first, then a draft that lacks nothing, then one that does. */
const way = useApprovalsWay();
const asked = computed(() => of('asked'));
const drafts = computed(() => of('draft').sort((one, other) => one.lacks.length - other.lacks.length));
const waits = computed(() => asked.value[0] ?? drafts.value[0] ?? null);
const others = computed(() => [...asked.value, ...drafts.value].filter((one) => one !== waits.value));
const isAsked = computed(() => asked.value.length > 0);
const papers = computed(() => (meta.value.papers ?? []).map(({ id, title }) => ({ value: id, label: title })));

const opens = useOpenable();
/** Where a contract has to stand before it can be read. */
const ARCHIVE = '/legal/documents';

/** The contract that was chosen, sentence by sentence. All of its text is read where somebody asks for it, and that is written down. */
const paper = ref(null);
const readPaper = async () => { paper.value = (await api.get(`/terms/papers/${chosen.value}`)).data; };
watch(chosen, () => { [paper.value, looked.value] = [null, '']; });
const choose = async (id) => { await router.replace({ query: { ...route.query, paper: id || undefined } }); answer.load(); };

/** The sentences with the words that were typed. */
const looked = ref('');
const sentences = computed(() => (paper.value?.sentences ?? []).filter(({ words }) => words.toLowerCase().includes(looked.value.trim().toLowerCase())));
const placeOf = (one) => inLine([one.section, one.page ? word('page', { n: count(one.page) }) : null, one.line ? word('line', { n: count(one.line) }) : null], locale.value);

/* On a phone the act would take a row of its own over the first day. Where something holds it stands with what holds. */
const isPhone = useNarrow('row');
const isLower = computed(() => isPhone.value && holds.value.length > 0);
const dialog = useDialog(answer.load);
const read = () => dialog.ask({
    title: word('readTitle'), action: word('read'), body: word('readMeans'), said: null, held: { paper: chosen.value ?? (papers.value.length === 1 ? papers.value[0].value : null) }, fields: [{ key: 'paper', type: 'choice', label: word('contract'), options: papers.value, required: true }],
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
  <EnterprisePage :title="t('enterprise.terms.pages.agreements')" :purpose="word('subtitle')">
    <template v-if="meta.may_keep && papers.length > 0 && !isLower" #actions><UiButton :variant="waits ? 'secondary' : 'primary'" @click="read">{{ word('read') }}</UiButton></template>
    <BarField v-if="papers.length > 1" :label="word('contract')" for-id="which-contract"><UiSelect id="which-contract" :model-value="chosen ?? ''" :options="papers" :placeholder="word('everyContract')" @update:model-value="choose" /></BarField>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[430]" @retry="again" /></template>
      <!-- Whoever may not write one is told of what this reader sees and of nothing to be done; with no contract at hand the next step is the archive. -->
      <NothingYet v-if="all.length === 0" :text="word(meta.may_keep ? 'none' : 'noneForYou')" :means="meta.may_keep ? word(papers.length > 0 ? 'noneMeans' : 'noContract') : null">
        <UiButton v-if="meta.may_keep && papers.length > 0" variant="primary" @click="read">{{ word('read') }}</UiButton>
        <UiButton v-else-if="meta.may_keep && opens(ARCHIVE)" variant="primary" :to="opens(ARCHIVE)">{{ word('toArchive') }}</UiButton>
      </NothingYet>
      <template v-else>
        <Gripping v-if="holds.length > 0 || waits" form="step" stacked :wide="holds.length > 0 && waits ? 8 : 12" :rows="[250, 0]">
          <template #lead="{ grips }">
            <Tile v-if="holds.length > 0" rank="lead" :title="word('holds')" :wide="12" :grips="waits ? grips : {}">
              <div class="ends">
                <p class="ends__day"><template v-if="first">{{ day(first) }}</template><template v-else>{{ word('noneEnds') }}</template></p>
                <p v-if="first" class="ends__says"><DaysAway v-if="first > today()" :on="first" :soon="90" /><span>{{ tn('enterprise.terms.firstEnds', endThen, { n: count(endThen) }) }}</span></p>
              </div>
              <HoldingStairs v-model:near="near" :promises="stairs" />
              <p class="ends__key"><span v-for="{ key } in sides" :key="key" :class="`hue-${HUES[key]}`"><i aria-hidden="true" />{{ word(`sides.${key}`) }}</span><span v-if="later > 0">{{ tn('enterprise.terms.laterOnes', later, { n: count(later) }) }}</span></p>
            </Tile>
            <Tile v-else v-bind="onSignal(isAsked ? way !== null : meta.may_keep)" class="waits" :title="word('groups.drafts')" :wide="12">
              <p class="waits__name"><OpenableLink :to="pageOf(waits.id)"><bdi>{{ titled(waits) }}</bdi></OpenableLink></p>
              <p dir="auto">{{ inLine([waits.paper?.title, waits.section], locale) }}</p>
              <p v-if="daysOf(waits)">{{ daysOf(waits) }}</p>
              <p>{{ isAsked ? say(waits.state.title) : lacking(waits) ?? word('draftMeans') }}</p>
              <div class="acts"><ApprovalsLink v-if="isAsked" act /><UiButton v-else variant="primary" :to="pageOf(waits.id)">{{ word('openDraft') }}</UiButton></div>
              <p class="waits__foot">{{ word('draftsMean') }}</p>
            </Tile>
          </template>
          <template v-if="holds.length > 0 && waits" #beside="{ grips }">
            <Tile v-bind="onSignal(isAsked ? way !== null : meta.may_keep)" class="waits" :title="word('groups.drafts')" :wide="12" :grips="grips">
              <p v-if="gistOf(waits).figure && drawingOf(waits)?.form !== 'steps'" class="waits__gist">{{ gistOf(waits).figure }}</p>
              <p class="waits__name"><OpenableLink :to="pageOf(waits.id)"><bdi>{{ titled(waits) }}</bdi></OpenableLink></p>
              <p dir="auto">{{ inLine([waits.paper?.title, waits.section], locale) }}</p>
              <p v-if="daysOf(waits)">{{ daysOf(waits) }}</p>
              <PromiseDrawing class="waits__drawing" :term="waits" inked />
              <p class="waits__why">{{ isAsked ? say(waits.state.title) : lacking(waits) ?? word('draftMeans') }}</p>
              <div class="acts"><ApprovalsLink v-if="isAsked" act /><UiButton v-else variant="primary" :to="pageOf(waits.id)">{{ word('openDraft') }}</UiButton></div>
              <p class="waits__foot">{{ inOneLine([word('draftsMean')], locale) }}<template v-if="others.length > 0">{{ ' ' }}{{ word('andMore', { n: count(others.length) }) }}</template></p>
            </Tile>
          </template>
        </Gripping>

        <Tile v-if="others.length > 0" class="under" :title="word('groups.drafts')" :wide="12"><TermRows :rows="others.map((one) => ({ ...rowOf(one), state: one.state.value === 'asked' ? say(one.state.title) : null, tone: 'warning' }))" /></Tile>

        <section v-if="holds.length > 0" class="under">
          <header class="held"><h2>{{ word('groups.hold') }}</h2><UiButton v-if="isLower && meta.may_keep && papers.length > 0" size="sm" variant="secondary" @click="read">{{ word('read') }}</UiButton><p v-if="shared">{{ shared }}</p></header>
          <Tile v-for="side in sides" :key="side.key" class="side" :title="word(`sides.${side.key}`)" :level="3" :wide="12">
            <template #acts><OpenableLink :to="wayOf(side.key)">{{ word(WAYS[side.key].key) }}</OpenableLink></template>
            <TermRows v-model:near="near" :rows="side.rows" />
          </Tile>
        </section>
        <FoldedPart v-for="group in past" :key="group.key" class="under" :label="word(`groups.${group.key}`)" :says="formatList(group.rows.map(({ name }) => `\u2068${name}\u2069`), locale)"><TermRows :rows="group.rows" /></FoldedPart>
      </template>

      <AlertBanner v-if="paper?.why_not" class="under" tone="info" :body="paper.why_not.said" />
      <Tile v-if="chosen && meta.may_keep && !paper?.why_not" class="under" :title="word('sentences')" :wide="12">
        <div v-if="paper === null" class="closed"><p>{{ word('sentencesMean') }}</p><UiButton size="sm" variant="secondary" @click="readPaper">{{ word('showText') }}</UiButton></div>
        <template v-else>
          <div class="closed"><p>{{ word('readSentences', { n: count(sentences.length) }) }}</p><UiInput v-if="paper.sentences.length > 8" v-model="looked" type="search" :aria-label="word('lookThrough')" :placeholder="word('lookThrough')" /></div>
          <p v-if="sentences.length === 0" class="closed">{{ word('noSentence') }}</p>
          <ol class="sentences">
            <li v-for="sentence in sentences" :key="sentence.at"><span class="sentences__at">{{ placeOf(sentence) }}</span><p dir="auto">{{ sentence.words }}</p><UiButton size="sm" variant="ghost" @click="write(sentence)">{{ word('makeOne') }}</UiButton></li>
          </ol>
        </template>
      </Tile>
      <p v-if="holds.length === 0" class="ways under"><OpenableLink v-for="side in SIDES" :key="side" :to="wayOf(side)">{{ word(WAYS[side].key) }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.ends { margin-block: var(--space-2) var(--space-5); }
.ends p { margin: 0; }
.ends__day { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.ends .ends__says { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.ends__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-2); }
.ends__key i { display: inline-block; inline-size: 10px; block-size: 10px; margin-inline-end: var(--space-2); background: var(--hue); border-radius: var(--corner-mark); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__gist { margin-block: var(--space-3) var(--space-1); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.waits .waits__name { margin-block: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__why { margin-block-start: var(--space-3); font-size: var(--type-2); }
.waits__drawing { --promise: 240px; margin-block-start: var(--space-4); }
.waits .waits__foot { margin-block-start: var(--space-3); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-5); }
.held { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin-block-end: var(--space-3); }
.held h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.held p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.side + .side { margin-block-start: var(--space-3); }
.closed { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); margin: var(--space-2) 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.closed p { margin: 0; }
.sentences { margin: 0; padding: 0; list-style: none; }
.sentences li { display: grid; grid-template-columns: 8rem minmax(0, 1fr) auto; align-items: start; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.sentences p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.sentences__at { font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
@media (max-width: 640px) {
    .ends__day { font-size: var(--type-5); }
    .sentences li { grid-template-columns: minmax(0, 1fr) auto; align-items: center; }
    .sentences p { grid-column: 1 / -1; grid-row: 2; }
}
</style>
