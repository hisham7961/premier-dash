<script setup>
/*
 * The question in hand, on lime, with its answer: the one with the most money until the reader takes another from the lanes.
 * While several are ticked in the list the lime is theirs, and this piece stands back without its acts. Whoever is not shown
 * one of the two sides cannot answer, and reads why.
 */
import { computed } from 'vue';
import EvidenceLines from './EvidenceLines.vue';
import SideNames from './SideNames.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { asked, sidesOf } from '../../../lib/enterprise/things.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    match: { type: Object, required: true },
    to: { type: [String, Object], required: true },
    /** What the piece is called where it does not stand beside the lanes. */
    title: { type: String, default: null },
    isFirst: Boolean,
    isWaiting: Boolean,
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['yes', 'no']);
const { t, locale } = useI18n();
const opens = useOpenable();
const way = computed(() => opens(props.to));
const word = (key) => t(`enterprise.links.${key}`);
const name = computed(() => asked(props.match, t, locale.value));
const sides = computed(() => sidesOf(props.match, t, locale.value));
</script>

<template>
  <Tile v-bind="onSignal(match.may_decide && !isWaiting)" class="hand" :title="title ?? word(isFirst ? 'hand.first' : 'hand.chosen')" :wide="12" :grips="grips">
    <SideNames class="hand__names" :sides="sides" />
    <EvidenceLines class="hand__why" :lines="match.for" brief />
    <EvidenceLines v-if="match.against.length > 0" class="hand__why" :lines="match.against" against />
    <p v-if="match.worth" class="hand__worth"><span>{{ word('worth') }}</span><strong><ViewFigure :metric="match.worth" /></strong></p>
    <p v-if="match.may_decide && !isWaiting" class="hand__note">{{ word('yesMeans') }}</p>
    <p v-if="!match.may_decide" class="hand__note">{{ word('mayNotDecide') }}</p>
    <div class="hand__acts">
      <template v-if="match.may_decide && !isWaiting">
        <UiButton variant="primary" :aria-label="calledBy(word('yes'), name)" @click="$emit('yes')">{{ word('yes') }}</UiButton>
        <UiButton variant="secondary" :aria-label="calledBy(word('no'), name)" @click="$emit('no')">{{ word('no') }}</UiButton>
      </template>
      <UiButton v-if="way" variant="ghost" :to="way" :aria-label="calledBy(word('hand.look'), name)">{{ word('hand.look') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.hand__names { margin-block-start: var(--space-3); font-size: var(--type-4); line-height: var(--leading-head); }
.hand__why { margin-block-start: var(--space-4); }
.hand__why + .hand__why { margin-block-start: var(--space-2); }
.hand p { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.hand__worth { display: grid; }
.hand__worth strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.hand__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
</style>
