<script setup>
/*
 * What advisers from outside asked for that this period waits for.
 *
 * It is asked and answered under the engagement of the adviser. The adviser says which period it is
 * for, or whoever prepares the period says that it waits for a question that is open already.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import WorkOn from '../work/WorkOn.vue';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { wouldGiveUp } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

const TONES = { answered: 'positive', closed: 'positive', withdrawn: 'neutral' };
const offered = computed(() => props.one.readiness.adviser_requests_to_tie ?? []);
const asks = computed(() => props.one.readiness.adviser_requests ?? []);

/** What was asked for, or who asked where the words are not for this reader. */
const called = (row) => row.title ?? t('legal.closing.advice.untitled', { name: asWritten(row.asked_by) });
const asked = (row) => t('legal.adviser.askedBy', { who: asWritten(row.asked_by), date: day(row.asked_at) });

const note = computed(() => {
    if (asks.value.some(({ state }) => state === 'open')) return t('legal.closing.advice.note');

    return asks.value.length === 0 ? t('legal.closing.advice.none') : null;
});
const rows = computed(() => asks.value.map((row) => {
    const waits = row.state === 'open';

    return {
        key: row.id,
        row,
        name: called(row),
        to: row.link,
        about: [
            asked(row),
            row.is_title_withheld && t('legal.closing.advice.withheld'),
            waits && row.needed_on && { text: t('legal.adviser.neededOn', { date: day(row.needed_on) }), tone: row.needed_on < today() ? 'danger' : null },
            row.answered_by && t('legal.adviser.answeredBy', { who: asWritten(row.answered_by), date: day(row.answered_at) }),
        ],
        state: waits ? t('legal.closing.missing.holds') : saidIn(row.state_said, locale.value),
        tone: waits ? 'danger' : TONES[row.state],
    };
}));

const tie = () => ({
    title: t('legal.closing.advice.add'),
    body: [t('legal.closing.advice.addBody'), wouldGiveUp(props.one) && t('legal.closing.work.countsAsPreparing')].filter(Boolean).join(' '),
    action: t('legal.closing.advice.act'),
    fields: [{
        key: 'request', type: 'choice', label: t('legal.closing.advice.which'), required: true, wide: true,
        options: offered.value.map((row) => ({ value: row.id, label: inOneLine([row.title, asked(row)], locale.value) })),
        start: offered.value.length === 1 ? offered.value[0].id : '',
    }],
    send: ({ request }) => api.awaitRequest(props.one.id, request),
});

const untie = (row) => ({
    title: called(row),
    body: t('legal.closing.advice.untieBody'),
    action: t('legal.closing.advice.untie'),
    size: 'sm',
    send: () => api.awaitNoLonger(props.one.id, row.id),
});
</script>

<template>
  <Tile v-if="rows.length > 0 || offered.length > 0" :title="t('legal.closing.advice.title')">
    <template v-if="offered.length > 0" #acts><UiButton variant="secondary" size="sm" @click="dialog.ask(tie())">{{ t('legal.closing.advice.add') }}</UiButton></template>
    <RowList bare v-if="rows.length > 0" :rows="rows">
      <template #within="{ row: { row } }"><WorkOn v-if="row.work" :work="[row.work]" bare @changed="dialog.done()" /></template>
      <template #acts="{ row: { row } }">
        <UiButton v-if="row.may_untie" variant="ghost" size="sm" @click="dialog.ask(untie(row))">{{ t('legal.closing.advice.untie') }}</UiButton>
      </template>
    </RowList>
    <NoteLine v-if="note" class="note-foot" :notes="[note]" />
  </Tile>
</template>
