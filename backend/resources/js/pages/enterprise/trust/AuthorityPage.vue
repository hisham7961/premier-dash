<script setup>
/*
 * Whose figures count for each kind of data. All of them stand as threads to their sources, the one that wants a look beside them with what counts for
 * it, how that choice stands and the step to another. What a change would do, and what was decided before, opens under the pair for the kind that
 * is chosen. What is expected of the data is a part of its own.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import BeforeAfter from '../../../components/enterprise/trust/BeforeAfter.vue';
import ChosenFact from '../../../components/enterprise/trust/ChosenFact.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Threads from '../../../components/marks/Threads.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { named } from '../../../lib/enterprise/named.js';
import { glide } from '../../../lib/motion.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const route = useRoute();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/trust/authorities'));
const expected = useEnterpriseResource((ask) => ask('/trust/targets'));
const facts = computed(() => answer.data.value?.data ?? []);
const mayPropose = computed(() => facts.value.some(({ may_propose: may }) => may));

const who = (origins) => origins.map(({ title }) => named(say(title))).join(locale.value === 'ar' ? '، ' : ', ') || word('nobody');
const days = ({ from, to }) => (to && !from ? word('untilOn', { to: day(to) }) : to ? word('fromTo', { from: day(from), to: day(to) }) : from ? word('fromOn', { from: day(from) }) : null);
const TONES = { stands: 'positive', proposed: 'warning', refused: 'neutral' };
const lookOf = (fact, value) => (!(fact.now?.origins ?? []).some((one) => one.value === value) ? 'open' : fact.now.is_approved ? 'firm' : 'usual');
/** Every kind of data with what could count for it, and in words what does. */
const rows = computed(() => facts.value.map((fact) => ({
    key: fact.fact, name: say(fact.title),
    ends: [...new Set([...(fact.now?.origins ?? []), ...fact.choices].map(({ value }) => value))].map((key) => ({ key, look: lookOf(fact, key) })),
    says: fact.is_told ? inOneLine([fact.now ? who(fact.now.origins) : word('nobody'), fact.now?.is_approved ? days(fact.now) : null], locale.value) : word('notTold'),
})));
const ends = computed(() => [...new Map(facts.value.flatMap(({ now, choices }) => [...(now?.origins ?? []), ...choices]).map(({ value, title }) => [value, { key: value, name: say(title) }])).values()]);
const looks = computed(() => ['firm', 'usual', 'open'].filter((look) => rows.value.some((row) => row.ends.some((one) => one.look === look))));
const LOOKS = { firm: 'byChoice', usual: 'byUsual', open: 'couldCount' };
const told = computed(() => facts.value.filter(({ is_told: it }) => it).length);
const approved = computed(() => facts.value.filter((one) => one.now?.is_approved).length);
const n = (value) => formatNumber(value, { locale: locale.value });

