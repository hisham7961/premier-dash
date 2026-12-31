<script setup>
/*
 * What one period may be closed without: what is missing, why the business goes on without it, until
 * when, and the two approvers who accept that.
 */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { closing as api, legal } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { someOf } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { useClosingActs } from '../../../composables/useClosingActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { signature, reason, takeBack } = useClosingActs(computed(() => props.one));

const day = (value) => formatDate(value, locale.value);
const names = (list) => someOf(list, { t, locale: locale.value });
const word = (key, slots) => t(`legal.closing.exceptions.${key}`, slots);

const TONES = { asked: 'warning', accepted: 'info', ran_out: 'danger' };

/** Who has said yes, who still can, and why this reader cannot. */
const answers = ({ waiting }) => (waiting === null ? [] : [
    waiting.first_signed && word('first', { name: asWritten(waiting.first_signed.by) }),
    waiting.who.length > 0 ? word('waits', { names: names(waiting.who) }) : word('nobody'),
    !waiting.may_decide && waiting.why_not?.[locale.value],
]);

const asked = computed(() => props.one.readiness.exceptions);
const rows = computed(() => asked.value.map((row) => {
    const accepted = row.accepted_by.filter(({ taken_back: takenBack }) => !takenBack).map(({ name }) => name);
    const undone = row.accepted_by.find(({ taken_back: takenBack }) => takenBack)?.taken_back;

    return {
        key: row.id,
        row,
        name: inLocale(row, 'missing', locale.value),
        about: [
            word('asked', { name: asWritten(row.asked_by), date: day(row.asked_at), until: day(row.until) }),
            row.accepted_at && accepted.length > 0 && word('accepted', { names: names(accepted), until: day(row.until) }),
            ...answers(row),
            row.refused_because && word('refused', { reason: asWritten(row.refused_because) }),
            undone && t('legal.closing.signing.takenBack', { name: asWritten(undone.by), date: day(undone.at), reason: asWritten(undone.why) }),
            ['asked', 'accepted'].includes(row.state) && !row.still_missing && word('doneSince'),
        ],
        quote: row.because,
        state: word(`state.${row.state}`),
        tone: TONES[row.state] ?? 'neutral',
    };
}));

/* ── Asking, and answering ─────────────────────────────────────────────────────────────── */

const isAsked = (hold) => asked.value.some((row) => row.state === 'asked' && row.about === hold.reason && row.subject === hold.subject);
const askable = computed(() => props.one.readiness.holding_the_close.filter((hold) => hold.may_be_accepted && !isAsked(hold)));
const mayAsk = computed(() => props.one.may.ask_exception && askable.value.length > 0);

const ask = () => ({
    title: word('ask'),
    action: word('action'),
    body: word('note'),
    said: word('said'),
    fields: [
        {
            key: 'hold_digest', type: 'choice', label: word('what'), required: true, wide: true,
            options: askable.value.map((hold) => ({ value: hold.digest, label: inLocale(hold, 'detail', locale.value) })),
            start: askable.value.length === 1 ? askable.value[0].digest : undefined,
        },
        { key: 'because', type: 'long', label: word('because'), required: true },
        { key: 'until', type: 'date', label: word('until'), hint: word('untilHint'), required: true },
    ],
    send: (body) => api.askException(props.one.id, body),
});

const accept = (row) => ({
    title: word('accept'),
    about: inLocale(row, 'missing', locale.value),
    action: word('accept'),
    body: word('acceptBody', { until: day(row.until) }),
    fields: signature(),
    send: (typed) => legal.approveRequest(row.waiting.approval_id, { seen_digest: row.waiting.digest, ...typed }),
});

const refuse = (row) => ({
    title: word('refuse'),
    about: inLocale(row, 'missing', locale.value),
    action: word('refuse'),
    body: word('refuseBody'),
    fields: reason(word('whyRefuse')),
    send: (typed) => legal.rejectRequest(row.waiting.approval_id, { seen_digest: row.waiting.digest, ...typed }),
});
</script>

<template>
  <Tile v-if="rows.length > 0 || mayAsk" :title="word('title')">
    <template v-if="mayAsk && rows.length > 0" #acts><UiButton variant="secondary" size="sm" @click="dialog.ask(ask())">{{ word('ask') }}</UiButton></template>
    <NothingYet v-if="rows.length === 0" :text="word('none')">
      <UiButton variant="secondary" size="sm" @click="dialog.ask(ask())">{{ word('ask') }}</UiButton>
    </NothingYet>
    <RowList bare v-else :rows="rows">
      <template #acts="{ row: { row } }">
        <UiButton v-if="row.waiting?.may_decide" variant="secondary" size="sm" @click="dialog.ask(accept(row))">{{ word('accept') }}</UiButton>
        <UiButton v-if="row.waiting?.may_send_back" variant="ghost" size="sm" @click="dialog.ask(refuse(row))">{{ word('refuse') }}</UiButton>
        <UiButton v-if="row.may_take_back.length > 0" variant="ghost" size="sm" @click="dialog.ask(takeBack(row.may_take_back[0], 'legal.closing_exception.accept', inLocale(row, 'missing', locale)))">{{ t('legal.closing.signing.takeBack') }}</UiButton>
      </template>
    </RowList>
    <NoteLine class="note-foot" :notes="[word('note')]" />
  </Tile>
</template>
