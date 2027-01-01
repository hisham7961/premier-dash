<script setup>
/*
 * One plan for the day something is gone. What do we do now, who does it, and does it work? It is read in a fright: how soon work goes on, then the
 * first three steps large, each planted on the time there is, hatched as long as nobody tried it. Beside it on lime what the plan wants next, or how
 * the last trial went, and who has to be called. A version that does not hold yet shows only what it would change; the trials stand against the
 * time that was promised; what was before is folded; what hands the plan over or ends it waits behind a word.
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
import PageComing from '../../../components/layout/PageComing.vue';
import PapersOf from '../../../components/enterprise/keep/PapersOf.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Tile from '../../../components/layout/Tile.vue';
import TrialsOf from '../../../components/enterprise/keep/TrialsOf.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import VersionAgainst from '../../../components/enterprise/keep/VersionAgainst.vue';
import WhatIsDone from '../../../components/enterprise/keep/WhatIsDone.vue';
import { asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { named } from '../../../lib/enterprise/named.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useApprovalForm } from '../../../components/enterprise/keep/useApprovalForm.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { usePlanForm } from '../../../components/enterprise/keep/usePlanForm.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const { span, spanOf } = useSpans();
const api = useEnterpriseApi();
const at = `/continuity/plans/${useRoute().params.plan}`;
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const standing = (which) => one.value.versions.find((its) => its.standing === which) ?? null;
const now = computed(() => standing('in_force'));
const draft = computed(() => standing('draft'));
const waiting = computed(() => standing('waiting'));
/** What does not hold yet: it leads where nothing holds, and otherwise says what it would change. */
const coming = computed(() => waiting.value ?? draft.value);
const shown = computed(() => now.value ?? coming.value);
const mayKeep = computed(() => one.value.may_keep === true && !one.value.is_over);
const mayTry = computed(() => mayKeep.value && one.value.versions.some(({ from }) => from !== null));

const others = computed(() => one.value.versions.filter((its) => ![shown.value, coming.value].includes(its)).map((its) => ({
    key: its.id, name: word('version', { n: its.version }), quote: its.because, state: say(its.standing_title), tone: { to_come: 'info', refused: 'danger' }[its.standing] ?? 'neutral',
    about: [its.from ? word('span', { from: day(its.from), to: its.to ? day(its.to) : word('openEnd') }) : null, its.written_by ? word('writtenBy', { name: its.written_by }) : null, its.decided_by ? word('decidedBy', { name: its.decided_by }) : null],
})));
/** Where nothing holds, what is known of the version that is read: who wrote it, from when it is meant to hold and why. */
const ofComing = computed(() => (shown.value ? [['author', word('author'), shown.value.written_by], ['from', word('from'), day(shown.value.from)], ['written', word('whyWritten'), wants.value?.key === 'draft' ? null : shown.value.because]] : []));
const facts = computed(() => [
    ['owner', word('owner'), one.value.owner],
    ...(now.value ? [['since', word('since'), day(now.value.from)], ['review', word('reviewOn'), day(now.value.review_on)], ['by', word('approvedBy'), now.value.decided_by], ['written', word('whyWritten'), now.value.because]] : ofComing.value),
    ['tried', word('trials'), one.value.exercises.length === 0 && !now.value ? word('neverTried') : null],
]);

/** Whoever has something to do, with the steps that are theirs. */
const called = computed(() => {
    const all = new Map();
    (shown.value?.steps ?? []).forEach(({ who }, index) => { if (who) all.set(who, [...(all.get(who) ?? []), formatNumber(index + 1, { locale: locale.value })]); });

    return [...all].map(([who, steps]) => ({ who, steps: word(steps.length === 1 ? 'theStep' : 'theSteps', { n: inOneLine(steps, locale.value) }) }));
});

/* What the plan wants next. A step that waits for somebody comes before the day to look again, and that before a trial. */
const way = useApprovalsWay();
const last = computed(() => one.value.exercises[0] ?? null);
const undecided = computed(() => one.value.exercises.find((its) => its.may_decide) ?? null);
const HUES = { held: 'teal', partly: 'amber', not_held: 'coral' };
const wants = computed(() => {
    if (one.value.is_over) return null;
    if (waiting.value) return { key: 'waiting', title: say(waiting.value.standing_title), look: onSignal(way.value !== null) };
    if (undecided.value) return { key: 'decide', title: say(undecided.value.outcome_title), look: onSignal(true) };
    if (one.value.is_due) return { key: 'due', title: day(now.value?.review_on ?? one.value.review_on) ?? word('reviewOn'), look: onSignal(mayKeep.value) };
    if (draft.value) return { key: 'draft', title: word('draftOf', { n: draft.value.version }), look: onSignal(mayKeep.value) };
    if (now.value && !one.value.is_tried) return { key: 'try', title: say(one.value.state_title), look: onSignal(mayTry.value) };

    return last.value ? { key: 'last', title: say(last.value.outcome_title), look: { hue: HUES[last.value.outcome] ?? 'sky' } } : null;
});

