<script setup>
/*
 * The approval queue — V4 §4's "an authorized human approval", and the screen that makes a
 * shipped defect visible and fixable.
 *
 * `ApprovalGate` could approve and reject from the day it landed and nothing called either. Three
 * acts spend an approval — accepting a source version, publishing a country pack, putting a rule
 * in force — and all three refuse unless the request is approved. So a curator could ask, and
 * wait, and nothing in the product could ever answer. This is the answer.
 *
 * ## Why the payload is on the screen and not behind a link
 *
 * A decision is recorded against a digest of the payload, and the server checks that the digest
 * sent back matches the one it holds. That check only means something if the decider actually saw
 * what they are deciding — a hash beside a title proves nothing to a person. So opening a request
 * shows its payload in full, and the button sends back the digest of exactly that.
 *
 * ## Why the button can be absent on a row the reader may otherwise decide
 *
 * Two operations need a second person, and for those the requester may not decide their own
 * request however senior they are. The server says so per row in `may_decide`, and this screen
 * draws from that rather than from the reader's permissions — a button the gate will refuse is
 * worse than no button, because the reader learns the product is broken rather than that the rule
 * is deliberate.
 *
 * ## What approving does not do
 *
 * It does not carry the act out. The sentence saying so is the server's and sits above the queue,
 * because a reader who approves a rule version and then wonders why it is not in force has been
 * failed by this screen rather than by the engine.
 */
import { computed, onMounted, ref, watch } from 'vue';
import LegalModuleNav from '../../components/LegalModuleNav.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const status = ref('pending');
const open = ref(null);
const note = ref('');
const qualification = ref('');
const busy = ref(false);
const refusal = ref(null);

const queue = useResource((signal) =>
    api.approvals(status.value === 'all' ? {} : { status: status.value }, signal));

const detail = useResource((signal) => api.approval(open.value, signal));

onMounted(() => queue.load());

/*
 * A company-scoped request is in the queue only while its company is in the selection, so a scope
 * change genuinely changes the answer. Reloading on it is §3's "cancel or segregate stale requests
 * after scope switches" applied to a list rather than to a figure.
 */
watch(() => filters.companies, () => queue.load(), { deep: true });
watch(status, () => queue.load());

watch(open, () => {
    refusal.value = null;
    note.value = '';
    qualification.value = '';

    if (open.value !== null) detail.load();
});

const rows = computed(() => queue.data.value?.data ?? []);
const meta = computed(() => queue.data.value?.meta ?? null);
const current = computed(() => detail.data.value?.data ?? null);

const STATUSES = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];

function labelFor(row) {
    return row.operation_label ?? row.operation;
}

function when(value) {
    return value ? formatDateTime(value, locale.value) : null;
}

/** The payload, pretty-printed. It is the thing being decided, so it is shown as it is. */
const payloadText = computed(() => {
    const payload = current.value?.payload;

    return payload === undefined || payload === null ? null : JSON.stringify(payload, null, 2);
});

