<script setup>
/*
 * One promise of a contract. What does it come to, when does it end, and who still has to do something? The promise leads, drawn as its kind has
 * it, over what was counted towards it; beside it on lime the second look it waits for, or what somebody could still ask for, and its days on one
 * line. Under it the words of the contract with the figures that were read out of them, then what followed, what was found beside it and what was
 * credited. Who read and verified it is folded; what ends it waits behind a button.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OnePeriod from '../../../components/enterprise/terms/OnePeriod.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PromiseDrawing from '../../../components/enterprise/terms/PromiseDrawing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import TermDays from '../../../components/enterprise/terms/TermDays.vue';
import ThePassage from '../../../components/enterprise/terms/ThePassage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import WhatItSaysInNumbers from '../../../components/enterprise/terms/WhatItSaysInNumbers.vue';
import { amidLine, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { amount, figure, inLine } from '../../../lib/enterprise/agreed.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useTermForm } from '../../../components/enterprise/terms/useTermForm.js';
import { drawingOf } from '../../../lib/enterprise/promises.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const { locale } = useI18n();
const { change, word, say } = useTermForm();
const { gistOf, linesOf } = useTermSays();
const { params } = useRoute();
const at = `/terms/${params.term}`;
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const number = (value) => figure(value, locale.value);
const names = (list) => formatList(list.map(({ title }) => say(title)), locale.value);
const isDraft = computed(() => one.value.state.value === 'draft');
const title = computed(() => (one.value.partner ? `${say(one.value.kind.title)}: ${one.value.partner}` : say(one.value.kind.title)));
const standing = computed(() => inLine([say(one.value.state.title), one.value.paper?.title], locale.value));
const facts = computed(() => [
    ['partner', word('with'), one.value.partner], ['service', word('service'), one.value.service], ['prices', word('prices'), one.value.prices === null ? null : number(one.value.prices)],
    ['how', word('readHow'), say(one.value.read_how.title)], ['by', word('readBy'), one.value.read_by], ['verified', word('verifiedBy'), one.value.verified_by ? inLine([one.value.verified_by, day(one.value.verified_at)], locale.value) : null],
]);
const beside = computed(() => one.value.beside.map((its) => ({
    key: its.key, its, name: say(its.said), to: its.link ?? undefined, state: say(its.kind.title), tone: 'warning',
    about: [say(its.could_ask), its.follows_from ? word('followsFrom', { title: its.follows_from.title }) : null, its.ask_until ? word('askUntil', { day: day(its.ask_until) }) : word('noDayToAsk')],
})));
const credits = computed(() => one.value.credits.map((its) => ({ key: its.id, its, name: its.number, about: [word('creditedOn', { on: day(its.on), for: day(its.for) }), its.is_of_the_books ? word('ofTheBooks') : null] })));

/* The promise: what comes in is violet, what goes out coral. The days that run now say how far it is. */
/* What is taken off for an early payment is said by the key of the days that are drawn. */
const gist = computed(() => gistOf(one.value));
const hue = computed(() => ({ they: 'violet', we: 'coral' }[one.value.owes?.value] ?? 'teal'));
const running = computed(() => one.value.reckoning?.periods?.[0] ?? null);
const older = computed(() => one.value.reckoning?.periods?.slice(1) ?? []);
const figures = computed(() => linesOf(one.value, one.value.fields).flatMap(({ raw }) => raw));

