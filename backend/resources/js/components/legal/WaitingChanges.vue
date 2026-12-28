<script setup>
/*
 * Changes that were asked for and hold nothing yet, on the page of what they would change: what each
 * would make different, who asked, and whose decision it is. A decision is taken in the request itself.
 */
import { computed, ref } from 'vue';
import ApprovalDialog from './ApprovalDialog.vue';
import PageSection from '../PageSection.vue';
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
  <PageSection v-if="rows.length > 0" :title="t('legal.approval.changes.title')" :subtitle="t('legal.approval.changes.note')">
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
  </PageSection>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-6); margin: 0; padding: var(--space-5); list-style: none; background: var(--tile); border-radius: var(--corner-tile); }
.changes li { display: grid; gap: var(--space-3); min-width: 0; font-size: var(--type-1); }
.changes header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.changes h3 { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.changes p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.changes .changes__note { color: var(--text); overflow-wrap: anywhere; }
@media (max-width: 640px) { .changes { padding: var(--space-4); } }
</style>
