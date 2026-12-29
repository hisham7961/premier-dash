<script setup>
/*
 * Changes that were asked for and hold nothing yet, on the page of what they would change: what each
 * would make different, who asked, and whose decision it is. A decision is taken in the request itself.
 */
import { computed, ref } from 'vue';
import ApprovalDialog from './ApprovalDialog.vue';
import Paper from './Paper.vue';
import RequestSummary from './RequestSummary.vue';
import UiButton from '../UiButton.vue';
import { historyOf } from '../../lib/legalRequests.js';
import { isolateFigures } from '../figureText.js';
import { saidIn } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The `waiting` of the answer the page was drawn from. */
    changes: { type: Array, default: () => [] },
    /** Where one is read and decided, for a page outside the compliance center. */
    desk: { type: Object, default: undefined },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const opened = ref(null);

const rows = computed(() => (props.changes ?? []).map((one) => {
    const name = saidIn(one.operation_label, locale.value);
    const act = t(one.may_decide ? 'legal.approval.decide' : 'legal.approval.look');

    return {
        id: one.id, name, lines: one.summary, note: one.request_note, act, isForYou: one.may_decide,
        asked: historyOf(one, { t, locale: locale.value })[0],
        actOn: t('legal.inbox.stepOn', { step: act, what: name }),
        why: one.may_decide ? null : saidIn(one.why_not_yours, locale.value) ?? t(one.needs_somebody_else ? 'legal.approval.needsSomebodyElse' : 'legal.approval.notYours'),
    };
}));
</script>

<template>
  <Paper v-if="rows.length > 0" :title="t('legal.approval.changes.title')" :subtitle="t('legal.approval.changes.note')">
    <ul class="changes">
      <li v-for="row in rows" :key="row.id">
        <header>
          <div>
            <h3>{{ row.name }}</h3>
            <p>{{ isolateFigures(row.asked) }}</p>
          </div>
          <UiButton size="sm" :variant="row.isForYou ? 'primary' : 'secondary'" :aria-label="row.actOn" @click="opened = row.id">{{ row.act }}</UiButton>
        </header>
        <p v-if="row.note" class="changes__note"><bdi>{{ row.note }}</bdi></p>
        <RequestSummary :lines="row.lines" />
        <p v-if="row.why">{{ row.why }}</p>
      </li>
    </ul>
    <ApprovalDialog :approval="opened" :desk="desk" @close="opened = null" @decided="emit('changed')" />
  </Paper>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.changes li + li { padding-block-start: var(--space-5); border-block-start: 1px solid var(--line); }
.changes li { display: grid; gap: var(--space-3); min-width: 0; font-size: var(--type-1); }
.changes header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.changes h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); }
.changes p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.changes .changes__note { color: var(--text); overflow-wrap: anywhere; }
/* What it would make different, its label over it, beside each other as far as there is room. */
.changes :deep(.about) { grid-template-columns: repeat(auto-fill, minmax(min(100%, 12rem), 1fr)); gap: var(--space-3) var(--space-5); }
.changes :deep(.about__row) { display: block; }
</style>