const dialog = useDialog(() => read.load());
const post = (what, body = {}) => api.post(`${at}/${what}`, body);
const edit = () => dialog.ask(() => change(one.value, (body) => api.put(at, body)), 'change');
/** The numbers that are not in the passage, or null where the words are gone and nobody can hold them against it. */
const unsaid = computed(() => one.value.not_in_passage);
const way = useApprovalsWay();
/** What stands beside the promise: a second person, a draft of one's own, or what could still be asked for. */
const waits = computed(() => {
    if (one.value.approval_id) return 'asked';
    if (isDraft.value) return 'draft';
    if (one.value.state.value === 'dropped') return 'dropped';

    return beside.value.length > 0 ? 'beside' : null;
});
const isReady = computed(() => one.value.lacks.length === 0 && unsaid.value !== null);
/** They come as they are kept, 50000, and are written as the rest of the page writes them. */
const numbers = computed(() => inOneLine((unsaid.value ?? []).map((number) => figure(number, locale.value)), locale.value));
const unsaidSaid = computed(() => (unsaid.value?.length > 0 ? word(isDraft.value ? 'notInPassage' : 'notInPassageNow', { numbers: numbers.value }) : null));
const ask = () => dialog.ask({ about: title.value, title: word('askTitle'), action: word('askDo'), body: word(unsaid.value?.length > 0 ? 'askMeansUnsaid' : 'askMeans', { numbers: numbers.value }), said: word('asked'), fields: [], send: () => post('ask', { version: one.value.version }) });
const drop = () => dialog.ask({ about: title.value, title: word('dropTitle'), action: word('drop'), body: word('dropMeans'), said: word('done'), fields: [], send: () => post('drop', { version: one.value.version }) });
const takeUp = () => dialog.ask({ about: title.value, title: word('takeUp'), action: word('takeUp'), body: word('takeUpMeans'), said: word('done'), fields: [], send: () => post('take-up') });
const end = () => dialog.ask({ about: title.value, title: word('endTitle'), action: word('end'), body: word('endMeans'), said: word('done'), danger: true, held: { last_day: one.value.last_day }, fields: [{ key: 'last_day', type: 'date', label: word('to'), required: true }], send: (body) => post('end', body) });
const lastEnd = computed(() => one.value.reckoning?.periods.find(({ to }) => to <= one.value.days.to)?.to ?? one.value.days.to);
const credit = () => dialog.ask({
    about: title.value, title: word('creditTitle'), action: word('creditDo'), body: word('creditMeans'), said: word('done'), held: { for: lastEnd.value, currency: one.value.body.currency },
    fields: [{ key: 'for', type: 'date', label: word('creditFor'), required: true }, { key: 'number', type: 'text', label: word('creditNumber'), required: true }, { key: 'on', type: 'date', label: word('creditOn'), required: true }, { key: 'amount', type: 'money', currency: 'currency', label: word('amountIn', { tax: say(one.value.credit_tax.title) }), required: true }],
    send: (body) => post('credits', { ...body, tax: one.value.credit_tax.value }),
});
const note = () => dialog.ask({
    about: title.value, title: word('creditTitle'), action: word('creditDo'), body: word('creditMeans'), said: word('done'), held: { for: lastEnd.value },
    fields: [{ key: 'note', type: 'choice', label: word('creditNote'), required: true, options: one.value.credit_notes.map((its) => ({ value: `${its.origin}|${its.key}`, label: inLine([its.number, day(its.on), amount(its.amount, its.currency, locale.value)], locale.value) })) }, { key: 'for', type: 'date', label: word('creditFor'), required: true }],
    send: (body) => { const [origin, key] = body.note.split('|'); return post('credits', { for: body.for, origin, key }); },
});
const takeBack = (its) => dialog.ask({ about: its.number, title: word('takeBackTitle'), action: word('takeBack'), body: word('takeBackMeans'), said: word('done'), fields: [], send: () => post(`credits/${its.id}/take-back`) });
const mayCredit = computed(() => one.value.may_keep && ['rebate', 'bonus', 'credit'].includes(one.value.kind.value) && !['draft', 'asked', 'dropped'].includes(one.value.state.value));
const hasCredits = computed(() => mayCredit.value || credits.value.length > 0);
</script>

