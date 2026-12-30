<script setup>
/*
 * One request of the center, for whoever is asked: what it would change leads, in the words that were signed, and beside it stand who
 * asks and the answer, which is given in the same dialog as everywhere. The lime is for whoever may give it.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalDialog from '../../../components/legal/ApprovalDialog.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NoAnswer from '../../../components/enterprise/opening/NoAnswer.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RequestSummary from '../../../components/legal/RequestSummary.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitingOpening from '../../../components/enterprise/opening/WaitingOpening.vue';
import { historyOf } from '../../../lib/legalRequests.js';
import { isolateFigures } from '../../../components/figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key) => t(`enterprise.tower.${key}`);
const { request } = useRoute().params;
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/tower/requests/${request}`));
const one = computed(() => read.data.value?.data ?? null);
/** What comes is waited for in its own shape. */
const isWaiting = computed(() => read.data.value === null && ['idle', 'loading'].includes(read.state.value));
const opened = ref(null);
const waiting = computed(() => (read.data.value?.waiting ?? []).map((line) => {
    const act = t(line.may_decide ? 'legal.approval.decide' : 'legal.approval.look');

    return {
        id: line.id, name: saidIn(line.operation_label, locale.value), lines: line.summary, note: line.request_note, act, isForYou: line.may_decide,
        asked: historyOf(line, { t, locale: locale.value })[0],
        actOn: t('legal.inbox.stepOn', { step: act, what: saidIn(line.operation_label, locale.value) }),
        why: line.may_decide ? null : saidIn(line.why_not_yours, locale.value) ?? t(line.needs_somebody_else ? 'legal.approval.needsSomebodyElse' : 'legal.approval.notYours'),
    };
}));
const all = computed(() => `/enterprise?view=tower.decisions&entity=${scope.value.id}`);
const desk = {
    approval: (id) => api.get(`/tower/requests/${id}`),
    approveRequest: (id, said) => api.post(`/tower/requests/${id}/approval`, said),
    rejectRequest: (id, said) => api.post(`/tower/requests/${id}/refusal`, said),
    withdrawRequest: (id, said) => api.post(`/tower/requests/${id}/withdrawal`, said),
};
</script>

<template>
  <EnterprisePage v-if="isWaiting" :title="word('pages.request')"><WaitingOpening pair /></EnterprisePage>
  <ResourceState v-else-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="one.operation_label ?? word('pages.request')">
    <Gripping v-for="line in waiting" :key="line.id" form="step" :wide="7" :rows="[200, 160]" class="request">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.approval.changes.title')" :wide="12" :grips="grips"><RequestSummary class="request__what" :lines="line.lines" /></Tile>
      </template>
      <template #beside="{ grips }">
        <Tile :rank="line.isForYou ? 'signal' : null" :hue="line.isForYou ? null : 'graphite'" :title="word('pages.request')" :wide="12" :grips="grips">
          <p v-if="line.note" class="request__note"><bdi>{{ line.note }}</bdi></p>
          <p class="request__by" :class="{ 'request__by--first': !line.note }">{{ isolateFigures(line.asked) }}</p>
          <p v-if="line.why" class="request__by">{{ line.why }}</p>
          <!-- What deciding it does is said beside the act. -->
          <p class="request__does">{{ word('changesWhen') }}</p>
          <UiButton class="request__act" :variant="line.isForYou ? 'primary' : 'secondary'" :aria-label="line.actOn" @click="opened = line.id">{{ line.act }}</UiButton>
        </Tile>
      </template>
    </Gripping>
    <NoAnswer v-if="waiting.length === 0" state="empty" :title="word('answered')" body=""><OpenableLink class="way" :to="all">{{ word('toWaiting') }}</OpenableLink></NoAnswer>
    <ApprovalDialog :approval="opened" :desk="desk" @close="opened = null" @decided="read.load()" />
  </EnterprisePage>
</template>

<style scoped>
/* Two pieces and no third: the one beside stands as tall as the one it grips into. */
.request.is-gripping :deep(> .gripping__beside) { grid-row: 1 / 3; }
.request__what { font-size: var(--type-3); }
.request__note { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.request__by { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.request__by--first { max-inline-size: 26ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.request__does { max-inline-size: 44ch; margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.request__act { align-self: flex-start; margin-block-start: var(--space-3); }
.way { display: inline-flex; align-items: center; min-block-size: 44px; color: inherit; font-weight: var(--weight-name); }
</style>
