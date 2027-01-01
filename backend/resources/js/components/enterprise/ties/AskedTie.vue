<script setup>
/* Two records somebody has to say yes or no to: their names on a broken thread, the amount, what speaks for it and against it, and the two answers. */
import { computed } from 'vue';
import EvidenceLines from '../links/EvidenceLines.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import SideLine from './SideLine.vue';
import { asReasons } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    tie: { type: Object, required: true },
    mayAnswer: Boolean,
    /** The record the page is about: the other of the two is told whole, with its kind, its place, its day and the way to it. */
    about: { type: Object, default: null },
});
const isAbout = (side) => side.key === props.about.key && side.kind.key === props.about.kind.key && side.origin === props.about.origin;
const others = computed(() => (props.about === null ? [] : [props.tie.from, props.tie.to].filter((side) => !isAbout(side))));
defineEmits(['confirm', 'undo']);
const { t, locale } = useI18n();
const word = (name, values) => t(`enterprise.ties.${name}`, values);
const nameOf = (side) => (side.hidden ? word('hidden') : side.name);
</script>

<template>
  <div class="asked">
    <p class="asked__names"><bdi>{{ nameOf(tie.from) }}</bdi><span aria-hidden="true" /><bdi>{{ nameOf(tie.to) }}</bdi></p>
    <p v-if="tie.amount" class="asked__sum"><ViewFigure :metric="tie.amount" /></p>
    <SideLine v-for="side in others" :key="side.key" :side="side" />
    <p v-if="tie.rate">{{ word('atRate', { rate: tie.rate.value, day: tie.rate.on ? formatDate(tie.rate.on, locale) : word('noDay') }) }}</p>
    <EvidenceLines :lines="asReasons(tie.for)" />
    <EvidenceLines v-if="tie.against.length > 0" :lines="asReasons(tie.against)" against />
    <div v-if="mayAnswer" class="asked__acts">
      <UiButton variant="primary" @click="$emit('confirm', tie)">{{ word('confirm.act') }}</UiButton>
      <UiButton variant="secondary" @click="$emit('undo', tie)">{{ word('undo.act') }}</UiButton>
    </div>
  </div>
</template>

<style scoped>
.asked__names { display: grid; justify-items: start; margin: var(--space-3) 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.asked__names span { block-size: var(--space-5); margin-inline-start: var(--space-2); border-inline-start: 2px dashed currentcolor; }
.asked__sum { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-figure); }
.asked__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
