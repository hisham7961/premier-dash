<script setup>
/* More people for a meeting, or another employee with something to find out. */
import { onMounted, ref } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import AskWho from './AskWho.vue';
import StateBlock from '../../StateBlock.vue';
import { isAnEmployee, numberOf } from '../../../lib/workforce/talk.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** What the meeting is about. */
    about: { type: String, default: null },
    /** The ids of whoever is asked already. */
    there: { type: Array, required: true },
    /** Whether an AI employee can be asked now as well. */
    employees: { type: Boolean, default: true },
    /** `(body) => Promise` */
    send: { type: Function, required: true },
});
const emit = defineEmits(['close']);

const { t } = useI18n();
const word = (key) => t(`workforce.talk.call.${key}`);
const office = useWorkforceApi();
const { busy, refusals, run } = useAct();
const people = ref([]);
const state = ref('loading');
const who = ref([]);
const asked = ref({});

async function open() {
    state.value = 'loading';
    try {
        people.value = (await office.get('/whom')).data.filter(({ id }) => !props.there.includes(id) && (props.employees || !isAnEmployee(id)));
        state.value = 'ready';
    } catch (error) {
        state.value = error.status === 0 ? 'offline' : 'error';
    }
}
onMounted(open);

async function invite() {
    const chosen = (of) => who.value.filter((id) => isAnEmployee(id) === of);
    const body = {
        ...(chosen(false).length > 0 ? { people: chosen(false).map(numberOf) } : {}),
        ...(chosen(true).length > 0 ? { employees: chosen(true).map((id) => ({ id: numberOf(id), ...(asked.value[id]?.trim() ? { asked_for: asked.value[id].trim() } : {}) })) } : {}),
    };
    if (await run(() => props.send(body))) emit('close');
}
</script>

<template>
  <ActDialog open size="lg" :title="word('inviteTitle')" :about="about" :action="word('inviteDo')" :busy="busy" :refusals="refusals" :missing="who.length === 0" :disabled="state !== 'ready'" :holds="who.length > 0" @close="$emit('close')" @done="invite">
    <StateBlock v-if="state !== 'ready'" :state="state" :rows="4" @retry="open" />
    <AskWho v-else v-model="who" v-model:asked="asked" :people="people" />
  </ActDialog>
</template>