/** What else is so, where something else comes first: each of them says its own sentence. */
const alsoSo = computed(() => [one.value.is_due && wants.value?.key !== 'due' ? word('dueMeans') : null, now.value && !one.value.is_tried && wants.value?.key !== 'try' ? word('neverTriedMeans') : null].filter(Boolean));

const dialog = useDialog(() => read.load());
const { write, choices, people } = usePlanForm(dialog);
const askFor = useApprovalForm(dialog);
const ask = () => askFor(draft.value, one.value.today, (body) => api.post(`${at}/approval`, body), inOneLine([one.value.name, word('version', { n: draft.value.version })], locale.value));
const renew = () => write(one.value, now.value, false);
const rewrite = () => write(one.value, draft.value, true);
const tried = () => dialog.ask(async () => {
    const { papers } = await choices();

    return {
        about: one.value.name, title: word('trialTitle'), action: word('trialDo'), body: word('trialMeans'), size: 'lg', held: { on_day: one.value.today },
        fields: [
            { key: 'kind', type: 'choice', label: word('trialKind'), required: true, options: ['tabletop', 'partly', 'whole', 'for_real'].map((value) => ({ value, label: word(`trialKinds.${value}`) })) }, { key: 'on_day', type: 'date', label: word('trialDay'), required: true },
            { key: 'played', type: 'long', label: word('played'), required: true, wide: true }, { key: 'found', type: 'long', label: word('foundOut'), required: true, wide: true },
            { key: 'outcome', type: 'choice', label: word('outcome'), required: true, options: ['held', 'partly', 'not_held'].map((value) => ({ value, label: word(`outcomes.${value}`) })) },
            { key: 'took_minutes', type: 'number', label: word('took'), hint: word('tookHint'), reads: spanOf, when: ({ kind }) => Boolean(kind) && kind !== 'tabletop' },
            { key: 'follows', type: 'long', label: word('follows'), wide: true, rest: true },
            ...(papers.length > 0 ? [{ key: 'papers', type: 'several', label: word('papers'), wide: true, rest: true, options: papers.map(({ id, title }) => ({ value: id, label: title })) }] : []),
        ],
        send: (body) => api.post(`${at}/exercises`, body),
    };
});
const decide = (its) => dialog.ask({
    about: inOneLine([say(its.kind_title), day(its.on_day)], locale.value), note: its.follows ? word('followsLine', { text: its.follows }) : word('foundLine', { text: its.found }), title: word('decideTitle'), action: word('decideDo'), body: word('decideMeans'),
    fields: [{ key: 'decision', type: 'long', label: word('decision'), required: true, wide: true }], send: (body) => api.post(`/continuity/exercises/${its.id}/decision`, body),
});
const handTo = () => dialog.ask(async () => ({ about: one.value.name, note: word('ownerHint'), title: word('handTitle'), action: word('handDo'), held: { owner_id: one.value.owner_id }, fields: [{ key: 'owner_id', type: 'choice', label: word('owner'), required: true, options: people((await choices()).people) }], send: (body) => api.put(`${at}/owner`, body) }));
const end = () => dialog.ask({ about: one.value.name, title: word('endTitle'), action: word('endDo'), body: word('endMeans'), danger: true, fields: [{ key: 'why', type: 'text', label: word('why'), required: true, wide: true }], send: (body) => api.post(`${at}/end`, body) });
/** What can be done besides what it wants. On a phone it stands with the other acts on the row of the way back, so that the plan is what is read first. */
const isPhone = useNarrow('row');
const besides = computed(() => [mayTry.value && wants.value?.key !== 'try' && { key: 'trialDo', act: tried }, !coming.value && wants.value?.key !== 'due' && { key: 'newVersion', act: renew }].filter(Boolean));
</script>

