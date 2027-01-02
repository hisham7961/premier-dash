<script setup>
/*
 * Where a decision stands and what can be done with it now. What was chosen and why leads on black, or while nothing is chosen why it matters,
 * with what was measured where the days are over and the way it has come. Beside it stands what waits: what changed under it, what still lacks
 * before it can be sent for approval, and the acts; under that who holds it and by when.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import GravityMark from '../office/GravityMark.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import StageBar from '../StageBar.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { amountOf, isSettled, isUnderWay, LIFE, mayBeWritten, optionName, placeInLife, titleOf } from '../../../lib/strategy/board.js';
import { formatDate } from '../../../lib/format.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    mayPrepare: { type: Boolean, default: false },
    /** What `useBoardForms` gave. */
    forms: { type: Object, required: true },
});
const emit = defineEmits(['done', 'ask']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.decision.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const place = computed(() => placeInLife(props.one));
const steps = computed(() => LIFE.map((key) => ({ key, label: t(`strategy.board.life.${key}`) })));
const sits = computed(() => props.one.sessions.some(isUnderWay));
const lacks = computed(() => (mayBeWritten(props.one) ? props.one.version?.lacks_for_approval ?? [] : []));
/** What was chosen, once it was sent for approval, and what came of it stand before why it was asked. */
const chosen = computed(() => (['open', 'draft', 'under_review', 'reopened'].includes(props.one.state) ? null : optionName(props.one.version, props.one.version?.chosen)));
/** What was measured beside what was agreed, on one scale from nought; where one of the two has no figure it is said in words alone. */
const came = computed(() => {
    const one = props.one.outcomes?.[0];
    if (!one) return null;
    const both = [['expected', one.expected], ['after', one.after?.value]].filter(([, value]) => value !== null && value !== undefined);
    const most = Math.max(...both.map(([, value]) => Number(value)));
    const isDrawn = both.length === 2 && most > 0 && both.every(([, value]) => Number(value) >= 0);

    return {
        ...one, what: `\u2068${saidIn(one.measure.name, locale.value)}\u2069. ${daysOf({ start: one.from, end: one.to }, locale.value)}`,
        bars: isDrawn ? both.map(([key, value]) => ({ key, label: word(`came.${key}`), says: amountOf(value, one.measure, locale.value), share: `${(Number(value) / most) * 70}%` })) : null,
    };
});
const facts = computed(() => [
    { key: 'why', label: word('why'), value: chosen.value ? props.one.why : null },
    { key: 'holder', label: word('holder'), value: props.one.holder?.name ?? word('nobody') },
    { key: 'by', label: word('decideBy'), value: day(props.one.decide_by), sentence: true },
    { key: 'until', label: word('deferredUntil'), value: day(props.one.deferred_until), sentence: true },
    { key: 'began', label: word('beganOn'), value: day(props.one.began_on), sentence: true },
    { key: 'closed', label: word('closedOn'), value: day(props.one.closed_on), sentence: true, note: props.one.closed_note },
    { key: 'asked', label: word('askedBy'), value: props.one.asked_by?.name ?? word('byTheCenter') },
]);

/** What the reader came for: what was chosen, or why the question is asked at all. */
const lead = computed(() => (chosen.value ? { label: t('strategy.board.options.chosen'), says: chosen.value } : props.one.why ? { label: word('why'), says: props.one.why } : { label: word('standing'), says: props.mayPrepare && mayBeWritten(props.one) && !props.one.version ? word('writeFirst') : t('strategy.board.version.notChosen') }));

/** What there is to choose from, while nothing is chosen. */
const between = computed(() => (chosen.value ? [] : (props.one.version?.options ?? []).map(({ key, name }) => ({ key, name }))));

const approval = computed(() => (props.one.state === 'awaiting_approval' && props.one.version?.approval_id ? { id: props.one.version.approval_id, status: 'pending' } : null));
const acts = computed(() => {
    if (!props.mayPrepare) return [];
    const { one, forms } = props;
    const leads = (to) => one.may_become.includes(to);
    const note = (key, required = true) => [forms.reason(key, { required })];
    const isWritten = mayBeWritten(one);
    const options = one.version?.options.filter((its) => !its.is_nothing).length ?? 0;
    const isHeard = one.state === 'under_review' && !sits.value;
    const maySend = isHeard && one.version?.state === 'draft' && lacks.value.length === 0;

    return [
        isWritten && options > 0 && !maySend ? { key: 'sessions', label: word(isHeard ? 'convokeAgain' : 'convoke'), main: !isHeard, body: word('convokeNote'), said: word('convoked') } : null,
        maySend ? { key: 'submit', label: word('submit'), main: true, body: word('submitNote'), fields: note('note', false), said: word('submitted') } : null,
        one.state === 'awaiting_approval' ? { key: 'withdraw', label: word('withdraw'), body: word('withdrawNote'), fields: note('note', false), said: word('withdrawn') } : null,
        leads('in_progress') ? { key: 'begin', label: word('begin'), main: true, body: word('beginNote'), said: word('begun') } : null,
        one.state === 'deferred' ? { key: 'resume', label: word('resume'), main: true, said: word('resumed') } : null,
        one.state === 'in_progress' ? { key: 'close', label: word('closeDone'), main: true, body: word('closeDoneNote'), fields: note('closeNote'), said: word('closed') } : null,
        isWritten || one.state === 'approved' || one.state === 'deferred' ? (leads('closed') ? { key: 'close', label: word('drop'), body: word('dropNote'), fields: note('dropWhy'), danger: true, said: word('dropped') } : null) : null,
        leads('deferred') && !sits.value ? { key: 'defer', label: word('defer'), body: word('deferNote'), said: word('deferred'), fields: [{ key: 'until', type: 'date', label: word('until'), required: true }, forms.reason('note')] } : null,
        leads('reopened') && one.state !== 'awaiting_approval' && one.state !== 'deferred' ? { key: 'reopen', label: word('reopen'), body: word('reopenNote'), fields: note('reopenWhy'), said: word('reopened') } : null,
    ].filter(Boolean);
});
/** What waits for a yes is for whoever may give it; everything else for whoever can move it on. */
const auth = useAuthStore();
const isYours = computed(() => !isSettled(props.one) && (props.one.state === 'awaiting_approval' ? auth.can('strategy.approve') : acts.value.length > 0 || (props.mayPrepare && !props.one.version)));
const act = (key, body) => props.forms.center.post(`/decisions/${props.one.id}/${key}`, key === 'submit' ? { ...body, revision: props.one.version.revision } : body);
</script>

<template>
  <Gripping form="step" :rows="[180, 170]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="lead.label" :wide="8" :grips="grips">
        <p :class="chosen ? 'stands__chosen' : ['stands__why', { 'is-alone': !one.why }]"><bdi>{{ lead.says }}</bdi></p>
        <p v-if="chosen && one.version?.because" class="stands__because"><bdi>{{ one.version.because }}</bdi></p>
        <ul v-if="between.length > 0" class="stands__between" :aria-label="t('strategy.board.version.options')"><li v-for="option in between" :key="option.key"><bdi>{{ option.name }}</bdi></li></ul>
        <div v-if="came" class="came">
          <p class="came__is">{{ word('cameOut') }}: <strong>{{ sentenceOf(came.outcome_name, locale) }}</strong></p>
          <dl v-if="came.bars"><div v-for="bar in came.bars" :key="bar.key"><dt>{{ bar.label }}</dt><dd><i aria-hidden="true" :class="`is-${bar.key}`" :style="{ 'inline-size': bar.share }" /><strong>{{ bar.says }}</strong></dd></div></dl>
          <p>{{ isolateFigures(came.what) }}</p>
        </div>
        <blockquote v-if="one.version?.decided_note" class="stands__said"><p>{{ word('decidedNote', { who: asWritten(one.version.decided_by?.name ?? '') }) }}</p><bdi>{{ one.version.decided_note }}</bdi></blockquote>
        <StageBar v-if="place" class="stands__way" :steps="steps" :at="place.at" :stopped="place.stopped" />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile :rank="isYours ? 'signal' : null" :hue="isYours || isSettled(one) ? null : 'amber'" :title="sentenceOf(one.state_name, locale)" :wide="4" :grips="grips">
        <p class="stands__grave"><GravityMark :severity="one.severity" aria-hidden="true" />{{ t(`strategy.parts.severity.${one.severity}`) }}</p>
        <SaidLines v-if="one.look_again.said.length > 0" :title="word('lookAgain')" :said="one.look_again.said" />
        <p v-if="one.look_again.withheld">{{ word('lookAgainWithheld') }}</p>
        <SaidLines :said="one.waits_for" />
        <SaidLines v-if="mayPrepare && one.version" :title="word('lacks')" :said="lacks" />
        <p v-if="mayPrepare && mayBeWritten(one) && !one.version && one.why">{{ word('writeFirst') }}</p>
        <p v-if="sits">{{ word('sits') }}</p>
        <UiButton v-if="mayPrepare && mayBeWritten(one) && !one.version" class="stands__first" size="sm" variant="primary" @click="emit('ask', 'option')">{{ t('strategy.board.form.optionAdd') }}</UiButton>
        <DecisionBar class="stands__acts" :acts="acts" :act="act" :approval="approval" :about="titleOf(one, locale)" @done="emit('done', $event)" />
      </Tile>
    </template>
    <Tile :title="word('who')" :wide="4">
      <FactList :facts="facts" />
      <div class="stands__ways">
        <button v-if="mayPrepare && !['closed', 'outcome_measured'].includes(one.state)" type="button" class="way" @click="emit('ask', 'change')">{{ word('change') }}</button>
        <OpenableLink v-if="one.origin?.link" class="way" :to="one.origin.link">{{ word('toOrigin') }}</OpenableLink>
        <OpenableLink v-if="one.conversation?.link" class="way" :to="one.conversation.link">{{ word('toConversation') }}</OpenableLink>
        <p v-else-if="one.conversation?.gone_at">{{ word('conversationGone', { day: day(one.conversation.gone_at) }) }}</p>
      </div>
    </Tile>
  </Gripping>
</template>

<style scoped>
p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stands__chosen { font-size: var(--type-6); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.stands__why { max-width: 46rem; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
/* While nothing is chosen, that is what leads, and under it what there is to choose from. */
.stands__why.is-alone { font-size: var(--type-5); }
.stands__between { display: grid; gap: var(--space-2); margin: var(--space-5) 0 0; padding: 0; list-style: none; font-size: var(--type-4); line-height: var(--leading-head); overflow-wrap: anywhere; }
.stands__between li { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--control); }
.stands__first { align-self: flex-start; margin-block-start: var(--space-4); }
@media (pointer: coarse) { .stands__first { min-block-size: 44px; } }
.stands__first + .stands__acts { margin-block-start: 0; padding-block-start: var(--space-2); }
.stands__because { margin-block-start: var(--space-2); max-width: 46rem; font-size: var(--type-3); color: var(--text-2); overflow-wrap: anywhere; }
.stands__said { margin: var(--space-3) 0 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); }
.stands__said p { color: var(--text-3); }
.stands__way { margin-block-start: auto; padding-block-start: var(--space-5); }
.stands__grave { display: flex; align-items: center; gap: var(--space-2); margin-block-end: var(--space-2); }
.stands__acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.stands__ways { display: grid; justify-items: start; margin-block-start: auto; }
.came { display: grid; gap: var(--space-2); margin-block-start: var(--space-4); }
.came p { color: var(--text-3); }
.came .came__is { font-size: var(--type-2); color: var(--text); }
.came strong { font-weight: var(--weight-lead); color: var(--text); }
.came dl { display: grid; gap: var(--space-2); margin: 0; }
.came dl > div { display: grid; grid-template-columns: 7rem minmax(0, 1fr); align-items: center; gap: var(--space-3); }
.came dt { font-size: var(--type-1); color: var(--text-2); }
.came dd { display: flex; align-items: center; gap: var(--space-3); margin: 0; }
.came i { flex: 0 1 auto; min-inline-size: 4px; block-size: 24px; border-radius: var(--corner-mark); background: var(--teal-hue); }
.came i.is-expected { background: var(--hatch); }
.came dd strong { flex: none; font-size: var(--type-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; color: var(--text); background: none; border: 0; cursor: pointer; }
</style>
