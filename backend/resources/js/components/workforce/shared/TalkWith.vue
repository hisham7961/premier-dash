<script setup>
/*
 * The talk with one AI employee, wherever they are met: on their page, beside their work, in the picture of the office.
 *
 *     <TalkWith :employee="12" @given="(order) => …" @speaking="(isSpeaking) => …" />
 *
 * It is the one conversation of the product, about this employee. They answer out of their records: what they work on,
 * what holds it up, what came out and what that rests on. Anything else is offered as work and given only after a
 * press. `speaking` says while this device reads an answer aloud, so that a face can move with it.
 */
import { computed, ref, watch } from 'vue';
import AskingTalk from '../../AskingTalk.vue';
import CameOut from '../talk/CameOut.vue';
import FirstFew from '../../FirstFew.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import GiveWork from '../work/GiveWork.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import StateMark from './StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhatIsHeard from '../talk/WhatIsHeard.vue';
import WhoLine from './WhoLine.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { canRecord } from '../../../lib/voice.js';
import { capabilities } from '../../../lib/aiCapabilities.js';
import { conversations } from '../../../api/endpoints.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { written } from '../../../lib/workforce/cost.js';
import { useAsking } from '../../../composables/useAsking.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDictation } from '../../../composables/useDictation.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The number of the deployment: 12 of `d12`. */
    employee: { type: Number, required: true },
    /** The page says who it is already. */
    plain: { type: Boolean, default: false },
    /** Without what stands beside the talk, where the page shows the work itself. */
    alone: { type: Boolean, default: false },
    /** It lies on a piece of the page and has no ground of its own. */
    bare: { type: Boolean, default: false },
});
const emit = defineEmits(['given', 'speaking']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.with.${key}`, values);
const mayAsk = useAuthStore().can('ai.use');

const read = useWorkforceResource((ask) => ask(`/employees/${props.employee}/talk`), { also: () => props.employee });
const place = computed(() => read.data.value?.data ?? null);
const who = computed(() => place.value?.who ?? null);
const name = computed(() => asWritten(inLocale(who.value, 'name', locale.value)));
const isMine = computed(() => place.value?.context.kind === 'workforce_assistant');
const mayGive = computed(() => place.value?.may.includes('give_work') === true);

const subject = computed(() => (place.value === null || !mayAsk ? null : { kind: place.value.context.kind, id: place.value.context.id }));
const earlier = useWorkforceResource((_, signal) => conversations.list({ about: `${subject.value.kind}:${subject.value.id}` }, signal), { ready: () => subject.value !== null, also: () => subject.value?.id });
const asking = useAsking(subject, { answered: () => { earlier.load(); } });
const { messages, conversation, question, sending, speaking, goOn, startAgain } = asking;
watch(speaking, (now) => emit('speaking', now !== null));

const listens = computed(() => mayAsk && capabilities.value?.voice?.input === true && canRecord());
const mayListen = computed(() => listens.value && !sending.value);
const dictation = useDictation(question, { mayListen, maxSeconds: () => capabilities.value?.voice?.max_seconds });

const starts = computed(() => (isMine.value ? ['waits', 'messages', 'meetings', 'doing'] : ['doing', 'held', 'results', 'evidence', ...(place.value?.cost ? ['cost'] : [])]).map((key) => ({ key, says: word(`ask.${key}`) })));
function put(words) {
    question.value = words;
    asking.ask();
}
/** An earlier one that was opened last, so that it can be fetched again where that failed. */
let wanted = null;
function open(id) {
    wanted = id;
    goOn(id);
}
const before = computed(() => (earlier.data.value?.data ?? []).filter(({ id }) => id !== conversation.value?.id));

const cost = computed(() => {
    const its = place.value?.cost ?? null;
    if (its === null) return null;
    const lines = [['actual', 'charged'], ['estimated', 'estimated']].flatMap(([from, key]) => its[from].filter(({ amount }) => Number(amount) !== 0).map(({ amount, currency }) => word(key, { amount: written(amount, currency, locale.value) })));

    return its.unknown ? [...lines, word('costUnknown')] : lines.length > 0 ? lines : [word('costNone')];
});
const isGiving = ref(false);
function given(order) {
    emit('given', order);
    read.load();
}
</script>

<template>
  <ResourceState :resource="read" :rows="5">
    <div v-if="place" class="talk" :class="{ 'talk--bare': bare }">
      <div class="talk__with" :class="{ 'talk__with--alone': alone }">
        <section class="talk__main">
          <header v-if="!plain" class="talk__who"><WhoLine :who="who" :size="44" /></header>
          <p v-if="!mayAsk" class="talk__note">{{ word('notPermitted') }}</p>
          <AskingTalk v-else :asking="asking" :placeholder="word('placeholder', { name })" :gone="{ title: word('gone'), body: word('goneBody') }" :dictation="dictation" :hears="mayListen" @again="open(wanted)">
            <template #start>
              <div v-if="!sending" class="talk__start">
                <p>{{ word(isMine ? 'beginMine' : 'begin', { name }) }}</p>
                <ul><li v-for="one in starts" :key="one.key"><UiButton size="sm" @click="put(one.says)">{{ one.says }}</UiButton></li></ul>
              </div>
            </template>
          </AskingTalk>
          <WhatIsHeard v-if="mayAsk" :listens="listens" reads />
          <p v-if="messages.length > 0" class="talk__foot"><UiButton size="sm" variant="ghost" @click="startAgain()">{{ word('another') }}</UiButton></p>
          <FoldedPart v-if="before.length > 0" :label="isolateFigures(tn('workforce.talk.with.earlier', before.length))">
            <ul class="talk__before"><li v-for="one in before" :key="one.id"><button type="button" @click="open(one.id)"><bdi>{{ one.title_withheld ? t('assistant.titleWithheld') : one.title || t('assistant.untitled') }}</bdi><span v-if="one.last_message_at">{{ isolateFigures(formatDateTime(one.last_message_at, locale)) }}</span></button></li></ul>
          </FoldedPart>
        </section>

        <aside v-if="!alone" class="talk__side">
          <template v-for="part in ['doing', 'held_up', 'done']" :key="part">
            <section v-if="part === 'doing' || place[part].length > 0 || place.has_more.includes(part)">
              <h3>{{ word(`parts.${part}`) }}</h3>
              <p v-if="place[part].length === 0" class="talk__note">{{ word(place.has_more.includes(part) ? 'closedNow' : 'nothingNow') }}</p>
              <FirstFew v-slot="{ rows }" :rows="place[part]" :most="part === 'done' ? 2 : 4">
                <ul class="talk__work">
                  <li v-for="one in rows" :key="one.id">
                    <OpenableName :to="(part === 'done' && one.came_out?.to) || one.to"><bdi>{{ one.title }}</bdi></OpenableName>
                    <CameOut v-if="part === 'done' && one.came_out" :came="{ ...one.came_out, to: null }" brief />
                    <p v-else><StateMark of="order" :state="one.stage" :why="saidIn(one.why, locale)" /><span v-if="one.due_on">{{ isolateFigures(t('workforce.parts.order.due', { day: formatDate(one.due_on, locale) })) }}</span></p>
                  </li>
                </ul>
              </FirstFew>
            </section>
          </template>
          <section v-if="cost"><h3>{{ word('parts.cost') }}</h3><p v-for="line in cost" :key="line" class="talk__note">{{ isolateFigures(line) }}</p></section>
          <!-- A page that says who it is about has this act at its head. -->
          <UiButton v-if="mayGive && !isMine && !plain" size="sm" @click="isGiving = true">{{ t('workforce.work.give.open') }}</UiButton>
          <p v-else-if="!mayGive && place.why_not" class="talk__note">{{ saidIn(place.why_not, locale) }}</p>
        </aside>
      </div>
      <GiveWork v-if="isGiving" :to="who.id" @close="isGiving = false" @done="given" />
    </div>
  </ResourceState>
</template>

<style scoped>
/* It is as wide as the place it is put in, and not as the screen. */
.talk { container-type: inline-size; min-width: 0; }
.talk__with { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.talk__main { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.talk__who { padding-block-end: var(--space-4); border-block-end: 1px solid var(--border); }
.talk__start p { max-width: 60ch; margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.talk__start ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.talk__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.talk__foot { margin: 0; }
.talk--bare .talk__main { gap: var(--space-4); padding: 0; background: none; border-radius: 0; }
/* The question is written at the foot of the piece, however high what stands beside it makes it. */
.talk--bare, .talk--bare .talk__with { display: grid; align-items: stretch; }
.talk--bare .talk__main { grid-template-rows: 1fr; }
.talk--bare .talk__main > :deep(.asking) { grid-template-rows: 1fr; align-content: stretch; }
.talk--bare :deep(.asking__turns) { align-content: start; }
.talk--bare .talk__start p { max-width: 34ch; margin-block-end: var(--space-5); font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.talk__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); justify-items: start; }
.talk__side section { width: 100%; }
.talk__side h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.talk__work { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.talk__work li { display: grid; gap: var(--space-1); }
.talk__work p { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.talk__before { margin: 0; padding: 0; list-style: none; }
.talk__before button { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3); width: 100%; min-height: 44px; padding: var(--space-2) 0; border: 0; background: none; font: inherit; font-size: var(--type-1); text-align: start; color: var(--brand-ink); cursor: pointer; }
.talk__before span { font-size: var(--type-1); color: var(--text-muted); }
@container (max-width: 480px) { /* The question is written at the foot of the piece, however high what stands beside it makes it. */
.talk--bare, .talk--bare .talk__with { display: grid; align-items: stretch; }
.talk--bare .talk__main { grid-template-rows: 1fr; }
.talk--bare .talk__main > :deep(.asking) { grid-template-rows: 1fr; align-content: stretch; }
.talk--bare :deep(.asking__turns) { align-content: start; }
.talk--bare .talk__start p { font-size: var(--type-4); } }
@container (min-width: 820px) { .talk__with:not(.talk__with--alone) { grid-template-columns: minmax(0, 1fr) minmax(280px, 340px); } }
</style>
