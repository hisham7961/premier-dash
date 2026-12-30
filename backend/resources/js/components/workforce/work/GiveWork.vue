<script setup>
/*
 * Giving work to an employee, a colleague or a department: who, what, and whatever the kind of work needs before it
 * begins. Any page opens it, with somebody chosen already:
 *
 *     <GiveWork v-if="isGiving" to="d12" @close="isGiving = false" @done="(order) => …" />
 *
 * Without `done` it leads to the work that was given. The same work asked for twice is one, and is said to be there.
 */
import { computed, getCurrentInstance, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import ActDialog from '../../legal/ActDialog.vue';
import ChooseWho from '../shared/ChooseWho.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import FormFields from '../../legal/FormFields.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import WaysOut from '../shared/WaysOut.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { openWith, sendable, stillNeeded } from '../../../lib/formFields.js';
import { formatList } from '../../../lib/format.js';
import { boxesOf, orderFrom } from '../../../lib/workforce/work.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useNeeded } from '../../../composables/useNeeded.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWorkforceApi, useWorkforceView } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** Who does it, `d12` or `u7`, where that is settled. It can be changed. */
    to: { type: String, default: null },
    /** Work of another center that is given here: `{ id, title }`. It stays the same task there. */
    task: { type: Object, default: null },
    /** What else goes with it: `{ parent: 4 }` for a part of other work, `{ project: 2 }`, `{ results_of: [7] }`. */
    about: { type: Object, default: () => ({}) },
    /** The name of the work it is a part of. */
    partOf: { type: String, default: null },
    /** What is known already: `{ purpose, method, title, due_on }`. */
    held: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.give.${key}`, values);
const office = useWorkforceApi();
const view = useWorkforceView();
const router = useRouter();
const opens = useOpenable();
const isHeard = Boolean(getCurrentInstance()?.vnode.props?.onDone);
const { busy, refusals, run, forget } = useAct();
/** One press sent twice, or once more after the connection broke, is one piece of work. */
const key = `web-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;

const people = ref(null);
const state = ref('loading');
const who = ref(props.to);
/** `who` until somebody is chosen or it is left open, then `what`. */
const step = ref(props.to === null ? 'who' : 'what');
const methods = ref([]);
const departments = ref([]);
const errors = ref({});

const chosen = computed(() => people.value?.find(({ id }) => id === who.value) ?? null);
const isPerson = computed(() => who.value?.startsWith('u') === true);
const named = (row) => inLocale(row, 'name', locale.value);
const method = computed(() => (isPerson.value ? null : methods.value.find((one) => one.key === values.value.method) ?? null));
const companies = computed(() => (view.office.value?.kind === 'group' ? view.office.value.companies : []));
const options = (names, of) => names.map((value) => ({ value, label: t(`workforce.work.${of}.${value}`) }));

const kinds = computed(() => [{ value: '', label: word('byWords') }, ...methods.value.map((one) => ({ value: one.key, label: one.is_ready ? named(one) : word('notReady', { name: named(one) }) }))]);
const first = computed(() => [
    { key: 'purpose', type: 'long', label: word('what'), hint: word('whatHint'), required: true },
    ...(!isPerson.value && methods.value.length > 0 ? [{ key: 'method', type: 'choice', label: word('kind'), hint: word('kindHint'), options: kinds.value, placeholder: word('byWords'), wide: true }] : []),
]);
const asked = computed(() => boxesOf(method.value?.fields, locale.value));
const when = computed(() => [
    { key: 'due_on', type: 'date', label: word('due') },
    { key: 'priority', type: 'choice', label: word('priority'), options: options(['low', 'normal', 'high', 'urgent'], 'priority'), start: 'normal' },
    ...(who.value === null && departments.value.length > 0 ? [{ key: 'department', type: 'choice', label: word('department'), options: departments.value.map((one) => ({ value: String(one.value), label: named(one) })), wide: true }] : []),
]);
const colleagues = computed(() => (people.value ?? []).filter(({ being }) => being === 'human'));
const byName = (rows) => rows.map((one) => ({ value: one.id, label: asWritten(named(one)) }));
const more = computed(() => [
    ...(props.task === null ? [{ key: 'title', type: 'text', label: word('name'), hint: word('nameHint'), wide: true }] : []),
    { key: 'result', type: 'text', label: word('result'), hint: word('resultHint'), wide: true },
    { key: 'period_from', type: 'date', label: word('from') }, { key: 'period_to', type: 'date', label: word('to') },
    ...(companies.value.length > 1 ? [{ key: 'companies', type: 'several', label: word('companies'), options: companies.value.map((one) => ({ value: String(one.id), label: asWritten(named(one)) })) }] : []),
    { key: 'responsible', type: 'choice', label: word('responsible'), hint: word('responsibleHint'), options: byName(colleagues.value) },
    { key: 'reviewer', type: 'choice', label: word('reviewer'), options: byName(colleagues.value.filter((one) => one.may_review && one.id !== who.value)) },
    { key: 'risk', type: 'choice', label: word('risk'), options: options(['routine', 'moderate', 'sensitive'], 'risk'), start: 'routine' },
    { key: 'detail', type: 'long', label: word('detail') },
]);
const fields = computed(() => [...first.value, ...asked.value, ...when.value, ...more.value]);
const values = ref(reactive({ method: '', ...props.held }));
const { errors: ofAsked, ask } = useNeeded(() => asked.value, values);
/** Boxes that come with another choice are empty, and what was typed in the others stays. */
watch(fields, (all) => { values.value = { ...openWith(all, props.held), ...values.value }; }, { immediate: true });