<template>
  <EnterprisePage :title="one ? title : word('pages.agreement')" :whose="one ? title : null" :subtitle="one ? standing : null">
    <template v-if="one?.may_keep && (isDraft || one.state.value === 'verified')" #actions>
      <UiButton v-if="isDraft && isReady" @click="edit">{{ word('change') }}</UiButton>
      <DropMenu :label="calledBy(word('moreActs'), title)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <button v-if="isDraft" type="button" @click="drop">{{ word('drop') }}</button>
        <button v-else type="button" @click="end">{{ word('end') }}</button>
      </DropMenu>
    </template>

    <ResourceState :resource="read" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[290]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="8" :rows="waits ? [210, 200] : [290, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="one.owes ? say(one.owes.title) : word('promised')" :wide="12" :grips="grips">
            <div class="gist">
              <p v-if="gist.figure" class="gist__figure">{{ gist.figure }}</p>
              <p v-if="gist.says && !drawingOf(one, running)?.early" class="gist__says">{{ gist.says }}</p>
            </div>
            <PromiseDrawing class="gist__drawing" :term="one" :period="running" :hue="hue" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="waits === 'asked'" v-bind="onSignal(way !== null)" class="waits" :title="say(one.state.title)" :wide="12" :grips="grips">
            <p>{{ word('askMeans') }}</p>
            <p v-if="unsaidSaid">{{ unsaidSaid }}</p>
            <div class="acts"><ApprovalsLink act /></div>
          </Tile>
          <Tile v-else-if="waits === 'draft'" v-bind="onSignal(one.may_keep)" class="waits" :title="say(one.state.title)" :wide="12" :grips="grips">
            <p class="waits__first">{{ one.lacks.length > 0 ? word('lacks', { names: names(one.lacks) }) : unsaid === null ? word('numbersNotHeld') : word('draftMeans') }}</p>
            <p v-if="unsaid === null && one.lacks.length > 0">{{ word('numbersNotHeld') }}</p>
            <p v-if="unsaidSaid">{{ unsaidSaid }}</p>
            <div v-if="one.may_keep" class="acts"><UiButton v-if="isReady" variant="primary" @click="ask">{{ word('askDo') }}</UiButton><UiButton v-else variant="primary" @click="edit">{{ word('change') }}</UiButton></div>
          </Tile>
          <Tile v-else-if="waits === 'dropped'" class="waits" :title="say(one.state.title)" :wide="12" :grips="grips">
            <p>{{ word('dropMeans') }}</p>
            <div v-if="one.may_keep" class="acts"><UiButton variant="secondary" @click="takeUp">{{ word('takeUp') }}</UiButton></div>
          </Tile>
          <Tile v-else-if="waits === 'beside'" class="waits" hue="coral" :title="beside[0].state" :wide="12" :grips="grips">
            <p v-if="beside[0].its.worth" class="waits__worth"><ViewFigure :metric="beside[0].its.worth" /></p>
            <p class="waits__first">{{ say(beside[0].its.could_ask) }}</p>
            <p>{{ beside[0].its.ask_until ? word('askUntil', { day: day(beside[0].its.ask_until) }) : word('noDayToAsk') }}</p>
          </Tile>
          <Tile v-else :title="word('itsDays')" :wide="12" :grips="grips"><TermDays :term="one" /></Tile>
        </template>
        <Tile v-if="waits" :title="word('itsDays')" :wide="12"><TermDays :term="one" /></Tile>
      </Gripping>

      <!-- What is promised, what was worked out of it, and the papers that say it came: the papers stand beside what they answer. -->
      <div class="papers" :class="{ 'papers--answered': hasCredits && !one.reckoning, 'papers--reckoned': one.reckoning && hasCredits }">
      <div><Tile :title="word('passage')" :wide="12">
        <div class="side">
          <ThePassage :passage="one.passage" :paper="one.paper" :figures="figures" />
          <section>
            <h3>{{ word('inNumbers') }}</h3>
            <WhatItSaysInNumbers :term="one" :fields="one.fields" />
            <p v-if="unsaid === null && !isDraft" class="quiet">{{ word('numbersNotHeld') }}</p>
            <p v-else-if="unsaidSaid && !isDraft" class="quiet">{{ unsaidSaid }}</p>
            <p v-if="one.open.length > 0" class="quiet">{{ word('leftOpen', { names: names(one.open) }) }}</p>
          </section>
        </div>
      </Tile></div>
        <div v-if="one.reckoning">
          <Tile :title="word('reckoning')" :wide="12">
            <p class="quiet quiet--first">{{ word('reckoningMeans') }}</p>
            <NothingYet v-if="one.reckoning.why" :text="say(one.reckoning.why.title)" />
            <OnePeriod v-if="running" :period="running" :say="say" />
            <FoldedPart v-for="period in older" :key="period.from" :label="word('days', { from: day(period.from), to: day(period.to) })"><OnePeriod :period="period" :say="say" bare /></FoldedPart>
          </Tile>
        </div>
        <div v-if="hasCredits">
          <Tile :title="word('credits')" :wide="12">
            <template v-if="mayCredit" #acts><span class="two"><UiButton v-if="one.credit_notes.length > 0" size="sm" variant="secondary" @click="note">{{ word('fromBooks') }}</UiButton><UiButton size="sm" variant="secondary" @click="credit">{{ word('creditDo') }}</UiButton></span></template>
            <p class="quiet quiet--first">{{ word(credits.length > 0 ? 'creditsMean' : 'noCredits') }}</p>
            <RowList v-if="credits.length > 0" :rows="credits" bare>
              <template #aside="{ row }"><ViewFigure :metric="row.its.amount" /></template>
              <template #acts="{ row }"><UiButton v-if="mayCredit" size="sm" variant="ghost" :aria-label="calledBy(word('takeBack'), `${word('takeBack')}: ${row.name}`)" @click="takeBack(row.its)">{{ word('takeBack') }}</UiButton></template>
            </RowList>
          </Tile>
        </div>
      </div>
      <Tile v-if="beside.length > 0 || one.gaps.length > 0" class="under" :title="word('beside')" :wide="12">
        <p class="quiet quiet--first">{{ word('besideMeans') }}</p>
        <RowList v-if="beside.length > 0" :rows="beside" bare><template #aside="{ row }"><ViewFigure v-if="row.its.worth" :metric="row.its.worth" /></template></RowList>
        <ul v-if="one.gaps.length > 0" class="gaps"><li v-for="gap in one.gaps" :key="gap.key">{{ say(gap) }}</li></ul>
      </Tile>
      <FoldedPart class="under" :label="word('about')" :says="inOneLine([one.read_by ? `${word('readBy')} ${one.read_by}` : null, one.verified_by ? (one.read_by ? amidLine : String)(`${word('verifiedBy')} ${one.verified_by}`) : null], locale)"><FactsOf :facts="facts" /></FoldedPart>
      <p v-if="one.replaces || one.replaced_by" class="ways under"><OpenableLink v-if="one.replaces" :to="`/enterprise/agreements/${one.replaces}`">{{ word('older') }}</OpenableLink><OpenableLink v-if="one.replaced_by" :to="`/enterprise/agreements/${one.replaced_by}`">{{ word('newer') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.gist p { margin: 0; }
.gist__figure { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.gist .gist__says { margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.gist__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__first { margin-block: var(--space-2); font-size: var(--type-2); }
.waits .waits__worth { margin-block: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.two { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.under, .papers { margin-block-start: var(--space-4); }
.papers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4) var(--space-2); align-items: start; }
.papers > div { min-inline-size: 0; }
.papers--answered, .papers--reckoned { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); }
.papers--reckoned > :first-child { grid-column: 1 / -1; }
.side { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-5) var(--space-6); align-items: start; margin-block-start: var(--space-3); }
.side h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.quiet { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet--first { margin: 0 0 var(--space-4); }
.gaps { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); }
@media (max-width: 1080px) { .papers--answered, .papers--reckoned { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .gist__figure { font-size: var(--type-5); } }
</style>
