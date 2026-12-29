<script setup>
/* What changed, newest first: the sentence, and in one quiet line at whom, the days it was seen, and what is doubtful in it. What it rests on is one click away. */
import { computed, ref } from 'vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import ListNotes from '../../legal/ListNotes.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';
import { WEIGHT_TONES } from '../../../lib/strategy/look.js';

const props = defineProps({
    changes: { type: Array, required: true },
    /** With the way to the followed thing. On its own page that would lead nowhere. */
    leads: { type: Boolean, default: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.look.changes.${key}`, values);
const opened = ref(null);
const rows = computed(() => props.changes.map((one) => ({
    key: one.id, one, name: sentenceOf(one.said, locale.value), to: props.leads ? `/strategy/watched/${one.item_id}` : null, state: said(one.weight, locale.value), tone: WEIGHT_TONES[one.weight.code],
    about: [
        [
            props.leads && one.item ? word('at', { name: one.item, kind: said(one.watched, locale.value) }) : null,
            one.published_on ? word('published', { day: formatDate(one.published_on, locale.value) }) : null,
            one.happened_on ? word('happened', { day: formatDate(one.happened_on, locale.value) }) : null,
            word('observed', { when: formatDateTime(one.observed_at, locale.value) }),
            one.seen_before_at ? word('before', { when: formatDateTime(one.seen_before_at, locale.value) }) : null,
        ].filter(Boolean).join('. '),
        one.names?.length > 1 ? word('names', { names: one.names.join(locale.value === 'ar' ? '، ' : ', ') }) : null,
        ...one.doubts.map((doubt) => ({ text: said(doubt, locale.value), tone: 'danger' })),
    ],
})));
const { isSaid, usual } = useUsualState(() => rows.value);
</script>

<template>
  <RowList :rows="rows.map((row) => (isSaid(row) ? row : { ...row, state: null }))">
    <template #acts="{ row }"><UiButton size="sm" variant="ghost" @click="opened = row.one">{{ t('strategy.parts.evidence.open') }}</UiButton></template>
  </RowList>
  <ListNotes v-if="usual.length > 0" :notes="usual" />
  <EvidenceDialog :path="opened ? `/watch-changes/${opened.id}` : null" :what="opened ? sentenceOf(opened.said, locale) : null" @close="opened = null" />
</template>
