<script setup>
/*
 * An employee is promoted, moved, paused, retired, brought back or sent to another company. It is read afresh, what
 * the move would change is asked of the server and shown before anything is done, and the reason is kept with it.
 * Whatever it has in hand goes to somebody first, and whom it reviews, manages and leads to another employee, so that
 * nothing is lost.
 */
import { computed, reactive, ref, watch } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import AdviceReasons from '../quality/AdviceReasons.vue';
import FormFields from '../../legal/FormFields.vue';
import MoveChanges from './MoveChanges.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import { ENDS, PLACE, PROMOTION, TRANSFER, isAsked, isEmployee, questionOf, requestOf, whoOf } from '../../../lib/workforce/staff.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { sendable } from '../../../lib/formFields.js';
import { useForm } from '../../../composables/useForm.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const props = defineProps({
    /** The number of the employee in this office. */
    deployment: { type: Number, required: true },
    /** `place`, `promotion`, `transfer`, or the state it is to have. */
    to: { type: String, required: true },
    /** What is chosen already, as where somebody was carried on a plan: `{ department_id, manager, reviewer, responsible }`. */
    given: { type: Object, default: () => ({}) },
    /** What speaks for it, where an advice led here: a sentence each. It stands beside the form and is the first word of its reason. */
    because: { type: Array, default: () => [] },
    /** Who it is, where the page that opens it knows: `{ name, name_ar }`. The title has the name before the employee is read. */
    who: { type: Object, default: null },
});
/** `done` once the server has done it, with its answer. */
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const store = useWorkforceStore();
const office = useWorkforceApi();
const word = (key, values) => t(`workforce.parts.move.${key}`, values);
const own = (one, key = 'name') => inLocale(one, key, locale.value);

