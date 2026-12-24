<script setup>
/* One draft beside the approved rule it would replace: what each says, and the two passages they were taken from. */
import { computed } from 'vue';
import Differences from '../law/Differences.vue';
import FoldedPart from '../FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import TextComparison from '../source/TextComparison.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** One line of the comparison: `{ draft, approved, says, differs, passages }`. */
    line: { type: Object, required: true },
});

const { t, locale } = useI18n();
const TONES = { same: 'neutral', differs: 'warning', new: 'info' };
const name = computed(() => {
    const { approved } = props.line;
    if (approved === null) return null;
    const words = { name: asWritten(inLocale(approved, 'title', locale.value)), date: formatDate(approved.effective_from, locale.value) };

    return t(`legal.lawSearch.beside.${approved.effective_from ? 'approved' : 'approvedNoDay'}`, words);
});
</script>

<template>
  <div class="beside">
    <p class="beside__says"><StatusChip :tone="TONES[line.says.code] ?? 'neutral'" :label="said(line.says, locale)" /></p>
    <p v-if="name" class="beside__rule"><OpenableName :to="{ name: 'legal.rule', params: { version: line.approved.version_id } }">{{ name }}</OpenableName></p>
    <Differences v-if="line.differs.length > 0" :differs="line.differs" />
    <FoldedPart v-if="line.passages" :label="t('legal.lawSearch.beside.passages')"><TextComparison :comparison="line.passages" /></FoldedPart>
  </div>
</template>

<style scoped>
.beside { display: grid; gap: 4px; margin-block-start: 8px; }
.beside p { margin: 0; font-size: 13px; line-height: 1.7; }
.beside__rule { font-weight: 600; }
</style>
