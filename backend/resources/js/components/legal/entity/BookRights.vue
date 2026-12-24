<script setup>
/*
 * Who writes in the books of this one company, who reviews, who approves and who reads what they come
 * to. Asked for only by somebody who may give such a right, and what is given here holds for this
 * company and for no other.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FoldedPart from '../FoldedPart.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn, today } from '../../../lib/legalRisk.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { entityId, dialog } = useEntityRecord();
const rights = useAbout((entity, signal) => api.booksRights(entity, signal));
const it = computed(() => rights.data.value.data);
const meta = computed(() => rights.data.value.meta);
const date = (value) => formatDate(value, locale.value);
const named = (key) => nameOf(meta.value.permissions.find((one) => one.key === key), locale.value);
/** What somebody does here, without saying where each time. */
const does = (key) => t(`legal.books.rights.does.${key.replace('books.', '')}`, {}, named(key));
const list = (values) => formatList(values, locale.value);

const people = computed(() => it.value.people.map((one) => ({
    key: one.id, name: one.name,
    about: [one.is_owner ? t('legal.books.rights.owner') : one.holds.length > 0 ? list(one.holds.map(does)) : t('legal.books.rights.none')],
})));
const grants = computed(() => it.value.grants.map((one) => ({
    key: one.id, one, name: t('legal.books.rights.given', { what: does(one.permission), who: nameIn(one.user.name) }),
    about: [
        one.purpose,
        t('legal.record.byOn', { who: nameIn(one.given_by), on: date(one.given_at) }),
        one.until ? t('legal.books.rights.until', { on: date(one.until) }) : null,
        one.ended_at ? t('legal.books.rights.ended', { who: nameIn(one.ended_by), on: date(one.ended_at), why: one.ended_because }) : null,
    ],
    state: t(one.stands ? 'legal.books.rights.stands' : 'legal.books.rights.over'), tone: one.stands ? 'positive' : 'neutral',
})));
const rule = computed(() => [
    { key: 'rule', label: t('legal.books.rights.rule'), value: t(it.value.rule.one_person_reviews_and_approves ? 'legal.books.rights.one' : 'legal.books.rights.two'), sentence: true },
    { key: 'why', label: t('legal.shared.why'), value: it.value.rule.because },
    { key: 'by', label: t('legal.books.rights.saidBy'), value: it.value.rule.said_by ? t('legal.record.byOn', { who: nameIn(it.value.rule.said_by), on: date(it.value.rule.said_at) }) : null, sentence: true },
].filter(({ value }) => value));
const closed = computed(() => (it.value.closed_accounts ?? []).map((one) => ({ key: one.id, one, name: [one.name, one.code].filter(Boolean).join(' '), about: [t('legal.record.byOn', { who: nameIn(one.marked_by), on: date(one.marked_at) })] })));

