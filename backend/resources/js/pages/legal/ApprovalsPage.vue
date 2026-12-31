<script setup>
/*
 * Requests that wait for somebody's decision, those this reader may take first and counted on the signal,
 * and the decisions made.
 *
 * Opening a request shows what is being decided in full. A decision is recorded against the fingerprint
 * of that, and a fingerprint beside a title proves nothing to a person. The address names the one that
 * is open (`?request=`), which is where a notice and a reader's own list of work lead.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import ApprovalTabs from '../../components/legal/approvals/ApprovalTabs.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PartsBand from '../../components/records/PartsBand.vue';
import Register from '../../components/layout/Register.vue';
import RequestList from '../../components/legal/approvals/RequestList.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import { legal as api } from '../../api/endpoints.js';
import { formatNumber } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useComing } from '../../composables/useComing.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();

const STATUSES = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];
const status = ref('pending');

const open = computed(() => Number(route.query.request) || null);
const show = (id) => router.push({ query: { ...route.query, request: id } });
function close() {
    const { request, ...rest } = route.query;
    router.replace({ query: rest });
}

/*
 * A company's request is in the queue only while that company is in the selection, so the queue is
 * asked for again with the selection as well as with the status.
 */
const queue = useCompanyResource(
    (signal) => api.approvals(status.value === 'all' ? {} : { status: status.value }, signal),
    () => status.value,
);
const isComing = useComing(queue);
const rows = computed(() => queue.data.value?.data ?? []);
const meta = computed(() => queue.data.value?.meta ?? null);
const auth = useAuthStore();
watch(meta, () => auth.heardWaiting(meta.value?.waiting));

const lenses = computed(() => STATUSES.map((key) => ({ key, label: t(`legal.approval.state.${key}`) })));
/** Those that are this reader's to decide, among the ones on this page of the queue. */
const yours = computed(() => ({ key: 'mine', label: t('legal.approval.forYou'), held: rows.value.filter((row) => row.status === 'pending' && row.may_decide).length }));
const count = (number) => formatNumber(number, { locale: locale.value });
/** How long they have waited, the newest first: a day, a week, a month, and what was left lying. */
const AGES = [['day', 0, 'chalk'], ['week', 7, 'sky'], ['month', 30, 'amber'], ['older', Infinity, 'coral']];
const waited = computed(() => {
    const days = rows.value.filter((row) => row.status === 'pending' && row.requested_at).map((row) => Math.floor((Date.now() - new Date(row.requested_at)) / 864e5));

    return AGES.map(([key, most, hue], n) => ({ key, hue, name: t(`legal.approval.waited.${key}`), value: days.filter((past) => past <= most && (n === 0 || past > AGES[n - 1][1])).length }));
});
const isDrawn = computed(() => status.value === 'pending' && waited.value.filter(({ value }) => value > 0).length > 1);
/** Where those that wait give no drawing the head is one low piece, and it stays the one it was while another state is looked at. */
const isLow = ref(false);
watch(rows, () => { if (status.value === 'pending' && queue.data.value) isLow.value = !isDrawn.value; });
const groups = computed(() => {
    const part = (key, those, title = null, note = null) => (those.length === 0 ? [] : [{ key, rows: those, title: title && t(title), note: note && t(note) }]);
    const waiting = rows.value.filter((row) => row.status === 'pending');

    return [
        ...part('mine', waiting.filter((row) => row.may_decide), 'legal.approval.forYou'),
        // Why, once for all of them: whoever asked for one of these sees that they did in its row.
        ...part('others', waiting.filter((row) => !row.may_decide), 'legal.approval.forOthers', 'legal.approval.forOthersWhy'),
        ...part('decided', rows.value.filter((row) => row.status !== 'pending'), waiting.length > 0 ? 'legal.approval.decidedAlready' : null),
    ];
});
</script>

<template>
  <LegalPage :title="t('legal.approval.title')" :subtitle="t('legal.approval.subtitle')">
    <ApprovalTabs />
    <Register
      :label="t('legal.approval.title')"
      :noun="t('legal.outside.tabs.requests')"
      :held="queue.data.value ? rows.length : null"
      :notes="[meta?.note, meta?.more && t('legal.approval.newestOnly', { n: count(rows.length) })].filter(Boolean)"
      :exception="yours.held > 0 ? yours : null"
      :opening="isLow ? 'band' : 'across'"
      :coming="isComing && status === 'pending'"
      :stands="349"
      :drawn="t('legal.approval.waited.title')"
      :lenses="lenses"
      :on="status"
      @lens="status = $event"
    >
      <template v-if="isDrawn" #drawing>
        <PartsBand :label="t('legal.approval.waited.title')" :items="waited" :say="count" />
      </template>
      <ResourceState :resource="queue">
        <StateBlock
          v-if="rows.length === 0"
          state="empty"
          :title="t(status === 'pending' ? 'legal.approval.none' : 'legal.approval.noneOfThese')"
          :body="status === 'pending' ? t('legal.approval.noneBody') : null"
          :retryable="false"
        />
        <RequestList v-else :groups="groups" @open="show" />
      </ResourceState>
    </Register>

    <ApprovalDialog :approval="open" @close="close" @decided="queue.load()" />
  </LegalPage>
</template>
