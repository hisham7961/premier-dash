<script setup>
/*
 * An exercise this office set, as it is thought: the question with how it is worked out, and across from it the one right answer, large.
 * What may be done with it stands under the question; the one that waits for a yes (`leads`) lies on the signal.
 */
import { computed } from 'vue';
import ForWhom from './ForWhom.vue';
import Piece from '../../layout/Piece.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhatStands from './WhatStands.vue';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, leads: { type: Boolean, default: false }, /** The act whose form is being fetched. */ opens: { type: String, default: null } });
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const acts = computed(() => ['approve', 'change', 'replace', 'end'].filter((act) => props.one.may[act]));
const says = computed(() => [props.one.skill?.name[locale.value], props.one.kind[locale.value], props.one.feedback_id ? word('fromRemark') : null].filter(Boolean));
</script>

<template>
  <Piece as="li" class="own" :hue="leads ? 'lime' : null" :class="{ 'on-signal': leads }">
    <div class="own__in">
      <div class="own__asks">
        <StateMark :told="markOf('state', one.state)" />
        <h3 dir="auto">{{ isolateFigures(one.title) }}</h3>
        <p v-for="its in one.asked" :key="its.key">{{ word('asked') }}: {{ its.name[locale] }}{{ t('workforce.academy.list.sep') }}<WhatStands :is="its.is" :said="its.said" /></p>
      </div>
      <dl class="own__answer" :class="{ 'is-one': one.expects.length === 1 }" :aria-label="word('expects')">
        <div v-for="point in one.expects" :key="point.at"><dt>{{ point.what[locale] }}</dt><dd><WhatStands :is="point.is" :said="point.said" /></dd></div>
      </dl>
      <div class="own__how">
        <p><span class="sr-only">{{ word('reckoning') }}</span> <span dir="auto" class="own__reckons">{{ isolateFigures(one.reckoning) }}</span></p>
        <ForWhom :one="one" :says="says" />
        <p v-if="one.state.key === 'draft'">{{ word('draftWaits') }}</p>
      </div>
      <div v-if="acts.length > 0" class="own__acts"><UiButton v-for="act in acts" :key="act" :variant="act === 'approve' ? 'primary' : act === 'end' ? (leads ? 'ghost' : 'danger-quiet') : leads ? 'ghost' : 'secondary'" :loading="opens === act" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton></div>
    </div>
  </Piece>
</template>

<style scoped>
.own { container-type: inline-size; padding: var(--space-5); }
.own :is(p, h3) { margin: 0; line-height: var(--leading-body); }
.own p { font-size: var(--type-1); }
.own__in { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.own__asks { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.own__asks h3 { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.own__answer { display: grid; align-content: center; gap: var(--space-4); margin: 0; padding-block-start: var(--space-4); border-block-start: 1px solid color-mix(in srgb, currentColor 24%, transparent); }
.own__answer dt { font-size: var(--type-1); line-height: var(--leading-body); }
.own__answer dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); overflow-wrap: anywhere; }
.own__answer.is-one dd { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.own__how { display: grid; gap: var(--space-1); }
.own__reckons { display: block; }
.own__acts { display: flex; flex-wrap: wrap; align-self: end; gap: var(--space-2); }
.own__asks, .own__how { max-inline-size: 64ch; }
@container (min-width: 384px) and (max-width: 619px) { .own__answer.is-one dd { font-size: var(--type-6); } }
@container (min-width: 760px) { .own__answer.is-one dd { font-size: var(--type-6); } }
@container (min-width: 620px) {
    .own__in { grid-template: auto auto 1fr / minmax(0, 7fr) minmax(0, 5fr); column-gap: var(--space-5); }
    .own__in > :not(.own__answer) { grid-column: 1; }
    .own__answer { grid-area: 1 / 2 / -1 / 3; padding-block: 0; padding-inline-start: var(--space-5); border-block-start: 0; border-inline-start: 1px solid color-mix(in srgb, currentColor 24%, transparent); }
}
</style>