const read = useWorkforceResource((ask) => Promise.all([ask(`/deployments/${props.deployment}`), ask('/organisation')]).then(([one, tree]) => ({ one: one.data, tree: tree.data })));
const one = computed(() => read.data.value?.one ?? null);
const ends = computed(() => ENDS.includes(props.to));
/** Whom somebody can be put under or give their work to: everybody who reaches the office, the employee itself aside. */
const others = computed(() => (read.data.value?.tree.nodes ?? []).filter((who) => who.id !== `d${props.deployment}` && who.reaches_the_office)
    .map((who) => ({ value: who.id, label: [own(who), own(who, 'title')].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ') })));
const people = computed(() => others.value.filter(({ value }) => !isEmployee(value)));
const employees = computed(() => others.value.filter(({ value }) => isEmployee(value)));
/** Whether the server asks who reviews in its place. Whom it manages goes to the one above where nobody is named. */
const needsAnHeir = computed(() => one.value?.to_review > 0 || (foreseen.data.value?.data.problems ?? []).includes('somebody_has_to_review_in_its_place'));
const choice = (key, options, more = {}) => ({ key, type: 'choice', label: word(`field.${key}`), options, ...more });

const fields = computed(() => {
    const reason = { key: 'reason', type: 'long', label: word('field.reason'), hint: word('reasonHint'), required: props.to !== PLACE };
    const stands = [one.value?.reviews, one.value?.manages, one.value?.leads].some((list) => list?.length > 0) || one.value?.to_review > 0;
    const hands = [
        ...(one.value?.in_hand > 0 ? [choice('successor', others.value, { required: true, wide: true, hint: word('successorHint') })] : []),
        ...(stands ? [choice('heir', employees.value, { required: needsAnHeir.value && !isEmployee(values.value.successor), wide: true, hint: word('heirHint'), ...(isEmployee(values.value.successor) ? { placeholder: word('heirUsual') } : {}) })] : []),
        ...(one.value?.open_orders > 0 ? [{ key: 'done', type: 'long', label: word('field.done'), hint: word('doneHint'), required: true }] : []),
    ];

    return ({
        [PLACE]: () => [choice('department_id', (read.data.value?.tree.departments ?? []).map((of) => ({ value: of.id, label: own(of) })), { wide: true }), choice('manager', others.value), choice('reviewer', others.value), choice('responsible', people.value), reason],
        [PROMOTION]: () => [
            { key: 'title', type: 'both', label: word('field.title') }, choice('level', [1, 2, 3, 4].map((n) => ({ value: n, label: t(`workforce.parts.level.names.${n}`) })), { hint: word('levelHint') }),
            ...(one.value?.department && !one.value.leads.some(({ id }) => id === one.value.department.id) ? [{ key: 'leads', type: 'yes_no', label: word('field.leads', { name: asWritten(own(one.value.department)) }) }] : []), reason,
        ],
        [TRANSFER]: () => [choice('office_id', store.offices.filter(({ id }) => id !== null && id !== store.openId).map((of) => ({ value: of.id, label: own(of) })), { required: true, wide: true }), ...hands, reason],
    }[props.to] ?? (() => [...(ends.value ? hands : []), reason]))();
});
const held = computed(() => (one.value === null ? {} : {
    ...(props.to === PLACE ? { department_id: one.value.department?.id, manager: whoOf(one.value.manager)?.id, reviewer: whoOf(one.value.reviewer)?.id, responsible: whoOf(one.value.responsible)?.id } : {}),
    ...(props.to === PROMOTION ? { title: one.value.title, title_ar: one.value.title_ar, level: one.value.level } : {}),
}));

/** All of it that is not as it was: the rest is not sent, and so not changed by somebody who only looked. */
const changed = (body) => Object.fromEntries(Object.entries(body).filter(([key, value]) => String(value ?? '') !== String(held.value[key] ?? '')));

const left = ref([]);
async function send(body) {
    const asked = changed(body);
    left.value = [];
    if (ends.value && one.value.open_orders > 0) {
        const { data } = await office.post(`/deployments/${props.deployment}/hand-over`, { to: asked.successor, reviews: asked.heir || asked.successor, done: asked.done });
        left.value = data.left.map(({ order, why }) => `${own(order, 'title') ?? word('closedWork')}: ${why.map((reason) => saidIn(reason, locale.value)).join(' ')}`);
        if (left.value.length > 0) return null;
    }
    const [method, path, act] = requestOf(props.deployment, props.to, asked, one.value.lock_version);
    const answer = await office[method](path, act).catch(async (error) => {
        // What stands now is read behind what was typed, and the next press is about that.
        if (error.status === 409) await read.load();
        throw error;
    });
    emit('done', answer);

    return answer;
}
const form = useForm(reactive({ fields, held, send, said: null }));
const { values, errors, busy, refusals, submit } = form;
watch(one, (is, was) => {
    if (is === null || was !== null) return;
    form.open();
    if (props.because.length > 0) values.value.reason = props.because.join('\n');
    Object.assign(values.value, Object.fromEntries(Object.entries(props.given).map(([key, value]) => [key, value === null ? '' : String(value)])));
});

/** What the boxes say, a moment after the last letter: each question is one of the server. */
const asked = ref({});
let wait = null;
watch(values, () => {
    clearTimeout(wait);
    wait = setTimeout(() => {
        const { reason, done, ...rest } = one.value === null ? {} : changed(sendable(fields.value, values.value, held.value));
        asked.value = rest;
    }, 250);
}, { deep: true });
const foreseen = useWorkforceResource((ask) => ask(`/deployments/${props.deployment}/moves`, questionOf(props.to, asked.value)), {
    also: () => JSON.stringify(asked.value), ready: () => one.value !== null && isAsked(props.to, asked.value),
});
const back = computed(() => (one.value?.state === 'suspended' && ['active', 'limited'].includes(props.to) ? 'back' : null));
const kind = computed(() => back.value ?? (['suspended', 'retired', 'draft', PLACE, PROMOTION, TRANSFER].includes(props.to) ? props.to : 'other'));

/** Who goes where, as far as it is chosen: the title follows the box that decides. */
const title = computed(() => {
    const name = asWritten(own(one.value ?? props.who ?? {}) ?? '');
    const from = asWritten(own(one.value?.department ?? {}) ?? '');
    const chosen = (key) => fields.value.find((field) => field.key === key)?.options.find(({ value }) => String(value) === String(values.value[key] ?? ''))?.label;
    if (props.to === TRANSFER && chosen('office_id')) return word('title.transferTo', { name, to: asWritten(chosen('office_id')) });
    if (props.to !== PLACE || one.value === null) return word(`title.${kind.value}`, { name });
    const to = String(values.value.department_id ?? '') === String(held.value.department_id ?? '') ? null : chosen('department_id');
    if (!to) return from ? word('title.placeFrom', { name, from }) : word('title.place', { name });

    return word(from ? 'title.placeFromTo' : 'title.placeTo', { name, from, to: asWritten(to) });
});
</script>

<template>
  <ActDialog
    open size="lg" :danger="to === 'retired'" :title="title" :body="word(`body.${kind}`)" :action="word(`act.${kind}`)"
    :busy="busy" :disabled="one === null" :refusals="[...refusals, ...left]" @close="$emit('close')" @done="submit"
  >
    <ResourceState :resource="read" :rows="3">
      <div class="moving">
        <p v-if="to === TRANSFER" class="moving__or">{{ word('or.transfer') }} <OpenableLink v-if="one?.kind === 'dedicated'" :to="`/workforce/studio/new?from=copy:${deployment}&kind=shared`">{{ word('or.transferWay') }}</OpenableLink></p>
        <AdviceReasons v-if="because.length > 0" :reasons="because" />
        <FormFields v-model="values" :fields="fields" :errors="errors" />
        <section v-if="isAsked(to, asked)" class="moving__told" :aria-label="word('changes')" aria-live="polite">
          <h3>{{ word('changes') }}</h3>
          <ResourceState :resource="foreseen" :rows="2"><MoveChanges v-if="foreseen.data.value" :told="foreseen.data.value.data" :handed="Boolean(asked.successor || asked.heir)" /></ResourceState>
        </section>
      </div>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.moving { display: grid; gap: var(--space-4); }
.moving__or { margin: 0; max-width: 70ch; line-height: var(--leading-body); color: var(--text); }
.moving__or a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.moving__told { display: grid; gap: var(--space-2); }
.moving__told h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