const title = computed(() => (props.task ? word('titleTask') : props.partOf ? t('workforce.work.acts.add_part') : chosen.value && step.value === 'what' ? word('titleTo', { name: asWritten(named(chosen.value)) }) : word('title')));

async function readMethods() {
    methods.value = [];
    if (isPerson.value) return;
    const mine = who.value;
    const { data } = await office.get('/methods', mine ? { to: mine } : {});
    if (mine === who.value) methods.value = data;
}

async function open() {
    state.value = 'loading';
    try {
        const [everybody, choices] = await Promise.all([office.get('/whom'), office.get('/choices'), readMethods()]);
        // Whether they can have work is told by `held`; how each stands otherwise is on their own page.
        people.value = everybody.data.map((one) => ({ ...one, state: null }));
        departments.value = choices.data.department ?? [];
        // One who is not there, or cannot have work now, is not taken over in silence.
        if (who.value !== null && (chosen.value === null || chosen.value.held)) step.value = 'who';
        state.value = 'ready';
    } catch (error) {
        state.value = error.status === 0 ? 'offline' : error.status === 403 ? 'forbidden' : 'error';
    }
}
onMounted(open);

async function settle(id) {
    who.value = id;
    step.value = 'what';
    forget();
    await run(readMethods);
}

async function send() {
    if (step.value === 'who') {
        if (chosen.value && !chosen.value.held) await settle(who.value);

        return;
    }
    errors.value = String(values.value.purpose ?? '').trim() === '' ? { purpose: word('whatMissing') } : {};
    const lacks = stillNeeded(asked.value, values.value);
    ask();
    refusals.value = lacks.length > 0 ? [t('legal.form.needed', { fields: formatList(lacks, locale.value) })] : [];
    if (Object.keys(errors.value).length > 0 || lacks.length > 0) return;

    let answer = null;
    const body = orderFrom(sendable(fields.value, values.value), { to: who.value, task: props.task, about: props.about, method: method.value, companies: companies.value, resultMeant: word('resultMeant'), key });
    if (!await run(async () => { answer = await office.post('/orders', body); })) return;

    useUiStore().toast(word(answer.meta?.stood_there ? 'stoodThere' : 'given'), answer.meta?.stood_there ? 'info' : 'success');
    emit('done', answer.data);
    emit('close');
    if (!isHeard && opens(answer.data.to)) router.push(answer.data.to);
}
</script>

<template>
  <ActDialog open size="lg" :title="title" :about="partOf" :action="word(step === 'who' ? 'next' : 'send')" :busy="busy" :refusals="refusals" :missing="step === 'who' && (!chosen || Boolean(chosen.held))" :disabled="state !== 'ready'" @close="emit('close')" @done="send">
    <StateBlock v-if="state !== 'ready'" :state="state" :rows="4" @retry="open" />
    <template v-else-if="step === 'who'">
      <ChooseWho v-model="who" :legend="word('whoLegend')" :people="people" />
      <p class="later"><UiButton size="sm" variant="ghost" @click="settle(null)">{{ word('later') }}</UiButton></p>
    </template>
    <div v-else class="give">
      <div class="give__who">
        <WhoLine v-if="chosen" :who="chosen" :size="36" plain />
        <p v-else class="give__note">{{ word('nobodyYet') }}</p>
        <UiButton size="sm" @click="step = 'who'">{{ word(chosen ? 'change' : 'who') }}</UiButton>
      </div>
      <p v-if="task" class="give__note"><bdi v-if="task.title">{{ task.title }}</bdi> {{ word('task') }}</p>
      <FormFields v-model="values" :fields="first" :errors="errors" />
      <p v-if="who?.startsWith('d') && methods.length === 0 && !busy" class="give__note">{{ word('nothingFits') }}</p>
      <div v-if="method" class="give__kind">
        <p>{{ inLocale(method, 'for', locale) }}</p>
        <SaidLines v-if="!method.is_ready" :said="method.why" tone="danger" />
        <WaysOut v-if="!method.is_ready" :ways="method.ways" />
        <FormFields v-if="asked.length > 0" v-model="values" :fields="asked" :errors="ofAsked" />
      </div>
      <FormFields v-model="values" :fields="when" />
      <FoldedPart :label="word('more')" :says="word('moreSays')"><FormFields v-model="values" :fields="more" /></FoldedPart>
    </div>
  </ActDialog>
</template>

<style scoped>
.give { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.give__who { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.give__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.give__kind { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface-sunken); border-radius: var(--radius-md); }
.give__kind > p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.later { margin: var(--space-2) 0 0; }
</style>