/** The one to look at first: a change that waits, then a kind that several could count for and nobody approved who does, then whatever nobody approved. */
const first = computed(() => {
    const open = facts.value.filter((one) => one.is_told && !one.now?.is_approved);

    return facts.value.find(({ history }) => history.some(({ state }) => state === 'proposed')) ?? open.find(({ now, choices }) => choices.length > (now?.origins.length ?? 0)) ?? open.find(({ choices }) => choices.length > 1) ?? open[0] ?? facts.value[0] ?? null;
});
/** The piece of who is believed is there, and tells what is expected beside it. */
const isDrawn = computed(() => fact.value !== null && ends.value.length > 0);
const mayExpect = computed(() => mayPropose.value && Boolean(expected.data.value?.meta?.datasets?.length));
const opens = useOpenable();
const connects = computed(() => opens({ path: '/enterprise/integrations/catalogue', query: entityOf(route) }));
const picked = ref(null);
const chosen = computed({ get: () => (facts.value.some(({ fact }) => fact === picked.value) ? picked.value : first.value?.fact ?? null), set: (key) => { picked.value = key; nextTick(showBeside); } });
/** On a hand the piece of the chosen one lies under all of them: a press leads to it. */
const beside = ref(null);
function showBeside() {
    if (globalThis.matchMedia?.('(max-width: 640px)').matches) beside.value?.$el?.scrollIntoView?.({ block: 'start', behavior: glide() });
}
const fact = computed(() => facts.value.find((one) => one.fact === chosen.value) ?? null);
const earlier = (fact) => fact.history.map((one) => ({
    key: one.id, one, name: one.is_usual ? word('theUsual') : who(one.origins), about: [days(one), one.proposed_by ? word('proposedBy', { name: one.proposed_by }) : null, one.decided_by ? word('decidedBy', { name: one.decided_by }) : null],
    quote: one.because, state: say(one.state_title), tone: TONES[one.state] ?? 'neutral',
}));
const targets = computed(() => (expected.data.value?.data ?? []).map((one) => ({
    key: one.id, name: say(one.title), quote: one.because, state: say(one.state_title), tone: TONES[one.state] ?? 'neutral',
    about: [one.whole_from ? word('wholeLine', { day: day(one.whole_from), percent: Number(one.whole_percent ?? 100) }) : null, one.fresh_minutes ? tn('enterprise.trust.freshLine', one.fresh_minutes) : null, one.tolerance_percent !== null ? word('toleranceLine', { percent: Number(one.tolerance_percent) }) : null, one.decided_by ? word('decidedBy', { name: one.decided_by }) : null],
})));

