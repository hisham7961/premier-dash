<script setup>
/* What somebody else has to send before a period can be closed, and what they answered. */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();

const TONES = { open: 'warning', answered: 'positive', withdrawn: 'neutral' };
const may = computed(() => props.one.may.work);

/** Until when it is needed, while it still is. */
function neededBy({ status, due_on: due }) {
    if (status !== 'open' || !due) return null;
    const late = due < today();

    return { text: t(late ? 'legal.closing.missing.late' : 'legal.closing.missing.neededBy', { date: formatDate(due, locale.value) }), tone: late ? 'danger' : null };
}

/** What is still waited for comes first, the nearest day on top. */
const order = (row) => `${row.status === 'open' ? 0 : 1}${row.due_on ?? '9999-12-31'}`;
const rows = computed(() => [...props.one.readiness.missing_data].sort((a, b) => order(a).localeCompare(order(b))).map((row) => {
    const holds = row.status === 'open' && row.blocking;

    return {
        key: row.id,
        row,
        name: inLocale(row, 'subject', locale.value),
        about: [
            t('legal.closing.missing.neededFor', { what: asWritten(inLocale(row, 'affects', locale.value)) }),
            row.requested_from && t('legal.closing.missing.askedOf', { who: asWritten(row.requested_from) }),
            neededBy(row),
            row.answered_by && t('legal.closing.missing.recordedBy', { name: asWritten(row.answered_by), date: formatDate(row.answered_at, locale.value) }),
        ],
        quote: row.answer,
        state: t(holds ? 'legal.closing.missing.holds' : `legal.closing.missing.state.${row.status}`),
        tone: holds ? 'danger' : TONES[row.status],
    };
}));

const ask = () => ({
    title: t('legal.closing.missing.ask'),
    action: t('legal.closing.missing.action'),
    size: 'lg',
    fields: [
        { key: 'subject', type: 'both', label: t('legal.closing.missing.subject'), required: true },
        { key: 'affects', type: 'both', label: t('legal.closing.missing.affects'), required: true },
        { key: 'requested_from', type: 'text', label: t('legal.closing.missing.from') },
        { key: 'due_on', type: 'date', label: t('legal.closing.missing.due') },
        { key: 'without', type: 'yes_no', label: t('legal.closing.missing.blocking'), start: 'no' },
    ],
    send: ({ without, ...body }) => api.askFor(props.one.id, { ...body, blocking: without !== true }),
});

const settle = (row, status) => ({
    title: inLocale(row, 'subject', locale.value),
    action: t(status === 'answered' ? 'legal.closing.missing.answer' : 'legal.closing.missing.withdraw'),
    body: status === 'answered' ? null : t('legal.closing.missing.withdrawBody'),
    fields: [{ key: 'answer', type: 'long', label: t(status === 'answered' ? 'legal.closing.missing.answerLabel' : 'legal.closing.missing.why'), required: status === 'answered' }],
    send: (body) => api.settle(row.id, { status, ...body }),
});
</script>

<template>
  <PageSection :title="t('legal.closing.missing.title')">
    <template v-if="may && rows.length > 0" #actions><UiButton variant="secondary" size="sm" @click="dialog.ask(ask())">{{ t('legal.closing.missing.ask') }}</UiButton></template>
    <NothingYet v-if="rows.length === 0" :text="t('legal.closing.missing.none')">
      <UiButton v-if="may" variant="secondary" size="sm" @click="dialog.ask(ask())">{{ t('legal.closing.missing.ask') }}</UiButton>
    </NothingYet>
    <RowList v-else :rows="rows">
      <template #acts="{ row: { row } }">
        <template v-if="may && row.status === 'open'">
          <UiButton variant="secondary" size="sm" @click="dialog.ask(settle(row, 'answered'))">{{ t('legal.closing.missing.answer') }}</UiButton>
          <UiButton variant="ghost" size="sm" @click="dialog.ask(settle(row, 'withdrawn'))">{{ t('legal.closing.missing.withdraw') }}</UiButton>
        </template>
      </template>
    </RowList>
  </PageSection>
</template>
