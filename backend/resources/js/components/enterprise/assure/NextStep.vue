<script setup>
/*
 * What an improvement waits for now, beside what it is worth: the one step that brings it on and what it means, on lime for whoever may take
 * it. Where somebody else has it, the same words stand on graphite. Once it is over, how it ended.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { awaits, besideNext, nextOf } from '../../../lib/enterprise/improvements.js';
import { formatDate } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, /** The way to another improvement by its number. */ page: { type: Function, required: true }, grips: { type: Object, default: () => ({}) } });
defineEmits(['act']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const next = computed(() => nextOf(props.one));
const others = computed(() => besideNext(props.one));
const ended = computed(() => {
    if (props.one.joined_to) return { hue: 'graphite', title: word('stages.dropped') };
    if (props.one.stage === 'dropped') return { hue: 'graphite', title: word('stages.dropped') };
    if (props.one.ended_at || (props.one.outcome && !next.value && !props.one.asked)) return { hue: { won: 'violet', lost: 'coral' }[props.one.outcome] ?? 'graphite', title: word('outcome') };

    return null;
});
const look = computed(() => (ended.value ? { hue: ended.value.hue } : onSignal(next.value !== null)));
</script>

<template>
  <Tile v-bind="look" class="next" :title="ended?.title ?? word('now')" :wide="12" :grips="grips">
    <template v-if="one.joined_to"><p class="next__says">{{ word('joinedTo') }}</p><p><OpenableLink :to="page(one.joined_to.id)">{{ sentenceOf(one.joined_to.title, locale) }}</OpenableLink></p></template>
    <p v-else-if="one.stage === 'dropped'" class="next__says"><bdi>{{ one.ended_why ?? word('droppedPlain') }}</bdi></p>
    <template v-else-if="ended"><p class="next__says">{{ word(`outcomes.${one.outcome ?? 'nothing'}`) }}</p><p v-if="one.ended_at">{{ word('endedOn', { day: formatDate(one.ended_at, locale) }) }}</p></template>
    <template v-else-if="one.asked">
      <p class="next__says">{{ word(one.asked.where === 'board' ? 'waitsBoard' : 'waitsApproval') }}</p>
      <div class="next__acts">
        <OpenableLink v-if="one.asked.link" :to="one.asked.link">{{ word('openRequest') }}</OpenableLink>
        <UiButton v-if="one.may.includes('ask_no_more')" variant="secondary" @click="$emit('act', 'ask_no_more')">{{ word('acts.ask_no_more') }}</UiButton>
      </div>
    </template>
    <template v-else>
      <p class="next__says">{{ word(`needs.${next ?? awaits(one)}`) }}</p>
      <div v-if="next || others.length > 0" class="next__acts">
        <UiButton v-if="next" variant="primary" @click="$emit('act', next)">{{ word(`acts.${next}`) }}</UiButton>
        <UiButton v-for="name in others" :key="name" variant="secondary" @click="$emit('act', name)">{{ word(`acts.${name}`) }}</UiButton>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.next p { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next .next__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
