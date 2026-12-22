<script setup>
/*
 * Requests that wait for somebody's decision, and the decisions that were made.
 *
 * Opening a request shows what is being decided in full. A decision is recorded against the
 * fingerprint of that, and a fingerprint beside a title proves nothing to a person.
 *
 * Approving does not carry the act out. The sentence that says so is the server's and stands above
 * the list, for whoever approves a rule and then wonders why it is not in force.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import ApprovalTabs from '../../components/legal/approvals/ApprovalTabs.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import { legal as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();
const route = useRoute();

const status = ref('pending');
/** A notice and the reader's own list of work each open the request they are about. */
const open = ref(Number(route.query.request) || null);
watch(() => route.query.request, (request) => { if (request) open.value = Number(request); });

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

const STATUSES = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];

function labelFor(row) {
    return row.operation_label ?? row.operation;
}

function when(value) {
    return value ? formatDateTime(value, locale.value) : null;
}

/** The page of what the request is about, where this reader can open it. */
const openable = useOpenable();
const opensWhat = (row) => t(row.operation === 'legal.correspondence.send' ? 'legal.letter.openOne' : 'legal.approval.openRecord');
</script>

<template>
  <LegalPage :title="t('legal.approval.title')" :subtitle="t('legal.approval.subtitle')">
    <ApprovalTabs />
    <UiCard>
      <p v-if="meta?.note" class="approval-note">{{ meta.note }}</p>

      <div class="approval-filter">
        <label class="approval-filter__field">
          <span class="approval-filter__label">{{ t('legal.approval.status') }}</span>
          <select v-model="status" class="approval-filter__select">
            <option v-for="value in STATUSES" :key="value" :value="value">
              {{ t(`legal.approval.state.${value}`) }}
            </option>
          </select>
        </label>

        <p v-if="meta" class="approval-filter__count figures">
          {{ isolateFigures(t('legal.approval.waiting', { n: meta.pending })) }}
        </p>
      </div>
    </UiCard>

    <ResourceState :resource="queue">
      <StateBlock
        v-if="rows.length === 0"
        state="empty"
        :title="t('legal.approval.none')"
        :body="t('legal.approval.noneBody')"
      />

      <ul v-else class="approval-list">
        <li v-for="row in rows" :key="row.id" class="approval-row">
          <div class="approval-row__head">
            <div>
              <p class="approval-row__title">{{ labelFor(row) }}</p>
              <p class="approval-row__meta">
                <router-link v-if="openable(row.record)" :to="row.record">{{ opensWhat(row) }}</router-link>
                <template v-else-if="row.subject_id">{{ isolateFigures(t('legal.approval.record', { id: row.subject_id })) }}</template>
              </p>
            </div>

            <!--
              State is a word plus a shape, never colour alone: someone colour-blind, or reading a
              printed export, has to get the same information.
            -->
            <span class="approval-row__state" :class="`approval-row__state--${row.status}`">
              {{ t(`legal.approval.state.${row.status}`) }}
            </span>
          </div>

          <dl class="approval-row__facts">
            <div>
              <dt>{{ t('legal.approval.requestedBy') }}</dt>
              <dd><bdi>{{ row.requested_by ?? '—' }}</bdi></dd>
            </div>
            <div v-if="when(row.requested_at)">
              <dt>{{ t('legal.approval.requestedAt') }}</dt>
              <dd class="figures">{{ when(row.requested_at) }}</dd>
            </div>
            <div v-if="row.decided_by">
              <dt>{{ t('legal.approval.decidedBy') }}</dt>
              <dd><bdi>{{ row.decided_by }}</bdi></dd>
            </div>
            <div v-if="when(row.expires_at)">
              <dt>{{ t('legal.approval.expiresAt') }}</dt>
              <dd class="figures">{{ when(row.expires_at) }}</dd>
            </div>
          </dl>

          <p v-if="row.request_note" class="approval-row__why"><bdi>{{ row.request_note }}</bdi></p>
          <p v-if="row.decision_note" class="approval-row__why"><bdi>{{ row.decision_note }}</bdi></p>

          <!--
            Drawn from the server's own per-row answer. A request needing a second person cannot be
            decided by whoever raised it, whoever they are, and a button the gate will refuse
            teaches a reader the product is broken rather than that the rule is deliberate.
          -->
          <p v-if="row.status === 'pending' && !row.may_decide" class="approval-row__why">
            {{ row.is_mine && row.needs_a_second_person
              ? t('legal.approval.needsSomebodyElse')
              : t('legal.approval.notYours') }}
          </p>

          <div class="approval-row__acts">
            <UiButton variant="secondary" size="sm" @click="open = row.id">{{ t('legal.approval.look') }}</UiButton>
          </div>
        </li>
      </ul>
    </ResourceState>

    <ApprovalDialog :approval="open" @close="open = null" @decided="queue.load()" />
  </LegalPage>
</template>

<style scoped>
/* Structure from a hairline and a change of surface; shadow only where something floats. */
.approval-note {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 0 0 12px;
}

.approval-filter {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: end;
    justify-content: space-between;
}

.approval-filter__field {
    display: grid;
    gap: 6px;
    min-width: 14rem;
}

.approval-filter__label {
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
}

.approval-filter__select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}

.approval-filter__count {
    margin: 0;
    color: var(--text-muted);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}

.approval-list {
    list-style: none;
    margin: 20px 0 0;
    padding: 0;
    display: grid;
    gap: 12px;
}

.approval-row {
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px;
    background: var(--surface);
}

.approval-row__head {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: flex-start;
    justify-content: space-between;
}

.approval-row__title {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
}

.approval-row__meta {
    margin: 2px 0 0;
    color: var(--text-muted);
    font-size: 13px;
}

.approval-row__meta a {
    font-weight: 600;
    color: var(--brand-ink);
}

.approval-row__state {
    font-size: 12.5px;
    font-weight: 600;
    padding: 2px 10px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    white-space: nowrap;
}

.approval-row__state--pending,
.approval-row__state--approved {
    color: var(--text);
    border-color: var(--text-muted);
}

.approval-row__facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 12px 20px;
    margin: 14px 0 0;
}

.approval-row__facts dt {
    color: var(--text-muted);
    font-size: 12.5px;
    margin-block-end: 2px;
}

.approval-row__facts dd {
    margin: 0;
    color: var(--text);
    font-size: 14px;
}

.approval-row__why {
    margin: 12px 0 0;
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
}

.approval-row__acts {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-block-start: 14px;
}
</style>
