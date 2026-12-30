<script setup>
/*
 * Asking a bank for an account: which papers it wants, which it has, and what it answered.
 *
 * Only an answer that opened one puts an account on the record. Nothing here is sent to a bank.
 */
import { computed } from 'vue';
import RecordRows from './RecordRows.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { currencyOptions, plainBody } from '../../../lib/entityForms.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, today } from '../../../lib/legalRisk.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const { t, tn, locale } = useI18n();
const { entityId, may, dialog, paper, ready, decision } = useEntityRecord();
const { places, known } = useRecordActs();
const work = useAbout((entity, signal) => api.lifecycle(entity, signal));

const TONES = { requested: 'info', in_review: 'info', opened: 'positive', refused: 'danger' };
const OPEN = ['requested', 'in_review'];
const date = (value) => (value ? formatDate(value, locale.value) : null);

const rows = (open) => (work.data.value?.data.bank_openings ?? []).filter(({ status }) => OPEN.includes(status) === open).map((one) => ({
    key: one.id, record: one, open: open && one.still_to_send > 0,
    name: one.masked ? t('legal.bank.nameWithheld') : one.bank_name,
    about: open && one.still_to_send > 0 ? tn('legal.bank.stillToSend', one.still_to_send) : t('legal.bank.asked', { on: date(one.requested_on) }),
    state: nameOf(one.status_name, locale.value), tone: TONES[one.status] ?? 'neutral',
    facts: [
        { key: 'purpose', label: t('legal.bank.purpose'), value: one.masked ? null : one.purpose },
        { key: 'where', label: t('legal.record.place.where'), value: nameOf(one.jurisdiction, locale.value) },
        { key: 'currency', label: t('legal.frame.currency'), value: one.currency },
        { key: 'asked', label: t('legal.bank.requestedOn'), value: date(one.requested_on) },
        { key: 'review', label: t('legal.bank.reviewOn'), value: date(one.review_started_on) },
        { key: 'decided', label: t('legal.bank.answeredOn'), value: date(one.decided_on) },
        { key: 'why', label: t('legal.shared.why'), value: one.masked ? null : one.decision_reason },
        ...(one.masked ? [] : one.checklist).map((line, at) => ({
            key: `line-${at}`, label: line.what, sentence: true,
            value: line.sent_on ? t('legal.bank.sentOn', { on: date(line.sent_on) }) : t('legal.bank.notSent'),
            note: line.document && !line.document.title_masked ? inLanguage(locale.value, line.document.title, line.document.title_ar) : null,
        })),
    ],
}));

const listBox = () => ({
    key: 'checklist', type: 'rows', label: t('legal.bank.papers'), hint: t('legal.bank.papersHint'), add: t('legal.bank.addPaper'),
    of: [
        { key: 'what', type: 'text', label: t('legal.bank.what'), required: true },
        { key: 'sent_on', type: 'date', label: t('legal.bank.sent') },
        paper({ key: 'document_id', hint: null }),
    ],
});
const listed = (rowsSent) => (rowsSent ?? []).map(({ document_id: id, ...row }) => ({ ...row, ...(id ? { document_id: Number(id) } : {}) }));

const ask = () => dialog.ask(async () => {
    await ready();

    return {
        title: t('legal.bank.ask'), body: t('legal.bank.askBody'), action: t('app.save'), size: 'lg',
        fields: [
            { key: 'bank_name', type: 'text', label: t('legal.bank.name'), required: true },
            { key: 'jurisdiction_id', type: 'choice', label: t('legal.record.place.where'), required: true, options: places() },
            { key: 'currency', type: 'choice', label: t('legal.frame.currency'), options: currencyOptions(locale.value, known().currencies) },
            { key: 'requested_on', type: 'date', label: t('legal.bank.requestedOn'), start: today(), required: true },
            { key: 'purpose', type: 'text', label: t('legal.bank.purpose'), wide: true },
            listBox(), ...decision(({ kind }) => kind === 'bank_account_opening'),
        ],
        send: ({ checklist, ...sent }) => api.askBank(entityId.value, { ...plainBody(sent), checklist: listed(checklist) }),
    };
}, 'ask-bank');

const update = (one) => dialog.ask({
    title: t('legal.bank.papers'), about: one.bank_name, action: t('app.save'), size: 'lg', fields: [listBox()],
    held: { checklist: one.checklist.map((line) => ({ what: line.what, sent_on: line.sent_on, document_id: line.document_id })) },
    send: ({ checklist }) => api.changeBankRequest(entityId.value, one.id, { checklist: listed(checklist) }),
});

const answer = (one) => {
    const isOpened = ({ status }) => status === 'opened';

    return dialog.ask({
        title: t('legal.bank.answer'), about: one.bank_name, action: t('app.save'), size: 'lg',
        fields: [
            {
                key: 'status', type: 'choice', label: t('legal.bank.said'), required: true, wide: true,
                options: ['in_review', 'opened', 'refused', 'withdrawn'].filter((state) => state !== one.status).map((value) => ({ value, label: t(`legal.bank.answers.${value}`) })),
            },
            { key: 'on', type: 'date', label: t('legal.shared.date'), start: today(), required: true },
            { key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true, when: ({ status }) => ['refused', 'withdrawn'].includes(status) },
            { key: 'account_label', type: 'text', label: t('legal.bank.accountLabel'), when: isOpened },
            { key: 'identifier', type: 'text', label: t('legal.bank.accountNumber'), hint: t('legal.bank.accountHint'), when: isOpened },
            { ...paper(), when: isOpened },
            { key: 'source_note', type: 'text', label: t('legal.record.source'), wide: true, when: isOpened },
        ],
        send: ({ account_label: label, identifier, ...sent }) => api.bankAnswered(entityId.value, one.id, {
            ...plainBody(sent), ...(sent.status === 'opened' ? { account: { ...(label ? { account_label: label } : {}), ...(identifier ? { identifier } : {}) } } : {}),
        }),
    });
};
</script>

<template>
  <ResourceState :resource="work" :rows="2">
    <RecordRows :title="t('legal.bank.title')" :subtitle="t('legal.bank.body')" :rows="rows(true)" :earlier="rows(false)" :empty="t('legal.bank.none')">
      <template v-if="may.write && may.parties" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'ask-bank'" @click="ask">{{ t('legal.bank.ask') }}</UiButton>
      </template>
      <template v-if="may.write && may.parties" #acts="{ row }">
        <UiButton size="sm" variant="primary" @click="answer(row.record)">{{ t('legal.bank.answer') }}</UiButton>
        <UiButton size="sm" @click="update(row.record)">{{ t('legal.bank.updateList') }}</UiButton>
      </template>
    </RecordRows>
  </ResourceState>
</template>
