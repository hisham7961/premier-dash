<script setup>
/*
 * The verdict of whoever may give it, under the result and its checks: what it is, what was found, and a note.
 * It says which result was read, so that one that came meanwhile is not judged unread; what was typed then stays.
 */
import { computed } from 'vue';
import PlainForm from '../../legal/PlainForm.vue';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** One review as its own page reads it. */
    review: { type: Object, required: true },
});
const emit = defineEmits(['given', 'changed']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.quality.give.${key}`);
const api = useWorkforceApi();
const optionsOf = (words) => words.map((one) => ({ value: one.code, label: saidIn(one, locale.value) }));
/** Between two results, of what came of it, and where nobody could decide, the reason is what is asked for. */
const asksWhy = ({ verdict }) => props.review.kind.code === 'third_look' || verdict === 'cannot_say';
const finds = ({ verdict }) => ['due', 'sample'].includes(props.review.kind.code) && verdict !== '' && verdict !== undefined && verdict !== 'cannot_say';

const fields = computed(() => [
    { key: 'verdict', type: 'choice', label: word('verdict'), options: optionsOf(props.review.verdicts), required: true },
    ...(props.review.level.code === 'qualified' ? [{ key: 'qualification', type: 'text', label: word('qualification'), hint: word('qualificationHint'), required: true }] : []),
    {
        key: 'findings', type: 'rows', startsEmpty: true, label: word('findings'), hint: word('findingsHint'), add: word('addFinding'), when: finds,
        of: [
            { key: 'issue', type: 'choice', label: word('issue'), options: optionsOf(props.review.choices.issues), required: true },
            { key: 'severity', type: 'choice', label: word('severity'), options: optionsOf(props.review.choices.severities), required: true },
            { key: 'said', type: 'long', label: word('said') },
            { key: 'task', type: 'yes_no', label: word('task') },
        ],
    },
    { key: 'note', type: 'long', label: word('note'), hint: word('noteHint'), when: (held) => !asksWhy(held) },
    { key: 'why', type: 'long', label: word('why'), required: true, when: asksWhy },
]);

async function send({ why, note, findings, ...body }) {
    try {
        return await api.post(`/quality/reviews/${props.review.id}/give`, {
            ...body, seen: props.review.lock_version, digest: props.review.digest, note: why ?? note ?? null, ...(findings?.length ? { findings } : {}),
        });
    } catch (error) {
        // It is another result by now, or somebody was quicker: what stands above has to be read again.
        if (error.status === 409) emit('changed');
        throw error;
    }
}
</script>

<template><PlainForm :about="review.id" :fields="fields" :action="word('act')" :said="word('done')" :send="send" @done="$emit('given')" /></template>
