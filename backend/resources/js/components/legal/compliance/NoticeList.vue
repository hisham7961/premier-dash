<script setup>
/*
 * Notices and answers drafted from an entry: the exact text, who approved it, and who gave it to whom.
 *
 * Nothing leaves from here. An approval is of these words, so changing one of them asks for a new
 * approval, and what is recorded at the end is that a person handed the text over.
 */
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useI18n } from '../../../i18n/index.js';
import { quoted, said, together, toneOf, wordFor } from '../../../lib/compliance.js';
import { decisionFields, handoverFields, noticeFields, noticeHeld, noticeWithdrawal } from '../../../lib/complianceForms.js';
import { formatDateTime } from '../../../lib/format.js';

const props = defineProps({
    record: { type: Object, required: true },
    /** The closed lists and the sentence about delivery that came with the entry. */
    words: { type: Object, required: true },
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
});

const { t, locale } = useI18n();

const draft = (purpose) => props.actions.ask({
    title: wordFor(props.words.purposes, purpose, locale.value),
    note: said(props.words, locale.value, 'delivery_note'),
    fields: noticeFields(t),
    save: (values) => api.draftNotice(props.entity, props.record.id, { purpose, ...values }),
    saveLabel: t('legal.compliance.notice.saveDraft'),
});
const revise = (notice) => props.actions.ask({
    title: said(notice, locale.value, 'purpose_label'),
    note: notice.state === 'draft' ? null : t('legal.compliance.notice.newApproval'),
    fields: noticeFields(t),
    held: noticeHeld(notice),
    save: (values) => api.reviseNotice(props.entity, notice.id, values),
    saveLabel: t('legal.compliance.notice.saveDraft'),
});
const askApproval = (notice) => props.actions.ask({
    title: t('legal.compliance.notice.askApproval'),
    about: said(notice, locale.value, 'purpose_label'),
    note: t('legal.compliance.notice.approvalNote'),
    fields: decisionFields(t),
    save: (values) => api.askForNoticeApproval(props.entity, notice.id, values),
    saveLabel: t('legal.compliance.notice.askApproval'),
});
const handOver = (notice) => props.actions.ask({
    title: t('legal.compliance.notice.recordGiven'),
    about: said(notice, locale.value, 'purpose_label'),
    note: t('legal.compliance.notice.givenNote'),
    fields: handoverFields(t, props.words),
    save: (values) => api.recordHandover(props.entity, notice.id, values),
});
const withdraw = (notice) => props.actions.ask({
    title: t('legal.compliance.notice.withdraw'),
    about: said(notice, locale.value, 'purpose_label'),
    fields: noticeWithdrawal(t),
    save: (values) => api.withdrawNotice(props.entity, notice.id, values),
    saveLabel: t('legal.compliance.notice.withdraw'),
    danger: true,
});

/** What happened to it so far, a sentence for each step. */
function trail(notice) {
    const step = (key, name, moment, more = []) => (moment
        ? [together([t(`legal.compliance.notice.${key}`, { name: quoted(name), moment: formatDateTime(moment, locale.value) }), ...more], locale.value)]
        : []);
    const { approval, proof } = notice;

    return [
        ...step('drafted', notice.drafted_by, notice.drafted_at),
        ...step('asked', approval?.requested_by, approval?.requested_at),
        ...step(notice.state === 'refused' ? 'refused' : 'approved', approval?.decided_by, approval?.decided_at, [approval?.note]),
        ...step('given', notice.given_by_name, notice.given_at, [
            wordFor(props.words.means, notice.given_how, locale.value),
            notice.given_reference && quoted(notice.given_reference),
            proof && quoted(proof.withheld ? t('legal.compliance.evidence.titleWithheld') : said(proof, locale.value, 'title')),
        ]),
        ...step('isWithdrawn', '', notice.withdrawn_at, [notice.withdrawn_because && quoted(notice.withdrawn_because)]),
    ];
}

const isOpen = (notice) => !['given', 'withdrawn'].includes(notice.state);
</script>

<template>
  <Sheet :title="t('legal.compliance.notice.title')" :notes="[said(words, locale, 'delivery_note')]">
    <template v-if="actions.mayWrite.value" #acts>
      <UiButton v-for="purpose in record.may.draft_notice" :key="purpose" size="sm" @click="draft(purpose)">{{ t('legal.compliance.notice.draft', { purpose: wordFor(words.purposes, purpose, locale) }) }}</UiButton>
    </template>
    <SheetPart>
    <p v-if="record.notices.length === 0" class="none">{{ t('legal.compliance.notice.none') }}</p>
    <article v-for="notice in record.notices" :key="notice.id" class="notice">
      <header class="notice__head">
        <h3 class="notice__name">{{ said(notice, locale, 'purpose_label') }}</h3>
        <StatusChip :tone="toneOf(notice.state)" :label="said(notice, locale, 'state_label')" />
      </header>
      <p v-if="notice.erased_at" class="quiet">{{ t('legal.compliance.erased') }}</p>
      <p v-else-if="notice.withheld" class="quiet">{{ t('legal.compliance.notice.withheld') }}</p>
      <template v-else>
        <p class="notice__to">{{ t('legal.compliance.notice.to') }} <bdi>{{ notice.recipient }}</bdi></p>
        <div class="notice__text" :lang="notice.language" :dir="notice.language === 'ar' ? 'rtl' : 'ltr'">{{ notice.body }}</div>
      </template>
      <ul class="notice__trail">
        <li v-for="line in trail(notice)" :key="line">{{ line }}</li>
      </ul>
      <p v-if="actions.mayWrite.value && isOpen(notice) && !notice.erased_at" class="do">
        <UiButton v-if="notice.state === 'approved'" size="sm" variant="primary" @click="handOver(notice)">{{ t('legal.compliance.notice.recordGiven') }}</UiButton>
        <UiButton v-if="['draft', 'refused'].includes(notice.state)" size="sm" variant="primary" @click="askApproval(notice)">{{ t('legal.compliance.notice.askApproval') }}</UiButton>
        <router-link v-if="notice.state === 'awaiting_approval'" to="/legal/approvals" class="link">{{ t('legal.compliance.decision.where') }}</router-link>
        <UiButton v-if="!notice.withheld" size="sm" @click="revise(notice)">{{ t('legal.compliance.notice.reword') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="withdraw(notice)">{{ t('legal.compliance.notice.withdraw') }}</UiButton>
      </p>
    </article>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.none, .quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.notice { display: grid; gap: var(--space-2); padding-block: var(--space-3) var(--space-4); }
.notice + .notice { border-block-start: 1px solid var(--line); }
.notice__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-3); }
.notice__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.notice__to { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.notice__text { max-width: 46rem; padding: var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; color: var(--text); background: var(--up); border-radius: var(--corner-inner); }
.notice__trail { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; }
.link { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; }
</style>
