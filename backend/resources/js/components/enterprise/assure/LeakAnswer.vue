<script setup>
/*
 * What becomes of money that seems to be missing, beside it: whether somebody follows it, that letting it go waits for a second person, or how it
 * ended. The two answers a reader has stand under what they answer; lime only where nobody has it in hand and this reader may take it.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { notLateBefore } from '../../../lib/enterprise/improvements.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
defineEmits(['follow', 'accept']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const may = (name) => props.one.may.includes(name);
const stands = computed(() => (props.one.waits ? 'waits' : props.one.state !== 'open' ? props.one.state : props.one.followed ? 'followed' : 'nobody'));
const look = computed(() => ({ nobody: onSignal(may('follow')), waits: { hue: 'graphite' }, followed: { hue: 'teal' }, explained: { hue: 'aqua' }, settled: { hue: 'teal' }, accepted: { hue: 'graphite' } })[stands.value]);
const title = computed(() => (stands.value === 'followed' ? word('followedBy') : ['nobody', 'waits'].includes(stands.value) ? word('now') : word(`leakStates.${stands.value}`)));
</script>

<template>
  <Tile v-bind="look" class="answer" :title="title" :wide="12" :grips="grips">
    <p v-if="stands === 'waits'" class="answer__says">{{ word('acceptWaits') }}</p>
    <p v-else-if="stands === 'nobody'" class="answer__says">{{ word('nobodyFollows') }}</p>
    <p v-else-if="stands === 'explained'" class="answer__says">{{ notLateBefore(one) ? word('waitUntil', { day: formatDate(notLateBefore(one), locale) }) : word('nothingToDo') }}</p>
    <p v-else-if="stands === 'accepted'" class="answer__says">{{ word('letGoBy', { name: asWritten(one.accepted_by ?? word('somebody')), why: asWritten(one.why) }) }}</p>
    <p v-else-if="stands === 'settled'" class="answer__says">{{ one.closed_at ? word('settledOn', { day: formatDate(one.closed_at, locale) }) : word('leakStates.settled') }}</p>
    <template v-if="one.followed">
      <p :class="{ answer__says: stands === 'followed' }"><OpenableLink v-if="one.followed.link" :to="one.followed.link">{{ sentenceOf(one.followed.title, locale) }}</OpenableLink><template v-else>{{ word('followedHidden') }}</template></p>
      <p v-if="one.followed.stage">{{ word(`stages.${one.followed.stage}`) }}</p>
    </template>
    <div v-if="one.waits || may('follow') || may('accept')" class="answer__acts">
      <OpenableLink v-if="one.waits" :to="one.waits">{{ word('openRequest') }}</OpenableLink>
      <UiButton v-if="may('follow')" variant="primary" @click="$emit('follow')">{{ word('followDo') }}</UiButton>
      <UiButton v-if="may('accept')" variant="secondary" @click="$emit('accept')">{{ word('acceptDo') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.answer p { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.answer .answer__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.answer__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
