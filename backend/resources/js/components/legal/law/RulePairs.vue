<script setup>
/*
 * Two rules somebody thinks are one duty. They are counted once only after a second person agreed,
 * and what they resemble in their wording decides nothing.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import ApprovalStep from '../ApprovalStep.vue';
import Tile from '../../layout/Tile.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import RefusalNote from '../RefusalNote.vue';
import { legalPacks as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    pack: { type: Number, required: true },
    /** The rules of the version on show: `{ rule_id, title, title_ar, identity }`. */
    rules: { type: Array, required: true },
    wide: { type: Number, default: 12 },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const mayRaise = computed(() => auth.can('legal.manage_jurisdictions'));
const mayDecide = computed(() => auth.can('legal.approve_rules'));
const { refusals, run } = useAct();

const found = useCompanyResource((signal) => api.pairs(props.pack, signal), () => props.pack);
const TONES = { approved: 'positive', rejected: 'neutral', withdrawn: 'neutral', pending: 'warning' };
const pairName = (pair) => t('legal.law.pairOf', { one: asWritten(inLocale(pair.canonical_rule, 'title', locale.value)), other: asWritten(inLocale(pair.candidate_rule, 'title', locale.value)) });
const rows = computed(() => (found.data.value?.data ?? []).map((pair) => ({
    key: pair.id,
    name: pairName(pair),
    about: [
        inOneLine([
            pair.raised_by ? t('legal.law.raisedBy', { name: asWritten(pair.raised_by) }) : t('legal.law.raisedByModel'),
            pair.decided_by && t('legal.law.byOn', { name: asWritten(pair.decided_by), date: formatDateTime(pair.decided_at, locale.value) }),
        ], locale.value),
        pair.decision_note,
    ],
    quote: pair.basis,
    state: t(`legal.law.pair_${pair.status}`),
    tone: TONES[pair.status] ?? 'neutral',
    pair,
})));

const changed = () => { found.load(); emit('changed'); };
const ask = (pair) => run(() => api.decidePair(props.pack, pair.id, 'decision')).then((done) => done && changed());

const doing = ref(null);
const form = computed(() => {
    const { act, pair } = doing.value ?? {};
    const choices = props.rules.map((rule) => ({ value: rule.rule_id, label: inLocale(rule, 'title', locale.value) }));
    const send = (word) => (body) => api.decidePair(props.pack, pair.id, word, body);

    return act && {
        raise: () => ({
            title: t('legal.law.raisePair'),
            action: t('legal.law.raisePair'),
            body: t('legal.law.raisePairBody'),
            fields: [
                { key: 'canonical_rule_id', type: 'choice', label: t('legal.law.keepOne'), options: choices, required: true },
                { key: 'candidate_rule_id', type: 'choice', label: t('legal.law.otherOne'), options: choices, required: true },
                { key: 'obligation_identity', type: 'text', label: t('legal.law.identity'), hint: t('legal.law.identityHint'), required: true },
                { key: 'basis', type: 'long', label: t('legal.law.pairBasis'), required: true },
            ],
            send: (body) => api.raisePair(props.pack, body),
        }),
        approve: () => ({ title: t('legal.law.mergeThem'), about: pairName(pair), action: t('legal.law.mergeThem'), body: t('legal.law.mergeBody'), fields: [{ key: 'note', type: 'long', label: t('legal.change.comment') }], send: (body) => send('approve')({ ...body, approval_id: pair.approval.id }) }),
        reject: () => ({ title: t('legal.law.keepApart'), about: pairName(pair), action: t('legal.law.keepApart'), fields: [{ key: 'note', type: 'long', label: t('legal.change.why'), required: true }], send: send('reject') }),
        withdraw: () => ({ title: t('legal.law.takeBack'), about: pairName(pair), action: t('legal.law.takeBack'), fields: [{ key: 'note', type: 'long', label: t('legal.change.why') }], send: send('withdraw') }),
    }[act]();
});
</script>

<template>
  <Tile v-if="rows.length > 0 || (mayRaise && rules.length > 1)" :title="t('legal.law.pairs')" :wide="wide" class="flat">
    <template v-if="mayRaise && rules.length > 1" #acts><UiButton size="sm" @click="doing = { act: 'raise' }">{{ t('legal.law.raisePair') }}</UiButton></template>
    <p class="note">{{ t('legal.law.pairsNote') }}</p>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #acts="{ row }">
        <template v-if="row.pair.status === 'pending'">
          <ApprovalStep :approval="row.pair.approval" :may="mayDecide" :action="t('legal.law.mergeThem')" @ask="ask(row.pair)" @carry-out="doing = { act: 'approve', pair: row.pair }" />
          <UiButton v-if="mayDecide" variant="ghost" size="sm" @click="doing = { act: 'reject', pair: row.pair }">{{ t('legal.law.keepApart') }}</UiButton>
          <UiButton v-if="mayRaise" variant="ghost" size="sm" @click="doing = { act: 'withdraw', pair: row.pair }">{{ t('legal.law.takeBack') }}</UiButton>
        </template>
      </template>
    </RowList>
    <RefusalNote :reasons="refusals" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="changed" />
  </Tile>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
.note { max-inline-size: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
