<script setup>
/* A case is opened as a draft, or the draft is corrected: what it is, before whom, and by when. */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { cases as api, legalWork, risks } from '../../../api/endpoints.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { calledApart } from '../../../lib/bilingual.js';
import { CASE_TYPES, CONTESTING, FORUMS, SIDES } from '../../../lib/legalCase.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { choices, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: null },
    /** The draft being corrected. Without one, a new case is opened. */
    draft: { type: Object, default: null },
    /** What a new case is already known to be, such as an objection to the decision on screen. */
    known: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { entityId } = useLegalEntity();

const places = useResource((signal) => risks.places(signal));
const people = useResource((signal) => legalWork.holders({ kind: 'risk_corrective_action', entity: entityId.value }, signal));
const others = useResource((signal) => api.list(entityId.value, {}, signal));
const register = useResource((signal) => risks.list(entityId.value, {}, signal));

watch(() => props.open, (open) => {
    if (open) [places, people, others, register].forEach((resource) => resource.load());
});

const named = (row) => titleOf(row, locale.value) ?? t('legal.risk.titleWithheld');

/** Decisions and penalties in one list: which of the two a contest names is for the server to keep. */
const contestable = computed(() => [
    ...(others.data.value?.data ?? [])
        .filter(({ id }) => id !== props.draft?.id)
        .map((one) => ({ value: `case:${one.id}`, label: t('legal.case.form.contestsCase', { kind: t(`legal.risk.caseType.${one.type}`), title: nameIn(named(one)) }) })),
    // A draft's link to a penalty is kept as it is: only which case it contests can be corrected.
    ...(props.draft ? [] : register.data.value?.data ?? [])
        .map((one) => ({ value: `risk:${one.id}`, label: t('legal.case.form.contestsPenalty', { title: nameIn(named(one)) }) })),
]);

const held = computed(() => {
    const one = props.draft ?? props.known;

    return { ...one, contests: one.contests_case_id ? `case:${one.contests_case_id}` : one.contests };
});

const fields = computed(() => [
    { key: 'type', type: 'choice', label: t('legal.case.form.kind'), options: choices(CASE_TYPES, t, 'legal.risk.caseType'), required: true },
    { key: 'posture', type: 'choice', label: t('legal.case.side'), options: choices(SIDES, t, 'legal.risk.casePosture'), required: true },
    { key: 'contests', type: 'choice', label: t('legal.case.form.contests'), hint: t('legal.case.form.contestsHint'), options: contestable.value, required: true, wide: true, when: ({ type }) => CONTESTING.includes(type) },
    { key: 'title', type: 'both', label: t('legal.case.form.title'), required: true },
    { key: 'description', type: 'bothLong', label: t('legal.case.form.about'), required: true },
    { key: 'forum', type: 'choice', label: t('legal.case.form.forum'), options: choices(FORUMS, t, 'legal.risk.caseForumKind'), required: true },
    { key: 'forum_name', type: 'text', label: t('legal.case.form.forumName'), required: true, when: ({ forum }) => forum !== '' && forum !== 'between_the_parties' },
    { key: 'counterparty', type: 'text', label: t('legal.case.form.counterparty') },
    { key: 'reference', type: 'text', label: t('legal.case.reference') },
    { key: 'action_deadline', type: 'date', label: t('legal.case.form.deadline'), hint: t('legal.case.form.deadlineHint') },
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.risk.place'), options: placeOptions(places.data.value?.data, locale.value) },
    { key: 'responsible_user_id', type: 'choice', label: t('legal.risk.form.responsible'), options: (people.data.value?.data ?? []).map((person) => ({ value: person.id, label: calledApart(person) })), placeholder: t('legal.risk.unassigned') },
]);

function send({ contests, ...body }) {
    const [kind, id] = String(contests ?? '').split(':');
    const payload = kind ? { ...body, [`contests_${kind}_id`]: Number(id) } : body;

    if (props.draft) {
        // A question the draft no longer raises takes its old answer with it.
        if (body.forum === 'between_the_parties') payload.forum_name = null;
        if (CONTESTING.includes(props.draft.type) && !CONTESTING.includes(body.type)) payload.contests_case_id = null;
    }

    return props.draft ? api.revise(entityId.value, props.draft.id, payload) : api.open(entityId.value, payload);
}
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :title="title ?? t(draft ? 'legal.case.form.revise' : 'legal.case.open')"
    :action="t(draft ? 'app.save' : 'legal.case.form.save')"
    :body="t('legal.case.form.intro')"
    :fields="fields"
    :held="held"
    :send="send"
    :said="draft ? null : t('legal.case.form.saved')"
    @close="emit('close')"
    @done="emit('done', $event.data)"
  />
</template>