const give = () => dialog.ask({
    title: t('legal.books.rights.give'), body: t('legal.books.rights.giveBody'), action: t('legal.books.rights.give'), said: t('legal.books.rights.giveSaid'),
    fields: [
        { key: 'user_id', type: 'choice', label: t('legal.books.rights.who'), required: true, options: it.value.people.filter(({ is_owner: owner }) => !owner).map((one) => ({ value: String(one.id), label: one.name })) },
        { key: 'permission', type: 'choice', label: t('legal.books.rights.what'), required: true, options: meta.value.permissions.filter(({ key }) => meta.value.may_give.includes(key)).map((one) => ({ value: one.key, label: nameOf(one, locale.value) })) },
        { key: 'purpose', type: 'text', label: t('legal.books.rights.purpose'), required: true, wide: true },
        { key: 'until', type: 'date', label: t('legal.books.rights.untilWhen'), hint: t('legal.books.rights.untilHint'), min: today() },
    ],
    send: (sent) => api.giveBooksRight(entityId.value, { ...sent, user_id: Number(sent.user_id) }),
});
const takeBack = (one) => dialog.ask({
    title: t('legal.books.rights.takeBack'), body: t('legal.books.rights.takeBackBody'), action: t('legal.books.rights.takeBack'), danger: true,
    fields: [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true }],
    send: (sent) => api.takeBooksRight(entityId.value, one.id, sent),
});
const sayRule = () => dialog.ask({
    title: t('legal.books.rights.rule'), body: t('legal.books.rights.ruleBody'), action: t('legal.books.rights.saySo'),
    fields: [
        { key: 'one_person_reviews_and_approves', type: 'choice', label: t('legal.books.rights.rule'), required: true, wide: true, start: it.value.rule.one_person_reviews_and_approves ? 'one' : 'two', options: ['two', 'one'].map((value) => ({ value, label: t(`legal.books.rights.${value}`) })) },
        { key: 'because', type: 'text', label: t('legal.shared.why'), required: true, wide: true },
    ],
    send: (sent) => api.sayBooksRule(entityId.value, { ...sent, one_person_reviews_and_approves: sent.one_person_reviews_and_approves === 'one' }),
});
const keyOf = ({ code, name }) => JSON.stringify([code, name]);
const mark = () => dialog.ask({
    title: t('legal.books.rights.close'), body: t('legal.books.rights.closeBody'), action: t('legal.books.rights.close'),
    fields: [{ key: 'account', type: 'choice', label: t('legal.books.account'), required: true, wide: true, options: meta.value.accounts.map((one) => ({ value: keyOf(one), label: [one.name, one.code].filter(Boolean).join(' ') })) }],
    send: ({ account }) => { const [code, name] = JSON.parse(account); return api.closeAccount(entityId.value, { code, name, sensitive: true }); },
});
const open = (one) => dialog.ask({
    title: t('legal.books.rights.open'), body: t('legal.books.rights.openBody'), action: t('legal.books.rights.open'),
    send: () => api.closeAccount(entityId.value, { code: one.code, name: one.name, sensitive: false }),
});
</script>

<template>
  <FoldedPart v-if="rights.state.value === 'ready'" :label="t('legal.books.rights.title')">
    <ResourceState :resource="rights" :rows="3">
      <p class="rights__say">{{ t('legal.books.rights.body') }}</p>
      <RowList :rows="people" />
      <div class="rights__acts"><UiButton size="sm" @click="give">{{ t('legal.books.rights.give') }}</UiButton></div>

      <template v-if="grants.length > 0">
        <h4 class="rights__name">{{ t('legal.books.rights.grants') }}</h4>
        <RowList :rows="grants">
          <template #acts="{ row }"><UiButton v-if="row.one.stands" size="sm" variant="ghost" @click="takeBack(row.one)">{{ t('legal.books.rights.takeBack') }}</UiButton></template>
        </RowList>
      </template>

      <h4 class="rights__name">{{ t('legal.books.rights.answers') }}</h4>
      <FactList :facts="rule" />
      <div v-if="meta.may_say_who_answers" class="rights__acts"><UiButton size="sm" @click="sayRule">{{ t('legal.books.rights.change') }}</UiButton></div>

      <template v-if="it.closed_accounts !== null">
        <h4 class="rights__name">{{ t('legal.books.rights.closed') }}</h4>
        <RowList v-if="closed.length > 0" :rows="closed">
          <template #acts="{ row }"><UiButton size="sm" variant="ghost" @click="open(row.one)">{{ t('legal.books.rights.open') }}</UiButton></template>
        </RowList>
        <p v-else class="rights__say">{{ t('legal.books.rights.noneClosed') }}</p>
        <div v-if="meta.accounts.length > 0" class="rights__acts"><UiButton size="sm" @click="mark">{{ t('legal.books.rights.close') }}</UiButton></div>
      </template>
    </ResourceState>
  </FoldedPart>
</template>

<style scoped>
.rights__say { margin: 0 0 10px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.rights__name { margin: 18px 0 8px; font-size: 14px; font-weight: 600; color: var(--text); }
.rights__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 10px; }
</style>
