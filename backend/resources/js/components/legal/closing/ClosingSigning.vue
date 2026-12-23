<script setup>
/* Who takes which part of one closing, everything that was asked and signed on it, and the file for an auditor. */
import { computed } from 'vue';
import ClosingPackages from './ClosingPackages.vue';
import ClosingParts from './ClosingParts.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { coversTheFigures } from '../../../lib/closing.js';
import { formatDateTime } from '../../../lib/format.js';
import { useClosingActs } from '../../../composables/useClosingActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { takeBack } = useClosingActs(computed(() => props.one));

const moment = (value) => formatDateTime(value, locale.value);

const TONES = { pending: 'warning', approved: 'positive', rejected: 'danger' };
const chain = computed(() => props.one.readiness.approval.chain.map((row) => {
    const undone = row.taken_back;
    const stands = row.status === 'approved' && !undone;

    return {
        key: row.id,
        row,
        name: inLocale(row, 'label', locale.value),
        about: [
            t('legal.closing.signing.asked', { name: asWritten(row.requested_by), date: moment(row.requested_at) }),
            row.decided_at && row.decided_by && t(`legal.closing.signing.by.${row.status}`, { name: asWritten(row.decided_by), date: moment(row.decided_at) }),
            row.qualification && t('legal.closing.signing.as', { standing: asWritten(row.qualification) }),
            stands && coversTheFigures(row) && t(row.binds_current_state ? 'legal.closing.signing.now' : 'legal.closing.signing.earlier'),
            undone && t('legal.closing.signing.takenBack', { name: asWritten(undone.by), date: moment(undone.at), reason: asWritten(undone.why) }),
        ],
        quote: row.note,
        state: t(`legal.closing.signing.status.${undone ? 'taken_back' : row.status}`),
        tone: undone ? 'neutral' : TONES[row.status] ?? 'neutral',
    };
}));
const mayTakeBack = ({ id }) => props.one.may.take_back.includes(id);
</script>

<template>
  <ClosingParts :one="one" :dialog="dialog" />

  <PageSection :title="t('legal.closing.signing.chain')">
    <NothingYet v-if="chain.length === 0" :text="t('legal.closing.signing.noChain')" />
    <RowList v-else :rows="chain">
      <template #acts="{ row: { row } }">
        <UiButton v-if="mayTakeBack(row)" variant="ghost" size="sm" @click="dialog.ask(takeBack(row.id, row.about))">{{ t('legal.closing.signing.takeBack') }}</UiButton>
      </template>
    </RowList>
  </PageSection>

  <ClosingPackages :one="one" />
</template>
