<script setup>
/*
 * What can be done about one case, beside its two sides. What waits for a second person comes first, then the record that is only asked, then
 * what would close it by itself; a case that is closed says how. The acts stand under what they answer, and whoever may not decide has none.
 */
import { computed } from 'vue';
import AskedTie from './AskedTie.vue';
import RequestCard from './RequestCard.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** The tie that is asked first, or null. */
    asked: { type: Object, default: null },
    may: Boolean,
    mayFollow: Boolean,
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['accept', 'follow', 'confirm', 'undo', 'approve', 'refuse']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (said) => sentenceOf(said, locale.value);
const isOpen = computed(() => props.one.closes !== null);
const waits = computed(() => (props.one.request ? 'request' : !isOpen.value ? null : props.asked ? 'tie' : 'closes'));
const look = computed(() => {
    if (waits.value === 'request') return onSignal(props.one.request.may_answer);
    if (waits.value === null) return { hue: 'teal' };

    // What is only on its way wants nobody.
    return props.one.state.key === 'explained' && waits.value === 'closes' ? { hue: 'aqua' } : onSignal(props.may);
});
const title = computed(() => ({ request: word('waiting'), tie: props.asked && say(props.asked.state.title), closes: word('wouldClose') })[waits.value] ?? say(props.one.state.title));
const last = computed(() => props.one.steps.at(-1) ?? null);
</script>

<template>
  <Tile v-bind="look" class="decision" :title="title" :wide="12" :grips="grips">
    <RequestCard v-if="waits === 'request'" class="decision__request" :request="one.request" @approve="$emit('approve', $event)" @refuse="$emit('refuse', $event)" />
    <AskedTie v-else-if="waits === 'tie'" :tie="asked" :about="one.side" :may-answer="may" @confirm="$emit('confirm', $event)" @undo="$emit('undo', $event)" />
    <template v-if="isOpen">
      <h3 v-if="waits !== 'closes'">{{ word('wouldClose') }}</h3>
      <p :class="{ decision__says: waits === 'closes' }">{{ say(one.closes) }}</p>
      <ul v-if="one.notes.length > 0"><li v-for="note in one.notes" :key="note.key">{{ say(note) }}</li></ul>
      <div v-if="may || mayFollow" class="decision__acts">
        <UiButton v-if="may" variant="secondary" @click="$emit('accept')">{{ word('accept.act') }}</UiButton>
        <UiButton v-if="mayFollow" variant="ghost" @click="$emit('follow')">{{ t('enterprise.assure.followDo') }}</UiButton>
      </div>
    </template>
    <template v-else-if="!one.accepted && last"><p class="decision__says">{{ say(last.what.title) }}</p><p v-if="last.reason && last.reason.key !== one.reason.key">{{ say(last.reason.title) }}</p><p>{{ formatDateTime(last.at, locale) }}</p></template>
    <template v-if="one.accepted">
      <p class="decision__says"><span><bdi><q>{{ one.accepted.why }}</q></bdi></span></p>
      <p>{{ word('acceptedBy', { name: one.accepted.by ?? word('somebody') }) }}</p>
    </template>
  </Tile>
</template>

<style scoped>
.decision p, .decision ul, .decision h3 { margin: var(--space-3) 0 0; }
.decision p, .decision ul { font-size: var(--type-1); line-height: var(--leading-body); }
.decision h3 { margin-block-start: var(--space-5); font-size: var(--type-2); font-weight: var(--weight-name); }
.decision h3 + p { margin-block-start: var(--space-1); }
.decision .decision__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.decision ul { display: grid; gap: var(--space-1); padding: 0; list-style: none; }
.decision__request { margin-block-start: var(--space-3); }
.decision__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
