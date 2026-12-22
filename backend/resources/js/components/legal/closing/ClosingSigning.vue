<script setup>
/* Who reviews one closing, everything that was asked and signed on it, and the file for an auditor. */
import { computed } from 'vue';
import ClosingPackages from './ClosingPackages.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();

const approval = computed(() => props.one.readiness.approval);
const moment = (value) => formatDateTime(value, locale.value);

/* ── Who reviews it ────────────────────────────────────────────────────────────────────── */

const reviewer = computed(() => {
    const named = approval.value.reviewer;

    return [{
        key: 'reviewer',
        name: named?.name ?? t('legal.closing.signing.nobody'),
        about: [named ? t('legal.closing.signing.named', { name: asWritten(named.assigned_by), date: moment(named.assigned_at) }) : t('legal.closing.signing.nobodyNote')],
    }];
});

async function nameOne() {
    const { data } = await api.reviewers(props.one.id);

    return {
        title: t('legal.closing.signing.nameOne'),
        action: t('legal.closing.signing.nameOne'),
        fields: [{
            key: 'reviewer_id', type: 'choice', label: t('legal.closing.signing.reviewer'), wide: true,
            placeholder: t('legal.closing.signing.nobodyChoice'),
            options: data.map((person) => ({ value: person.id, label: person.name === person.sign_in ? person.name : `${person.name} (${person.sign_in})` })),
        }],
        held: { reviewer_id: approval.value.reviewer?.id },
        send: ({ reviewer_id: id }) => api.nameReviewer(props.one.id, id ? Number(id) : null),
    };
}

/* ── What was asked, and what was answered ─────────────────────────────────────────────── */

const TONES = { pending: 'warning', approved: 'positive', rejected: 'danger' };
const chain = computed(() => approval.value.chain.map((row) => ({
    key: row.id,
    name: t(row.operation.endsWith('approve') ? 'legal.closing.signing.approval' : 'legal.closing.signing.review'),
    about: [
        t('legal.closing.signing.asked', { name: asWritten(row.requested_by), date: moment(row.requested_at) }),
        row.decided_at && row.decided_by && t(`legal.closing.signing.by.${row.status}`, { name: asWritten(row.decided_by), date: moment(row.decided_at) }),
        row.qualification && t('legal.closing.signing.as', { standing: asWritten(row.qualification) }),
        row.status === 'approved' && t(row.binds_current_state ? 'legal.closing.signing.now' : 'legal.closing.signing.earlier'),
    ],
    quote: row.note,
    state: t(`legal.closing.signing.status.${row.status}`),
    tone: TONES[row.status] ?? 'neutral',
})));
</script>

<template>
  <PageSection :title="t('legal.closing.signing.reviewer')">
    <RowList :rows="reviewer">
      <template v-if="one.may.work" #acts>
        <UiButton variant="secondary" size="sm" :loading="dialog.opening.value === 'reviewer'" @click="dialog.ask(nameOne, 'reviewer')">{{ t(approval.reviewer ? 'legal.closing.signing.change' : 'legal.closing.signing.nameOne') }}</UiButton>
      </template>
    </RowList>
  </PageSection>

  <PageSection :title="t('legal.closing.signing.chain')">
    <NothingYet v-if="chain.length === 0" :text="t('legal.closing.signing.noChain')" />
    <RowList v-else :rows="chain" />
  </PageSection>

  <ClosingPackages :one="one" />
</template>