<template>
  <EnterprisePage :title="one ? one.name : word('pages.plan')" :whose="one ? one.name : null" :subtitle="one ? word('forWhat', { what: named(say(one.for)) }) : null">
    <template v-if="one && mayKeep" #actions>
      <template v-if="!isPhone"><UiButton v-for="act in besides" :key="act.key" @click="act.act">{{ word(act.key) }}</UiButton></template>
      <DropMenu :label="calledBy(word('moreActs'), one.name)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <template v-if="isPhone"><button v-for="act in besides" :key="act.key" type="button" @click="act.act">{{ word(act.key) }}</button></template>
        <button type="button" @click="handTo">{{ word('handDo') }}</button>
        <button type="button" @click="end">{{ word('endDo') }}</button>
      </DropMenu>
    </template>

    <ResourceState :resource="read" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[470]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="wants || called.length > 0 || one.is_over ? 8 : 12" :rows="[250, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="now ? word('holds', { n: now.version }) : waiting ? word('notYet', { n: waiting.version }) : draft ? word('draftOf', { n: draft.version }) : word('noneHolds')" :wide="12" :grips="grips">
            <WhatIsDone v-if="shown" class="lead" :version="shown" :is-tried="now !== null && one.is_tried" />
            <p v-else class="none">{{ one.is_over ? word('endMeans') : word('draftSays') }}</p>
          </Tile>
        </template>
        <template v-if="wants || one.is_over || called.length > 0" #beside="{ grips }">
          <Tile v-if="one.is_over" class="waits" :title="say(one.state_title)" :wide="12" :grips="grips"><p class="waits__first">{{ word('planOver', { name: one.ended_by ?? word('somebody'), why: one.ended_why }) }}</p></Tile>
          <Tile v-else-if="wants" v-bind="wants.look" class="waits" :title="wants.title" :wide="12" :grips="grips">
            <template v-if="wants.key === 'waiting'"><p class="waits__first">{{ now ? word('versionWaits', { n: waiting.version }) : word('askMeans') }}</p><div class="acts"><ApprovalsLink act /></div></template>
            <template v-else-if="wants.key === 'decide'"><p class="waits__first">{{ word('toDecide') }}</p><p>{{ undecided.follows ? word('followsLine', { text: undecided.follows }) : word('foundLine', { text: undecided.found }) }}</p><div class="acts"><UiButton variant="primary" @click="decide(undecided)">{{ word('decideDo') }}</UiButton></div></template>
            <template v-else-if="wants.key === 'due'"><p class="waits__first">{{ word('dueMeans') }}</p><div v-if="mayKeep" class="acts"><UiButton v-if="draft" variant="primary" @click="ask">{{ word('askDo') }}</UiButton><UiButton v-else variant="primary" @click="renew">{{ word('newVersion') }}</UiButton></div></template>
            <template v-else-if="wants.key === 'draft'"><p class="waits__first">{{ word('draftSays') }}</p><p>{{ word('becauseLine', { text: draft.because }) }}</p><div v-if="mayKeep" class="acts"><UiButton variant="primary" @click="ask">{{ word('askDo') }}</UiButton><UiButton v-if="!now" variant="ghost" @click="rewrite">{{ word('changeDraft') }}</UiButton></div></template>
            <template v-else-if="wants.key === 'try'"><p class="waits__first">{{ word('neverTriedMeans') }}</p><div v-if="mayTry" class="acts"><UiButton variant="primary" @click="tried">{{ word('trialDo') }}</UiButton></div></template>
            <template v-else><p v-if="last.took_minutes" class="waits__figure">{{ span(last.took_minutes) }}</p><p class="waits__first">{{ inOneLine([say(last.kind_title), day(last.on_day)], locale) }}</p><p>{{ word('foundLine', { text: last.found }) }}</p></template>
            <p v-for="line in alsoSo" :key="line">{{ line }}</p>
          </Tile>
          <Tile v-else :title="word('whoIsCalled')" :wide="12" :grips="grips"><ul class="called"><li v-for="its in called" :key="its.who"><bdi>{{ its.who }}</bdi><span>{{ its.steps }}</span></li></ul></Tile>
        </template>
        <Tile v-if="(wants || one.is_over) && called.length > 0" :title="word('whoIsCalled')" :wide="12"><ul class="called"><li v-for="its in called" :key="its.who"><bdi>{{ its.who }}</bdi><span>{{ its.steps }}</span></li></ul></Tile>
      </Gripping>

      <Tile v-if="coming && now" class="under" :title="word('whatChanges')" :period="word('version', { n: coming.version })" :wide="12">
        <template v-if="draft && mayKeep" #acts><UiButton size="sm" variant="secondary" @click="rewrite">{{ word('changeDraft') }}</UiButton><UiButton v-if="wants?.key !== 'draft' && !(wants?.key === 'due')" size="sm" variant="secondary" @click="ask">{{ word('askDo') }}</UiButton></template>
        <p v-if="wants?.key !== 'draft'" class="quiet">{{ word('becauseLine', { text: coming.because }) }}<template v-if="coming.written_by"><br>{{ word('writtenBy', { name: asWritten(coming.written_by) }) }}</template></p>
        <VersionAgainst :version="coming" :now="now" />
      </Tile>
      <Tile v-if="one.exercises.length > 0" class="under" :title="word('trials')" :wide="12"><TrialsOf :trials="one.exercises" :versions="one.versions" @decide="decide" /></Tile>
      <Tile class="under" :title="word('whatHolds')" :wide="12">
        <div class="about">
          <div v-if="shown && (shown.says || shown.papers.length > 0)">
            <p v-if="shown.says" class="says" dir="auto">{{ shown.says }}</p>
            <PapersOf v-if="shown.papers.length > 0" class="papers" :papers="shown.papers" />
          </div>
          <FactsOf :facts="facts" />
        </div>
      </Tile>
      <FoldedPart v-if="others.length > 0" class="under" :label="word('otherVersions')"><RowList :rows="others" bare /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.lead { margin-block-start: var(--space-4); }
.none { margin: var(--space-3) 0 0; font-size: var(--type-4); line-height: var(--leading-body); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__first { margin-block: var(--space-3) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__figure { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.called { display: grid; gap: var(--space-3); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.called li { display: grid; }
.called bdi { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.called span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.under { margin-block-start: var(--space-4); }
.quiet { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.about { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-5) var(--space-6); align-items: start; margin-block-start: var(--space-2); }
.says { max-inline-size: 72ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-wrap; }
.papers { margin-block-start: var(--space-3); }
</style>
