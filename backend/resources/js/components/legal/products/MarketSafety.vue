<script setup>
/*
 * The seven kinds of safety evidence a market may ask for, held, past their review, or absent.
 *
 * All seven are listed whichever are on file: the ones that are not are what somebody has to see.
 */
import { computed } from 'vue';
import FindingRows from '../FindingRows.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { endingSoon, safetyTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    opening: { type: String, default: null },
});
const { t, locale } = useI18n();
const date = (value) => formatDate(value, locale.value);

/** Who read it and when it is due again, as far as that is known. */
const review = (row) => [
    row.reviewed_by && t('legal.products.file.reviewedSays', { who: asWritten(row.reviewed_by), on: date(row.reviewed_on) }),
    row.review_due_on && t('legal.products.file.nextReview', { on: date(row.review_due_on) }),
].filter(Boolean).join(' ');

const RANK = { stale: 0, held: 1, absent: 2 };
const rows = computed(() => [...props.file.safety]
    .sort((a, b) => Number(b.required_by !== null) - Number(a.required_by !== null) || RANK[a.state] - RANK[b.state])
    .map((row) => ({
        key: row.kind,
        name: t(`legal.products.file.safetyKind.${row.kind}`),
        about: [row.title && asWritten(row.title), row.required_by && t('legal.products.file.required')].filter(Boolean).join('. '),
        state: t(`legal.products.file.safetyState.${row.state}`),
        tone: row.state === 'absent' && row.required_by ? 'danger' : safetyTone(row.state),
        says: review(row),
        due: endingSoon(props.file, 'safety_document').get(row.document_id),
    })));
</script>

<template>
  <PageSection :title="t('legal.products.file.safety')">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" @click="acts.addSafety()">{{ t('legal.products.file.addSafety') }}</UiButton>
    </template>
    <FindingRows :rows="rows">
      <template v-if="acts.mayAssign" #act="{ row }">
        <UiButton v-if="row.due" size="sm" variant="ghost" :loading="opening === `renew-safety_document-${row.due.id}`" @click="acts.renew(row.due)">{{ t('legal.products.file.assignReview') }}</UiButton>
      </template>
    </FindingRows>
  </PageSection>
</template>
