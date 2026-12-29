<script setup>
/* Everything that was asked and signed on one filing, and which document each covers. */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { APPROVAL, SENDING } from '../../../lib/filings.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const moment = (value) => formatDateTime(value, locale.value);

const TONES = { pending: 'warning', approved: 'positive', rejected: 'danger' };
const NAMES = { [APPROVAL]: 'approval', [SENDING]: 'sending' };
const rows = computed(() => props.one.requests.map((row) => ({
    key: row.id,
    name: t(`legal.filing.signing.${NAMES[row.operation] ?? 'review'}`),
    about: [
        t('legal.filing.signing.asked', { name: asWritten(row.requested_by), date: moment(row.requested_at) }),
        row.decided_at && row.decided_by && t(`legal.filing.signing.by.${row.status}`, { name: asWritten(row.decided_by), date: moment(row.decided_at) }),
        row.qualification && t('legal.filing.signing.as', { standing: asWritten(row.qualification) }),
        row.status === 'approved' && row.operation !== SENDING && t(row.stands ? 'legal.filing.signing.now' : 'legal.filing.signing.earlier'),
    ],
    quote: row.note,
    state: t(`legal.filing.signing.status.${row.status}`),
    tone: TONES[row.status] ?? 'neutral',
})));
</script>

<template>
  <Sheet :title="t('legal.filing.signing.title')">
    <SheetPart>
    <NothingYet v-if="rows.length === 0" :text="t('legal.filing.signing.none')" />
    <RowList bare v-else :rows="rows" />
    </SheetPart>
  </Sheet>
</template>
