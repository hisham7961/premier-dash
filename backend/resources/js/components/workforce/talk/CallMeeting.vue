<script setup>
/*
 * Calling a meeting: what it is about and for, then who is asked in and what each AI employee has to find out.
 * Nothing is sent before the last step, and nobody outside the office can be asked.
 */
import { computed, onMounted, ref } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import AskWho from './AskWho.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import FormFields from '../../legal/FormFields.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { keyOfAClick, meetingFrom } from '../../../lib/workforce/talk.js';
import { momentFrom } from '../../../lib/compliance.js';
import { openWith, sendable, stillNeeded } from '../../../lib/formFields.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useNeeded } from '../../../composables/useNeeded.js';
import { useRecords } from '../../../composables/useTalk.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** What it is about, where the page that opens it knows: `{ kind, id, name }`. */
    about: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.call.${key}`, values);
const office = useWorkforceApi();
const { busy, refusals, run, forget } = useAct();
const { records, subjects } = useRecords();
const key = keyOfAClick();

const people = ref([]);
const state = ref('loading');
const step = ref('what');
const who = ref([]);
const asked = ref({});

const isLater = ({ when }) => when === 'later';
const first = [
    { key: 'subject', type: 'text', label: word('subject'), required: true, wide: true },
    { key: 'aim', type: 'long', label: word('aim'), hint: word('aimHint'), required: true },
    { key: 'agenda', type: 'long', label: word('agenda'), hint: word('agendaHint') },
    { key: 'when', type: 'choice', label: word('when'), start: 'now', options: ['now', 'later'].map((value) => ({ value, label: word(`whens.${value}`) })) },
    { key: 'starts_at', type: 'moment', label: word('startsAt'), required: true, when: isLater },
    { key: 'kind', type: 'choice', label: word('kind'), start: 'work', options: ['work', 'review', 'planning'].map((value) => ({ value, label: t(`workforce.talk.meetingKinds.${value}`) })) },
    { key: 'keeps_words', type: 'yes_no', label: word('keeps'), hint: word('keepsHint'), start: 'no', wide: true },
];
const more = [
    ...(props.about === null ? [{ key: 'about', type: 'pick', label: word('about'), hint: word('aboutHint'), search: subjects }] : []),
    { key: 'evidence', type: 'rows', label: word('evidence'), hint: word('evidenceHint'), add: word('evidenceAdd'), startsEmpty: true, of: [{ key: 'ref', type: 'pick', label: word('record'), search: records }] },
    { key: 'minutes', type: 'number', label: word('minutes'), hint: word('minutesHint') },
    { key: 'pages', type: 'number', label: word('pages') },
];
const fields = [...first, ...more];
const values = ref(openWith(fields));
const { errors, ask } = useNeeded(() => fields, values);
const untouched = JSON.stringify(values.value);
/** Whether closing it would lose something. */
const isBegun = computed(() => step.value === 'who' || JSON.stringify(values.value) !== untouched);
const title = computed(() => (step.value === 'what' ? word('title') : word('titleWho', { subject: asWritten(values.value.subject) })));

async function open() {
    state.value = 'loading';
    try {
        people.value = (await office.get('/whom')).data;
        state.value = 'ready';
    } catch (error) {
        state.value = error.status === 0 ? 'offline' : error.status === 403 ? 'forbidden' : 'error';
    }
}
onMounted(open);

async function onwards() {
    if (step.value === 'what') {
        const lacks = stillNeeded(fields, values.value);
        ask();
        refusals.value = lacks.length > 0 ? [t('legal.form.needed', { fields: formatList(lacks, locale.value) })] : [];
        if (lacks.length === 0) step.value = 'who';

        return;
    }
    let answer = null;
    const form = sendable(fields, values.value);
    const about = props.about ? { about: `${props.about.kind}:${props.about.id}` } : {};
    if (!await run(async () => { answer = await office.post('/meetings', meetingFrom({ ...form, ...about }, { who: who.value, asked: asked.value, moment: momentFrom(form.starts_at), key })); })) return;
    emit('done', answer.data);
    emit('close');
}
function back() {
    forget();
    step.value = 'what';
}
</script>

<template>
  <ActDialog open size="lg" :holds="isBegun" :title="title" :action="word(step === 'what' ? 'next' : values.when === 'later' ? 'invite' : 'begin')" :busy="busy" :refusals="refusals" :missing="step === 'who' && who.length === 0" :disabled="state !== 'ready'" @close="$emit('close')" @done="onwards">
    <StateBlock v-if="state !== 'ready'" :state="state" :rows="4" @retry="open" />
    <template v-else-if="step === 'what'">
      <p v-if="about?.name" class="call__about">{{ word('isAbout', { name: asWritten(inLocale(about, 'name', locale)) }) }}</p>
      <FormFields v-model="values" :fields="first" :errors="errors" />
      <FoldedPart :label="word('more')"><FormFields v-model="values" :fields="more" /></FoldedPart>
    </template>
    <AskWho v-else v-model="who" v-model:asked="asked" :people="people" />
    <template #aside><UiButton v-if="step === 'who'" variant="ghost" @click="back">{{ word('back') }}</UiButton></template>
  </ActDialog>
</template>

<style scoped>
.call__about { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
