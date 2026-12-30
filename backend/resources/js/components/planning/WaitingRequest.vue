<script setup>
/*
 * A decision that waits for an answer, on the page of the thing it is about.
 *
 * It is the request that also stands in the list of approvals. Here it is answered by whoever has the
 * thing itself in front of them, which includes those who do not work in the compliance centre. What
 * they approve is what the server showed them: its fingerprint goes back with the answer, and another
 * one is refused.
 */
import { computed, ref } from 'vue';
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import { historyOf } from '../../lib/legalRequests.js';
import { isolateFigures } from '../figureText.js';
import { saidIn } from '../../lib/bilingual.js';
import { useAct } from '../../composables/useAct.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    /** The request as the server sends it beside the thing. */
    waiting: { type: Object, required: true },
    /**
     * `(answer, said) => Promise`, where the answer is `approved`, `refused` or `withdrawn`, and `said` is
     * the note with the fingerprint of what was read, as the server takes them.
     */
    send: { type: Function, required: true },
    /** The one form of the page (`useDialog`), for the reason of a refusal. */
    dialog: { type: Object, required: true },
    /** What is asked for, by name: the form that refuses it stands over the page and names it. More than one line where it takes two. */
    about: { type: [String, Array], required: true },
});
/** It was answered, or it may no longer be as the page has it. */
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, error, run } = useAct();

/** Which of the buttons was pressed, so that only that one shows it is working. */
const doing = ref(null);
const lines = computed(() => historyOf(props.waiting, { t, locale: locale.value }));
const whyNot = computed(() => (props.waiting.may_decide ? null : saidIn(props.waiting.why_not_yours, locale.value)
    ?? t(props.waiting.needs_somebody_else ? 'legal.approval.needsSomebodyElse' : 'legal.approval.notYours')));

/**
 * Refused, it may be that somebody else was quicker or that what was asked has moved. The page is read
 * again, and the reason stays beside what stands now.
 */
async function send(how, seen, note) {
    try {
        return await props.send(how, { note, seen_digest: seen });
    } catch (cause) {
        if ([404, 409, 422].includes(cause?.status)) emit('changed');
        throw cause;
    }
}

async function answer(how) {
    doing.value = how;

    if (await run(() => send(how, how === 'withdrawn' ? undefined : props.waiting.payload_digest))) {
        useUiStore().toast(t(`planning.${how}`), 'success');
        emit('changed');
    } else if (error.value?.status === 404) {
        // It leaves the page, and would take the reason with it.
        useUiStore().toast(refusals.value[0], 'danger');
    }
}

function refuse() {
    // What is refused is what was read when the form was opened, whatever is on the page beneath it by then.
    const seen = props.waiting.payload_digest;

    props.dialog.ask({
        title: t('planning.refuse'),
        about: props.about,
        action: t('legal.approval.reject'),
        fields: [{ key: 'note', type: 'long', label: t('planning.why') }],
        send: ({ note }) => send('refused', seen, note),
        said: t('planning.refused'),
    });
}
</script>

<template>
  <div class="waits">
    <slot />
    <p v-for="line in lines" :key="line">{{ isolateFigures(line) }}</p>
    <p v-if="waiting.request_note" class="waits__note"><bdi>{{ waiting.request_note }}</bdi></p>
    <p v-if="whyNot">{{ whyNot }}</p>

    <div v-if="waiting.may_decide || waiting.is_mine" class="waits__acts">
      <UiButton v-if="waiting.may_decide" size="sm" variant="primary" :loading="busy && doing === 'approved'" :disabled="busy" @click="answer('approved')">{{ t('legal.approval.approve') }}</UiButton>
      <!-- Whoever asked takes it back. Anybody else says no to it, and may say why. -->
      <UiButton v-if="waiting.is_mine" size="sm" variant="ghost" :loading="busy && doing === 'withdrawn'" :disabled="busy" @click="answer('withdrawn')">{{ t('legal.approval.withdraw') }}</UiButton>
      <UiButton v-else size="sm" :disabled="busy" @click="refuse">{{ t('legal.approval.reject') }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.waits { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.waits p { margin: 0; overflow-wrap: anywhere; }
.waits .waits__note { padding-inline-start: var(--space-3); color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.waits__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
