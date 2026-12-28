<script setup>
/*
 * Where a decision stands and what can be done with it now. What was chosen leads, or while nothing is chosen the question
 * why it matters; the way it has come runs under it, and who holds it and by when stands beside. What still lacks before
 * it can be sent for approval is said beforehand, and what changed under it stands above everything else.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import SeverityChip from '../SeverityChip.vue';
import StageBar from '../StageBar.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { DECISION_TONES, isUnderWay, LIFE, mayBeWritten, optionName, placeInLife } from '../../../lib/strategy/board.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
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
const cameOut = computed(() => props.one.outcomes?.[0]?.outcome_name ?? null);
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
const lead = computed(() => (chosen.value ? { label: t('strategy.board.options.chosen'), says: chosen.value } : props.one.why ? { label: word('why'), says: props.one.why } : null));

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
const act = (key, body) => props.forms.center.post(`/decisions/${props.one.id}/${key}`, key === 'submit' ? { ...body, revision: props.one.version.revision } : body);
</script>

<template>
  <CenterRegion :title="word('standing')" quiet>
    <div class="stands">
      <div class="stands__is">
        <SaidLines v-if="one.look_again.said.length > 0" tone="danger" :title="word('lookAgain')" :said="one.look_again.said" />
        <p v-if="one.look_again.withheld" class="note">{{ word('lookAgainWithheld') }}</p>
        <div class="stands__words"><StatusChip :tone="DECISION_TONES[one.state]" :label="sentenceOf(one.state_name, locale)" /><SeverityChip :severity="one.severity" /></div>
        <div v-if="lead" class="stands__lead">
          <p>{{ lead.label }}</p>
          <p :class="chosen ? 'stands__chosen' : 'stands__why'"><bdi>{{ lead.says }}</bdi></p>
          <p v-if="cameOut">{{ word('cameOut') }}: <strong>{{ sentenceOf(cameOut, locale) }}</strong></p>
        </div>
        <StageBar v-if="place" :steps="steps" :at="place.at" :stopped="place.stopped" />
        <SaidLines :said="one.waits_for" />
        <SaidLines v-if="mayPrepare && one.version" :title="word('lacks')" :said="lacks" />
        <p v-if="mayPrepare && mayBeWritten(one) && !one.version" class="note">{{ word('writeFirst') }}</p>
        <p v-if="sits" class="note">{{ word('sits') }}</p>
        <DecisionBar :acts="acts" :act="act" :approval="approval" @done="emit('done', $event)" />
        <blockquote v-if="one.version?.decided_note" class="stands__said"><bdi>{{ one.version.decided_note }}</bdi><footer>{{ word('decidedNote', { who: asWritten(one.version.decided_by?.name ?? '') }) }}</footer></blockquote>
      </div>
      <div class="stands__facts">
        <FactList :facts="facts" />
        <div class="stands__ways">
          <button v-if="mayPrepare && !['closed', 'outcome_measured'].includes(one.state)" type="button" class="way" @click="emit('ask', 'change')">{{ word('change') }}</button>
          <OpenableLink v-if="one.origin?.link" class="way" :to="one.origin.link">{{ word('toOrigin') }}</OpenableLink>
          <OpenableLink v-if="one.conversation?.link" class="way" :to="one.conversation.link">{{ word('toConversation') }}</OpenableLink>
          <p v-else-if="one.conversation?.gone_at" class="note">{{ word('conversationGone', { day: day(one.conversation.gone_at) }) }}</p>
        </div>
      </div>
    </div>
  </CenterRegion>
</template>

<style scoped>
.stands { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-7); }
.stands__is { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-4); }
.stands__words { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); }
.stands__lead p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.stands__lead strong { font-weight: 500; color: var(--text); }
.stands__lead .stands__chosen { font-size: var(--type-5); line-height: var(--leading-head); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.stands__lead .stands__why { max-width: 46rem; font-size: var(--type-3); color: var(--text); overflow-wrap: anywhere; }
.stands__said { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.stands__said footer { font-size: var(--type-1); color: var(--text-3); }
.stands__ways { display: grid; justify-items: start; margin-block-start: var(--space-3); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; color: var(--text); background: none; border: 0; cursor: pointer; }
@media (min-width: 1000px) { .stands { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
</style>
