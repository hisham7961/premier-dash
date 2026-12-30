<script setup>
/*
 * A new mandate that waits for an answer, told by what it changes of the one that holds, with who asks for it and why. The whole of
 * it opens word for word, for it is approved by the fingerprint of what stands here, so that nobody approves something else than
 * what they read. It is on lime where nothing else on the page waits for this reader (`leads`).
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { mandateChanges } from '../../../lib/strategy/officer.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useMandateFacts } from '../../../composables/useMandateFacts.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ mandate: { type: Object, required: true }, officer: { type: Object, required: true }, leads: { type: Boolean, default: false }, grips: { type: Object, default: () => ({}) } });
defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.cso.officer.mandate.${key}`, values);

const factsOf = useMandateFacts();
const changes = computed(() => mandateChanges(props.officer, { sentence: (one) => sentenceOf(one, locale.value), facts: factsOf }));
const says = computed(() => (locale.value === 'ar' ? props.mandate.in_words.text_ar : props.mandate.in_words.text));
const facts = computed(() => [
    { key: 'responsible', label: word('responsible'), value: asWritten(props.mandate.responsible.name ?? '') },
    { key: 'until', label: word('until'), value: props.mandate.until ? formatDate(props.mandate.until, locale.value) : word('untilOpen'), sentence: true },
    { key: 'by', label: word('proposedBy'), value: word('decided', { who: asWritten(props.mandate.proposed_by ?? ''), when: formatDateTime(props.mandate.proposed_at, locale.value) }), sentence: true },
    { key: 'because', label: word('because'), value: asWritten(props.mandate.because ?? '') },
    { key: 'expires', label: word('expires'), value: props.mandate.approval?.until ? formatDateTime(props.mandate.approval.until, locale.value) : null, sentence: true },
].filter(({ key }) => !changes.value.some((one) => one.key === key)));

const note = (key, required) => ({ key: 'note', type: 'long', label: word(key), required, wide: true });
const acts = computed(() => {
    const { may_answer: mayAnswer, may_take_back: mayTakeBack } = props.mandate.approval ?? {};

    return [
        mayAnswer && { key: 'approve', main: true, label: word('approve'), body: word('approveBody'), said: word('isInForce'), fields: [note('note', false)] },
        mayAnswer && { key: 'refuse', danger: true, label: word('refuse'), body: word('refuseBody'), said: word('refused'), fields: [note('why', true)] },
        mayTakeBack && { key: 'withdraw', label: word('withdraw'), body: word('withdrawBody'), said: word('withdrawn') },
    ].filter(Boolean);
});
const act = (key, body) => center.post(`/officer/mandates/${props.mandate.id}/${key}`, key === 'withdraw' ? {} : { ...body, digest: props.mandate.approval.digest });
</script>

<template>
  <Tile :rank="leads && mandate.approval?.may_answer ? 'signal' : null" :title="word('proposed')" :period="word('version', { n: formatNumber(mandate.version, { locale }) })" :wide="12" :grips="grips">
    <div class="waiting">
      <div class="waiting__what">
        <dl v-if="changes.length > 0" class="waiting__changes">
          <div v-for="one in changes" :key="one.key">
            <dt>{{ one.name }}</dt>
            <dd><s v-if="one.now"><span class="sr-only">{{ word('wasBefore') }}{{ ' ' }}</span>{{ isolateFigures(one.now) }}</s><UiIcon v-if="one.now" name="chevron" class="mirror" :size="16" /><strong>{{ isolateFigures(one.then) }}</strong></dd>
          </div>
        </dl>
        <p v-else class="waiting__note">{{ word('noChange') }}</p>
        <p class="waiting__note">{{ word('proposedBody') }}</p>
      </div>
      <div class="waiting__by">
        <FactList :facts="facts" />
        <p v-if="!mandate.approval?.may_answer" class="waiting__note">{{ word('notYou') }}</p>
        <DecisionBar :acts="acts" :about="word('version', { n: formatNumber(mandate.version, { locale }) })" :act="act" @done="$emit('changed')" />
      </div>
      <FoldedPart class="waiting__whole" :label="word('inWords')"><ul class="waiting__says"><li v-for="line in says" :key="line">{{ isolateFigures(line) }}</li></ul></FoldedPart>
    </div>
  </Tile>
</template>

<style scoped>
.waiting { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) var(--space-7); }
@media (min-width: 1000px) { .waiting { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } .waiting__whole { grid-column: 1 / -1; } }
.waiting__what, .waiting__by { display: grid; align-content: start; gap: var(--space-3); }
.waiting__changes { display: grid; gap: var(--space-3); margin: 0; }
.waiting__changes dt { font-size: var(--type-1); color: var(--text-2); }
.waiting__changes dd { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-3); line-height: var(--leading-head); }
.waiting__changes s { color: var(--text-3); text-decoration-thickness: 1px; }
.waiting__changes strong { font-weight: var(--weight-name); }
.waiting__says { display: grid; gap: var(--space-2); max-width: 52rem; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
.waiting__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
