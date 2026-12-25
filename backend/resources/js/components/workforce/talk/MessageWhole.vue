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
import StateMark from '../shared/StateMark.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ message: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const asked = computed(() => props.message.asked);
const told = computed(() => props.message.told ?? []);
const howFar = ({ person, told_at: at, read_at: read }) => word(read ? 'read' : at ? 'told' : 'inTheInbox', { name: asWritten(person ?? t('workforce.parts.nobody')), when: formatDateTime(read ?? at, locale.value) });
</script>

<template>
  <li class="whole">
    <MessageHead :message="message" />
    <p class="whole__words" :class="{ 'whole__words--gone': message.words === null }" dir="auto">{{ message.words ?? word('wordsGone') }}</p>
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
.whole { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; padding: 18px 0; border-block-end: 1px solid var(--border); }
.whole:last-child { border-block-end: 0; }
.whole p { margin: 0; }
.whole h3 { margin: 6px 0 0; font-size: 14px; font-weight: 600; }
.whole__words { max-width: 68ch; font-size: 15.5px; line-height: 1.8; color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.whole__words--gone { color: var(--text-muted); }
.whole__asked { display: grid; gap: 6px; padding: 12px 14px; background: var(--surface-sunken); border-radius: var(--radius-md); }
.whole__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; font-size: 14px; line-height: 1.7; color: var(--text-muted); overflow-wrap: anywhere; }
.whole__told { display: grid; gap: 2px; margin: 0; padding: 0; list-style: none; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
