<script setup>
/*
 * One message in whole: its words, the records it points to as far as they are this reader's, what a request
 * became, and for whoever wrote it, who was told and who opened it. "Told" stands there only where a notice was.
 */
import { computed } from 'vue';
import CameOut from './CameOut.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import MessageHead from './MessageHead.vue';
import OpenableName from '../../OpenableName.vue';
import RefList from './RefList.vue';
import WhoFace from '../shared/WhoFace.vue';
import StateMark from '../shared/StateMark.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    message: { type: Object, required: true },
    /** Read by itself, with the face of whoever wrote it. */
    faced: Boolean,
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const asked = computed(() => props.message.asked);
const told = computed(() => props.message.told ?? []);
const howFar = ({ person, told_at: at, read_at: read }) => word(read ? 'read' : at ? 'told' : 'inTheInbox', { name: asWritten(person ?? t('workforce.parts.nobody')), when: formatDateTime(read ?? at, locale.value) });
</script>

<template>
  <li class="whole" :class="{ 'whole--faced': faced }">
    <div class="whole__head"><WhoFace v-if="faced && message.from" :who="message.from" :size="52" /><MessageHead :message="message" /></div>
    <p class="whole__words" :class="{ 'whole__words--gone': message.words === null }"><bdi>{{ message.words ?? word('wordsGone') }}</bdi></p>
    <RefList :refs="message.refs" />
    <div v-if="asked" class="whole__asked">
      <p class="whole__line"><span>{{ word('becameWork') }}</span><OpenableName v-if="asked.title" :to="asked.to ?? null"><bdi>{{ asked.title }}</bdi></OpenableName><span v-else>{{ word('closedWork') }}</span></p>
      <p v-if="asked.stage" class="whole__line"><StateMark of="order" :state="asked.stage" :why="saidIn(asked.why, locale)" /><span v-if="asked.due_on">{{ isolateFigures(t('workforce.parts.order.due', { day: formatDate(asked.due_on, locale) })) }}</span></p>
      <template v-if="asked.came_out"><h3>{{ word('itsAnswer') }}</h3><CameOut :came="asked.came_out" /></template>
    </div>
    <FoldedPart v-if="told.length > 0" :label="isolateFigures(tn('workforce.talk.message.inboxes', told.length))"><ul class="whole__told"><li v-for="(one, i) in told" :key="i">{{ isolateFigures(howFar(one)) }}</li></ul></FoldedPart>
  </li>
</template>

<style scoped>
.whole { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4) 0; }
.whole p { margin: 0; }
.whole h3 { margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; }
.whole__words { max-width: 68ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.whole__words--gone { color: var(--text-muted); }
.whole__asked { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); }
.whole__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.whole__told { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.whole__head { display: flex; align-items: center; gap: var(--space-3); }
.whole--faced { gap: var(--space-5); }
</style>
