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
    /** One line of the comparison: `{ draft, approved, others, says, differs, passages }`. */
    line: { type: Object, required: true },
});

const { t, locale } = useI18n();
const TONES = { same: 'neutral', differs: 'warning', several: 'warning', later: 'warning', new: 'info' };
const named = (rule, key) => t(`legal.lawSearch.beside.${key}${rule.effective_from ? '' : 'NoDay'}`, { name: asWritten(inLocale(rule, 'title', locale.value)), date: formatDate(rule.effective_from, locale.value) });
const name = computed(() => (props.line.approved === null ? null : named(props.line.approved, 'approved')));
const others = computed(() => (props.line.others ?? []).map((rule) => ({ id: rule.version_id, name: named(rule, props.line.approved === null ? 'other' : 'also') })));
</script>

<template>
  <div class="beside">
    <p class="beside__says"><StatusChip :tone="TONES[line.says.code] ?? 'neutral'" :label="said(line.says, locale)" /></p>
    <p v-if="name" class="beside__rule"><OpenableName :to="{ name: 'legal.rule', params: { version: line.approved.version_id } }">{{ name }}</OpenableName></p>
    <p v-for="one in others" :key="one.id" class="beside__rule"><OpenableName :to="{ name: 'legal.rule', params: { version: one.id } }">{{ one.name }}</OpenableName></p>
    <Differences v-if="line.differs.length > 0" :differs="line.differs" />
    <FoldedPart v-if="line.passages" :label="t('legal.lawSearch.beside.passages')"><TextComparison :comparison="line.passages" /></FoldedPart>
  </div>
</template>

<style scoped>
.beside { display: grid; gap: var(--space-1); margin-block-start: var(--space-2); }
.beside p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.beside__rule { font-weight: 500; }
</style>
