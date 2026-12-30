<script setup>
/* What one person decides alone, as the limit it is: with none, two people stand for every decision; with one, the second stands only beyond it. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** The rule, with `title` in words and `since`: who approved it and when. */
    rule: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['propose']);
const { t } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
</script>

<template>
  <Tile hue="orchid" class="alone" :title="rule.title" :wide="12" :grips="grips">
    <p v-if="rule.now" class="alone__sum"><ViewFigure :metric="rule.now.amount" /></p>
    <p v-else class="alone__says">{{ word('nobodyAlone') }}</p>
    <div class="alone__people" aria-hidden="true"><i /><i :class="{ 'is-beyond': rule.now }" /></div>
    <p>{{ word(rule.now ? 'aloneUpTo' : 'aloneNever') }}</p>
    <p v-if="rule.since" class="alone__quiet">{{ word('approvedBy') }}: {{ isolateFigures(rule.since) }}</p>
    <p v-if="rule.now?.why" class="alone__quiet"><span><bdi><q>{{ rule.now.why }}</q></bdi></span></p>
    <p v-if="rule.proposed" class="alone__waits">{{ word('waitsForOther') }}: <ViewFigure :metric="rule.proposed.amount" /></p>
    <div v-else class="alone__acts"><UiButton size="sm" variant="secondary" :aria-label="calledBy(word('propose.act'), rule.title)" @click="$emit('propose', rule)">{{ word('propose.act') }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.alone p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.alone p.alone__sum { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.alone p.alone__says { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.alone p.alone__quiet { font-size: var(--type-1); }
.alone p.alone__waits { margin-block-start: var(--space-3); font-weight: var(--weight-name); }
.alone__people { display: flex; margin-block: var(--space-4); }
.alone__people i { box-sizing: border-box; flex: 0 1 200px; min-inline-size: 0; aspect-ratio: 1; border: 3px solid var(--on); border-radius: var(--corner-pill); background: var(--on); }
.alone__people i + i { margin-inline-start: calc(-1 * var(--space-4)); border-color: var(--fill-b, var(--hue)); outline: 3px solid var(--on); outline-offset: -3px; }
.alone__people .is-beyond { border: 0; outline: 3px dashed var(--on); background: none; margin-inline-start: var(--space-3); }
.alone__acts { margin-block-start: var(--space-4); }
@media (max-width: 640px) { .alone__people i { flex-basis: 112px; } }
</style>
