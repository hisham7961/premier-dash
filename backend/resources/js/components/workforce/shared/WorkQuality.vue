<script setup>
/*
 * How one piece of work stood its checks and who looked at it: every result it had, why one was sent back and what
 * came after. A page places it and nothing more:
 *
 *     <WorkQuality :order="4" :called="title" />                 the whole way of a piece of work
 *     <WorkQuality :order="4" :called="title" :result="9" />     one of its results alone
 *
 * It asks by itself, is a region of the page with all its states, and holds the two acts that belong to it:
 * asking for a second look, and saying what came of the work.
 */
import { computed } from 'vue';
import CheckRows from './CheckRows.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import WayOfResult from '../quality/WayOfResult.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The number of the order. */
    order: { type: [Number, String], required: true },
    /** The number of one of its results, where the page is about that one. */
    result: { type: [Number, String], default: null },
    /** The name of the work, for the windows of the two acts. */
    called: { type: String, default: null },
});
/** Something was asked for or said: the page may read its record again. */
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.way.${key}`, values);
const api = useWorkforceApi();
const way = useWorkforceResource((ask) => ask(`/orders/${props.order}/quality`), { also: () => props.order });
const told = computed(() => way.data.value?.data ?? null);
/** The last one first: it is the one that counts or waits. */
const results = computed(() => (told.value?.results ?? []).filter(({ id }) => props.result === null || id === Number(props.result)).reverse());
const may = (act) => told.value?.may.includes(act) === true;
/** What counts is what may be looked at again. While somebody has it before them, nobody else is asked. */
const takesALook = (one) => may('ask_for_a_look') && one.state === 'passed' && !one.reviews.some(({ state }) => state.code === 'waiting');
/** The day on which what was expected of it is to be looked at. */
const lookOn = computed(() => (told.value?.order.look_on ? word('lookOn', { day: formatDate(told.value.order.look_on, locale.value) }) : null));

const dialog = useDialog(() => { way.load(); emit('changed'); });
const askForALook = (one) => dialog.ask({
    title: word('lookTitle'), about: props.called, body: word('lookBody'), action: word('look'), said: word('lookAsked'), fields: [],
    send: () => api.post(`/quality/results/${one.id}/look`, {}),
});
const sayOutcome = () => dialog.ask({
    title: word('outcomeTitle'), about: props.called, note: told.value.order.expected_outcome ?? null, body: word('outcomeBody'), action: word('outcome'), said: word('outcomeSaid'),
    fields: [
        { key: 'verdict', type: 'choice', label: word('outcomeWhich'), options: told.value.outcomes.map((one) => ({ value: one.code, label: saidIn(one, locale.value) })), required: true },
        { key: 'note', type: 'long', label: word('outcomeNote'), hint: word('outcomeHint'), required: true },
    ],
    send: (body) => api.post(`/orders/${props.order}/outcome`, body),
});
</script>

<template>
  <WorkforceRegion :title="word('title')" :resource="way" :is-empty="() => results.length === 0 && told.before.length === 0" :empty="word('none')">
    <template v-if="may('say_outcome')" #actions><UiButton size="sm" @click="sayOutcome">{{ word('outcome') }}</UiButton></template>
    <div v-if="told" class="way">
      <p v-if="lookOn" class="way__note">{{ isolateFigures(lookOn) }}<template v-if="told.order.expected_outcome">{{ ' ' }}<bdi>{{ told.order.expected_outcome }}</bdi></template></p>
      <WayOfResult v-for="one in results.slice(0, 1)" :key="one.id" :result="one" :leads="result === null" :looks="takesALook(one)" @look="askForALook(one)" />
      <p v-if="results.length === 0" class="way__note">{{ word('noResult') }}</p>
      <FoldedPart v-if="results.length > 1" :label="isolateFigures(tn('workforce.quality.way.earlier', results.length - 1))">
        <div class="way"><WayOfResult v-for="one in results.slice(1)" :key="one.id" :result="one" leads /></div>
      </FoldedPart>
      <FoldedPart v-if="told.before.length > 0 && result === null" :label="word('before')"><CheckRows :checks="told.before" /></FoldedPart>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.way { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.way__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
