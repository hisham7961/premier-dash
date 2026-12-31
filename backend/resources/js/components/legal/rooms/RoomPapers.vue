<script setup>
/*
 * The papers of a room: what the guest may do with each, how much of it they have done, and what
 * stands in the way of one going out while there is still something to do about it.
 */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import RowList from '../RowList.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { titleOf } from '../../../lib/legalWords.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    papers: { type: Array, required: true },
    entity: { type: Number, required: true },
    /** The room is over, so nothing in it is waiting for anything. */
    over: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });

/** Who put them in, where it was one person every time: said once under them. */
const byOne = computed(() => (props.papers.every((paper) => paper.added_by === props.papers[0].added_by) ? theUsual(props.papers.map((paper) => paper.added_by)) : null));

const rows = computed(() => props.papers.map((paper) => ({
    key: paper.id,
    of: paper,
    name: titleOf(paper, locale.value) ?? t('legal.document.nameWithheld'),
    to: { name: 'legal.document', params: { document: paper.document_id }, query: { entity: props.entity } },
    about: [
        t('legal.room.paper.use', { use: inLocale(paper.allows_label, 'name', locale.value), version: n(paper.version) }),
        paper.allows === 'download' && t('legal.room.paper.copies', { taken: n(paper.downloads), of: n(paper.download_limit) }),
        paper.is_redacted_copy && t('legal.room.paper.redacted'),
        paper.newer && t('legal.room.paper.newer', { version: n(paper.newer.version) }),
        byOne.value === null && t('legal.room.paper.addedBy', { who: asWritten(paper.added_by) }),
        ...paper.in_the_way.map((one) => ({ text: inLocale(one, 'text', locale.value), tone: 'danger' })),
    ],
    ...(paper.released || props.over ? {} : { state: t('legal.room.paper.notReleased'), tone: 'warning' }),
})));
</script>

<template>
  <RowList :rows="rows">
    <template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :paper="row.of" /></template>
  </RowList>
  <ListNotes v-if="byOne !== null" :notes="[t('legal.frame.everyRow', { state: t('legal.room.paper.addedBy', { who: asWritten(byOne) }) })]" />
</template>
