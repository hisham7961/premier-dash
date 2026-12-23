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
    /** `(answer, note) => Promise`, where the answer is `approved`, `refused` or `withdrawn`. */
    send: { type: Function, required: true },
    /** The one form of the page (`useDialog`), for the reason of a refusal. */
    dialog: { type: Object, required: true },
});
const emit = defineEmits(['answered']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();

/** Which of the buttons was pressed, so that only that one shows it is working. */
const doing = ref(null);
const lines = computed(() => historyOf(props.waiting, { t, locale: locale.value }));
const whyNot = computed(() => (props.waiting.may_decide ? null : saidIn(props.waiting.why_not_yours, locale.value)
    ?? t(props.waiting.needs_somebody_else ? 'legal.approval.needsSomebodyElse' : 'legal.approval.notYours')));

async function answer(how) {
    doing.value = how;
    if (!await run(() => props.send(how))) return;

    useUiStore().toast(t(`planning.${how}`), 'success');
    emit('answered');
}

const refuse = () => props.dialog.ask({
    title: t('planning.refuse'),
    action: t('legal.approval.reject'),
    fields: [{ key: 'note', type: 'long', label: t('planning.why') }],
    send: ({ note }) => props.send('refused', note),
    said: t('planning.refused'),
});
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
.waits { display: grid; gap: 2px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.waits p { margin: 0; overflow-wrap: anywhere; }
.waits .waits__note { padding-inline-start: 12px; color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.waits__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 6px; }
</style>