/** What is about to be asked for, with what it would change. */
const looked = ref(null);
const dialog = useDialog(() => { looked.value = null; answer.load(); expected.load(); });
const change = (fact) => dialog.ask({
    title: word('changeTitle'), about: say(fact.title), action: word('showChange'), said: null, body: word('changeMeans'), after: () => {},
    held: { origins: (fact.now?.origins ?? []).map(({ value }) => value) },
    fields: [
        { key: 'origins', type: 'several', label: word('sources'), wide: true, options: fact.choices.map(({ value, title }) => ({ value, label: say(title) })) },
        { key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), hint: word('toHint') },
        { key: 'month', type: 'text', label: word('month'), hint: word('monthHint'), placeholder: '2026-05' },
    ],
    send: async (typed) => {
        const asked = { origins: [], ...typed, fact: fact.fact };
        const { data } = await api.post('/trust/authorities/preview', asked);
        looked.value = { asked, compared: data };
    },
});
const propose = () => dialog.ask({
    title: word('askTitle'), about: say(facts.value.find((one) => one.fact === looked.value.asked.fact).title), action: word('askApproval'), body: word('askMeans'), said: word('asked'),
    fields: [{ key: 'because', type: 'long', label: word('because'), required: true, wide: true }], send: (body) => api.post('/trust/authorities', { ...looked.value.asked, ...body }),
});
const expect = () => dialog.ask({
    title: word('expect'), action: word('askApproval'), body: word('askMeans'), said: word('asked'),
    fields: [
        { key: 'dataset', type: 'choice', label: word('dataset'), required: true, options: (expected.data.value?.meta?.datasets ?? []).map(({ value, title }) => ({ value, label: say(title) })) }, { key: 'whole_from', type: 'date', label: word('wholeFrom') },
        { key: 'whole_percent', type: 'number', label: word('wholePercent'), when: ({ whole_from: from }) => Boolean(from) }, { key: 'fresh_minutes', type: 'number', label: word('freshMinutes') }, { key: 'tolerance_percent', type: 'number', label: word('tolerance') },
        { key: 'because', type: 'long', label: word('because'), required: true, wide: true },
    ],
    send: (body) => api.post('/trust/targets', body),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.trust.pages.authority')" :subtitle="word('authoritySays')">
    <ResourceState :resource="answer" :rows="7">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="lead" :rows="[560]" @retry="again" /></template>
      <NothingYet v-if="facts.length > 0 && ends.length === 0" :text="word('noneTold')" :means="word('noneToldMeans')" shape="links"><UiButton v-if="connects" variant="secondary" :to="connects">{{ word('connectOne') }}</UiButton></NothingYet>
      <Gripping v-else-if="fact" form="step" stacked :wide="8" :rows="[300]">
        <template #lead="{ grips }">
          <Tile rank="lead" class="made" :title="word('facts')" :wide="12" :grips="grips">
            <dl class="sums">
              <div class="is-first"><dt>{{ word('toldFacts') }}</dt><dd><FigureText :value="told" kind="count" /> <span class="sums__of">{{ isolateFigures(word('ofAll', { n: n(facts.length) })) }}</span></dd></div>
              <div><dt>{{ word('approvedFacts') }}</dt><dd><FigureText v-if="approved > 0" :value="approved" kind="count" /><span v-else class="sums__of">{{ word('noneApproved') }}</span></dd></div>
            </dl>
            <ul class="key"><li v-for="look in looks" :key="look"><i :class="`is-${look}`" aria-hidden="true" />{{ word(LOOKS[look]) }}</li></ul>
            <Threads v-model="chosen" :rows="rows" :ends="ends" :label="word('factsFact')" />
          </Tile>
        </template>
        <template #beside="{ grips }"><ChosenFact ref="beside" :fact="fact" :days-of="days" :grips="grips" @change="change" /></template>
        <Tile :title="word('targets')" :wide="12">
          <p v-if="targets.length > 0" class="expected__n"><FigureText :value="targets.length" kind="count" /></p>
          <p class="expected">{{ word(expected.data.value && targets.length === 0 ? 'noTargets' : 'targetsSay') }}</p>
          <div v-if="mayExpect" class="acts"><UiButton size="sm" variant="secondary" @click="expect">{{ word('expect') }}</UiButton></div>
        </Tile>
      </Gripping>
      <Tile v-if="looked && looked.asked.fact === chosen" :title="word('wouldChange')" :period="word('inMonth', { month: looked.compared.month })" :wide="12" role="status">
        <BeforeAfter :compared="looked.compared" />
        <div class="acts"><UiButton size="sm" @click="propose">{{ word('askApproval') }}</UiButton><UiButton size="sm" variant="ghost" @click="looked = null">{{ word('drop') }}</UiButton></div>
      </Tile>
      <Register v-if="fact?.history.length > 0" :label="word('earlierOf', { fact: say(fact.title) })" :noun="word('earlierOf', { fact: say(fact.title) })" :held="fact.history.length" opening="line">
        <RowList :rows="earlier(fact)"><template #within="{ row: past }"><BeforeAfter v-if="past.one.state === 'proposed' && past.one.compared.rows.length > 0" :compared="past.one.compared" /></template></RowList>
      </Register>
    </ResourceState>
    <!-- What is expected of the data is asked for by itself, and stands where who is believed does not come. -->
    <Register v-if="targets.length > 0 || !expected.data.value || !isDrawn" :label="word('targets')" :noun="word('targets')" :held="targets.length > 0 ? targets.length : null" opening="line">
      <ResourceState :resource="expected" :rows="2"><StateBlock v-if="targets.length === 0" state="empty" depth="line" :body="word('noTargets')" :retryable="false" /><RowList v-else :rows="targets" /></ResourceState>
      <template v-if="mayExpect && !isDrawn" #acts><UiButton size="sm" variant="secondary" @click="expect">{{ word('expect') }}</UiButton></template>
    </Register>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.sums { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; }
.sums dt { font-size: var(--type-1); color: var(--text-2); }
.sums dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.sums .sums__of { font-size: var(--type-2); font-weight: var(--weight-text); }
.sums .is-first dd { font-size: var(--type-6); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 22px; block-size: 0; border-block-start: 2px solid var(--teal); }
.key .is-firm { border-block-start-width: 4px; }
.key .is-open { border-block-start: 2px dashed var(--text-3); }
.expected { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.expected__n { margin: var(--space-3) 0 0; font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
@media (max-width: 640px) { .key { display: none; } .sums { margin-block-end: var(--space-5); } }
</style>