async function decide(action) {
    const row = current.value;

    if (!row || busy.value) return;

    busy.value = true;
    refusal.value = null;

    try {
        // The digest the screen rendered, echoed back. If the payload changed since this was
        // drawn, the server refuses — which is the point of sending it rather than looking it up.
        const payload = action === 'withdraw'
            ? { note: note.value || undefined }
            : { seen_digest: row.payload_digest, note: note.value || undefined };

        if (action === 'approve' && qualification.value) payload.qualification = qualification.value;

        if (action === 'approve') await api.approveRequest(row.id, payload);
        else if (action === 'reject') await api.rejectRequest(row.id, payload);
        else await api.withdrawRequest(row.id, payload);

        open.value = null;
        await queue.load();
    } catch (error) {
        // The gate's own machine keys, named so a reader can act on them. A sentence composed
        // here would be a second vocabulary that could only drift from the server's.
        refusal.value = error?.body?.problems ?? ['unknown'];
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <div>
    <PageHeader :title="t('legal.approval.title')" :subtitle="t('legal.approval.subtitle')" />

    <PageBody>
      <LegalModuleNav />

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

      <!--
        The payload, in full, beside the decision. The digest check only means anything if the
        decider saw what they are deciding, and a hash beside a title proves nothing to a person.

        Above the list, not below it: opened from the fourth row of five, a panel appended after
        the list is off the fold, and the reader learns the button did nothing.
      -->
      <UiCard v-if="open !== null" class="approval-detail">
        <StateBlock
          v-if="detail.state.value !== 'ready'"
          :state="detail.state.value === 'idle' ? 'loading' : detail.state.value"
          :rows="3"
          @retry="detail.load()"
        />

        <template v-else-if="current">
          <div class="approval-row__head">
            <p class="approval-row__title">{{ labelFor(current) }}</p>
            <UiButton variant="ghost" @click="open = null">{{ t('app.close') }}</UiButton>
          </div>

          <p class="approval-detail__label">{{ t('legal.approval.payload') }}</p>
          <pre v-if="payloadText" class="approval-detail__payload">{{ payloadText }}</pre>
          <!--
            Withheld by name, not absent. The server serves the payload to whoever may act on it —
            the operation's own decider, and the requester who wrote it — and withholds it from
            everybody else who may open the centre. A reader who saw nothing here would read a
            request about nothing; a reader who sees this knows there is something and that it is
            not theirs to read.
          -->
          <p v-else class="approval-detail__withheld">
            {{ t(`legal.approval.withheld.${current.payload_withheld_because ?? 'unknown'}`) }}
          </p>

          <p class="approval-detail__label">{{ t('legal.approval.history') }}</p>
          <ul class="approval-detail__events">
            <li v-for="(event, index) in current.events ?? []" :key="index">
              <span class="approval-detail__event">{{ t(`legal.approval.event.${event.action}`) }}</span>
              <span v-if="event.actor">{{ event.actor }}</span>
              <span v-if="when(event.at)" class="figures">{{ when(event.at) }}</span>
              <span v-if="event.note" class="approval-detail__note">{{ event.note }}</span>
            </li>
          </ul>

          <template v-if="current.status === 'pending'">
            <label class="approval-detail__field">
              <span class="approval-filter__label">{{ t('legal.approval.note') }}</span>
              <textarea v-model="note" rows="2" class="approval-detail__input" />
            </label>

            <!--
              Only where the operation asks for it. §4's qualified reviewer is a claim about who
              decided, so it is typed rather than inferred from a role.
            -->
            <label v-if="current.needs_a_stated_qualification" class="approval-detail__field">
              <span class="approval-filter__label">{{ t('legal.approval.qualification') }}</span>
              <input v-model="qualification" type="text" class="approval-detail__input" />
            </label>

            <p v-if="refusal" class="approval-detail__refusal">
              {{ t('legal.approval.refused') }}
              <span v-for="problem in refusal" :key="problem">
                {{ t(`legal.approval.problem.${problem}`) }}
              </span>
            </p>

            <div class="approval-row__acts">
              <UiButton
                v-if="current.may_decide"
                :disabled="busy"
                @click="decide('approve')"
              >{{ t('legal.approval.approve') }}</UiButton>
              <UiButton
                v-if="current.may_decide"
                variant="ghost"
                :disabled="busy"
                @click="decide('reject')"
              >{{ t('legal.approval.reject') }}</UiButton>
              <UiButton
                v-if="current.is_mine"
                variant="ghost"
                :disabled="busy"
                @click="decide('withdraw')"
              >{{ t('legal.approval.withdraw') }}</UiButton>
            </div>
          </template>
        </template>
      </UiCard>

      <StateBlock
        v-if="queue.state.value !== 'ready'"
        :state="queue.state.value === 'idle' ? 'loading' : queue.state.value"
        :rows="4"
        @retry="queue.load()"
      />

      <StateBlock
        v-else-if="rows.length === 0"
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
                <code>{{ row.subject_type }}</code>
                <span v-if="row.subject_id">#{{ row.subject_id }}</span>
                <span v-if="row.subject_version">{{ row.subject_version }}</span>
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
              <dd>{{ row.requested_by ?? '—' }}</dd>
            </div>
            <div v-if="when(row.requested_at)">
              <dt>{{ t('legal.approval.requestedAt') }}</dt>
              <dd class="figures">{{ when(row.requested_at) }}</dd>
            </div>
            <div v-if="row.decided_by">
              <dt>{{ t('legal.approval.decidedBy') }}</dt>
              <dd>{{ row.decided_by }}</dd>
            </div>
            <div v-if="when(row.expires_at)">
              <dt>{{ t('legal.approval.expiresAt') }}</dt>
              <dd class="figures">{{ when(row.expires_at) }}</dd>
            </div>
          </dl>

          <p v-if="row.request_note" class="approval-row__why">{{ row.request_note }}</p>
          <p v-if="row.decision_note" class="approval-row__why">{{ row.decision_note }}</p>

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
            <UiButton variant="ghost" @click="open = row.id">{{ t('legal.approval.look') }}</UiButton>
          </div>
        </li>
      </ul>

    </PageBody>
  </div>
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
    display: flex;
    gap: 10px;
    align-items: baseline;
    color: var(--text-muted);
    font-size: 12.5px;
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

.approval-detail {
    margin-block-start: 20px;
}

.approval-detail__label {
    margin: 16px 0 6px;
    color: var(--text-muted);
    font-size: 12.5px;
    font-weight: 600;
}

/*
 * A dashed border rather than a solid one, which is the only difference from the payload block
 * beside it: same place, same surface, and the broken edge says the content is not there rather
 * than that the block is a different kind of thing.
 */
.approval-detail__withheld {
    margin: 0;
    padding: 12px 14px;
    border: 1px dashed var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface-sunken);
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.6;
}

.approval-detail__payload {
    margin: 0;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface-sunken);
    color: var(--text);
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: 12.5px;
    line-height: 1.6;
    overflow-x: auto;
    direction: ltr;
    unicode-bidi: isolate;
}

.approval-detail__events {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 6px;
}

.approval-detail__events li {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: baseline;
    color: var(--text-muted);
    font-size: 13px;
}

.approval-detail__event {
    font-weight: 600;
    color: var(--text);
}

.approval-detail__note {
    flex-basis: 100%;
}

.approval-detail__field {
    display: grid;
    gap: 6px;
    margin-block-start: 14px;
}

.approval-detail__input {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}

.approval-detail__refusal {
    margin: 12px 0 0;
    color: var(--text);
    font-size: 13px;
    line-height: 1.7;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
</style>
