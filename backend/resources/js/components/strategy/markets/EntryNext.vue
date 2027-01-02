<script setup>
/*
 * What a paper on going in waits for. A draft names what has to be settled first, and the act is a new version of it; one nothing holds
 * back can be made ready. One that is ready, or was set aside, says so with who decided it and why, and can go back to being a draft.
 */
import { computed, ref } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FormerAnswers from '../FormerAnswers.vue';
import MarketHolds from './MarketHolds.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, runs } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A paper, as the server answers it. */
    entry: { type: Object, required: true },
    /** What moves it on, as `DecisionBar` takes them. */
    acts: { type: Array, default: () => [] },
    act: { type: Function, required: true },
    mayPrepare: { type: Boolean, default: false },
    isReady: { type: Boolean, default: true },
    /** An earlier version is read: the state of the paper as it is now, without what holds back a version that is not in view. */
    brief: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['revise', 'done']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
/** So many are read at a glance; the rest are the same question of other points. */
const FIRST = 4;
const showsAll = ref(false);
const isDraft = computed(() => props.entry.state.value === 'draft');
const inTheWay = computed(() => (props.brief ? [] : props.entry.holds_back.filter((each) => each.is_in_the_way)));
const shown = computed(() => (showsAll.value || inTheWay.value.length <= FIRST + 1 ? inTheWay.value : inTheWay.value.slice(0, FIRST)));
const decided = computed(() => (props.entry.decided_by ? formatFacts([asWritten(props.entry.decided_by), formatDateTime(props.entry.decided_at, locale.value)], locale.value) : null));
const look = computed(() => (props.brief ? {} : props.entry.state.value === 'ready' ? { hue: 'teal' } : onSignal(isDraft.value && props.mayPrepare)));
</script>

<template>
  <Tile v-bind="look" class="next" :title="isDraft && !brief ? word('holdsBack') : labelOf(entry.state, locale)" :period="brief ? isolateFigures(word('versionOf', { n: formatNumber(entry.version, { locale }) })) : isDraft ? labelOf(entry.state, locale) : null" :wide="12" :grips="grips">
    <template v-if="isDraft && !brief">
      <p v-if="inTheWay.length === 0" class="next__says">{{ entry.holds_back.length === 0 ? word('nothingHolds') : word('nothingInTheWay') }}</p>
    </template>
    <p v-if="entry.decided_because" class="next__says"><bdi :dir="runs(entry.decided_because, locale)">{{ entry.decided_because }}</bdi></p>
    <!-- What came into the way after somebody made it ready is as much in the way. -->
    <template v-if="inTheWay.length > 0">
        <p class="next__first">{{ word('inTheWay') }}</p>
        <MarketHolds bare :said="shown" />
        <UiButton v-if="shown.length < inTheWay.length || showsAll" class="next__all" size="sm" variant="ghost" :aria-expanded="showsAll ? 'true' : 'false'" @click="showsAll = !showsAll">{{ showsAll ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(inTheWay.length, { locale }) }) }}</UiButton>
    </template>
    <p v-if="decided" class="next__by">{{ isolateFigures(decided) }}</p>
    <div class="next__acts">
      <UiButton v-if="mayPrepare && isDraft && inTheWay.length > 0" variant="primary" size="sm" :disabled="!isReady" @click="$emit('revise')">{{ word('revise') }}</UiButton>
      <DecisionBar :acts="acts" :act="act" @done="$emit('done')" />
    </div>
    <p class="next__note">{{ sentenceOf(entry.note_on_approval, locale) }}</p>
    <FormerAnswers :answers="entry.answered_before" />
  </Tile>
</template>

<style scoped>
.next p { margin: 0; line-height: var(--leading-body); }
.next .next__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next .next__first { margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.next .next__by { margin-block-start: var(--space-2); font-size: var(--type-1); }
.next .next__note { margin-block-start: var(--space-3); font-size: var(--type-1); }
.next__all { align-self: start; margin-inline-start: var(--space-3); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-4); }
.next__acts:not(:has(*)) { display: none; }
</style>
