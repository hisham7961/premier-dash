<script setup>
/*
 * What is tied to what, and why. A tie that is only asked is answered here, and one that stands can be taken apart. That it is tied is the
 * usual and said for the ear alone; what waits stands first with its word. Of many the first stand and the rest fold.
 */
import { computed, ref } from 'vue';
import EvidenceLines from '../links/EvidenceLines.vue';
import SideLine from './SideLine.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { asReasons } from '../../../lib/enterprise/money.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    ties: { type: Array, required: true },
    /** The record the page is about: only the other side is shown. */
    about: { type: Object, default: null },
    /** The records themselves stand on the page already: here their names are enough. */
    brief: { type: Boolean, default: false },
    mayDecide: { type: Boolean, default: false },
});
defineEmits(['confirm', 'undo']);
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const isAbout = (side) => props.about !== null && side.key === props.about.key && side.kind.key === props.about.kind.key && side.origin === props.about.origin;
const nameOf = (tie) => inOneLine([tie.from.name, tie.to.name], locale.value);
const isAsked = (tie) => tie.state.key === 'proposed';
const SHOWN = 5;
const isOpen = ref(false);
const all = computed(() => [...props.ties].sort((one, other) => isAsked(other) - isAsked(one)).map((tie) => ({ ...tie, shown: isAbout(tie.from) ? [tie.to] : isAbout(tie.to) ? [tie.from] : [tie.from, tie.to] })));
const rows = computed(() => (isOpen.value ? all.value : all.value.slice(0, SHOWN)));
</script>

<template>
  <div>
  <ul class="ties">
    <li v-for="tie in rows" :key="tie.id">
      <p v-if="brief" class="ties__pair">
        <template v-for="(side, i) in tie.shown" :key="`${side.kind.key}${side.key}`"><span v-if="i > 0" class="ties__thread hue-teal" :class="{ 'is-asked': isAsked(tie) }" aria-hidden="true" />
          <span><small>{{ say(side.kind.title) }}</small>{{ ' ' }}<bdi v-if="side.name">{{ side.name }}</bdi><template v-if="side.hidden || side.gone">{{ ' ' }}{{ t(side.hidden ? 'enterprise.ties.hidden' : 'enterprise.ties.gone') }}</template></span></template>
        <ViewFigure v-if="tie.amount" class="ties__sum" :metric="tie.amount" />
      </p>
      <template v-else><SideLine v-for="side in tie.shown" :key="`${side.kind.key}${side.key}`" :side="side" :amount="tie.shown.length === 1 ? tie.amount : null" /></template>
      <div class="ties__why">
        <EvidenceLines :lines="asReasons(tie.for)" /><EvidenceLines v-if="tie.against.length > 0" :lines="asReasons(tie.against)" against />
        <p v-if="tie.decided_by" class="ties__who">{{ t('enterprise.ties.saidBy', { name: tie.decided_by }) }}<template v-if="tie.why"> <bdi>{{ tie.why }}</bdi></template></p>
        <p v-if="tie.rate" class="ties__who">{{ t('enterprise.ties.atRate', { rate: tie.rate.value, day: tie.rate.on ? formatDate(tie.rate.on, locale) : t('enterprise.ties.noDay') }) }}</p>
      </div>
      <div class="ties__acts">
        <StatusChip v-if="isAsked(tie)" :label="say(tie.state.title)" tone="warning" /><span v-else class="sr-only">{{ say(tie.state.title) }}</span>
        <template v-if="mayDecide && tie.amount !== undefined && !tie.from.hidden && !tie.to.hidden">
          <UiButton v-if="isAsked(tie)" size="sm" :aria-label="calledBy(t('enterprise.ties.confirm.act'), nameOf(tie))" @click="$emit('confirm', tie)">{{ t('enterprise.ties.confirm.act') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="calledBy(t('enterprise.ties.undo.act'), nameOf(tie))" @click="$emit('undo', tie)">{{ t('enterprise.ties.undo.act') }}</UiButton>
        </template>
      </div>
    </li>
  </ul>
  <UiButton v-if="all.length > SHOWN" size="sm" variant="secondary" class="ties__all" :aria-expanded="isOpen" @click="isOpen = !isOpen">{{ isOpen ? t('enterprise.ties.showFewer') : t('enterprise.ties.showMore', { n: all.length - SHOWN }) }}</UiButton>
  </div>
</template>

<style scoped>
.ties { display: grid; gap: var(--space-5) var(--space-7); margin: 0; padding: 0; list-style: none; }
.ties li { display: grid; align-content: start; gap: var(--space-2); min-width: 0; }
.ties__pair { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.ties__pair small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.ties__thread { inline-size: var(--space-6); border-block-start: 3px solid var(--hue); }
.ties__thread.is-asked { border-block-start: 2px dashed var(--text-2); }
.ties__sum { margin-inline-start: auto; }
.ties__who { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ties__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.ties__all { margin-block-start: var(--space-4); }
</style>
