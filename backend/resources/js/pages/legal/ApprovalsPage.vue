<script setup>
/*
 * Requests that wait for somebody's decision, those this reader may take first, and the decisions made.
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
import ListNotes from '../../components/legal/ListNotes.vue';
import PageSection from '../../components/PageSection.vue';
import RequestList from '../../components/legal/approvals/RequestList.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { legal as api } from '../../api/endpoints.js';
import { formatNumber } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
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
const rows = computed(() => queue.data.value?.data ?? []);
const meta = computed(() => queue.data.value?.meta ?? null);
const auth = useAuthStore();
watch(meta, () => auth.heardWaiting(meta.value?.waiting));

const count = (number) => formatNumber(number, { locale: locale.value });
const groups = computed(() => {
    const part = (key, those, title = null, note = null) => (those.length === 0 ? [] : [{ key, rows: those, title: title && t(title, { n: count(those.length) }), note: note && t(note) }]);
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
    <PageSection :title="t('legal.outside.tabs.requests')" :subtitle="meta?.note">
      <template #actions>
        <UiField :label="t('legal.approval.status')" for-id="approvals-status" class="which">
          <UiSelect id="approvals-status" v-model="status" :options="STATUSES.map((value) => ({ value, label: t(`legal.approval.state.${value}`) }))" />
        </UiField>
      </template>
      <ResourceState :resource="queue">
        <StateBlock
          v-if="rows.length === 0"
          state="empty"
          :title="t(status === 'pending' ? 'legal.approval.none' : 'legal.approval.noneOfThese')"
          :body="status === 'pending' ? t('legal.approval.noneBody') : null"
          :retryable="false"
        />
        <template v-else>
          <RequestList :groups="groups" @open="show" />
          <ListNotes :notes="meta.more ? [t('legal.approval.newestOnly', { n: count(rows.length) })] : []" />
        </template>
      </ResourceState>
    </PageSection>

    <ApprovalDialog :approval="open" @close="close" @decided="queue.load()" />
  </LegalPage>
</template>

<style scoped>
.which { min-width: 13rem; }
</style>
