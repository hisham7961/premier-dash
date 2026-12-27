<script setup>
/*
 * The amounts of money read in a letter, each with the words it was read from, until one of them is
 * recorded as what the letter wants.
 *
 * How serious a letter is counts an amount that is recorded, so none of these does anything before
 * somebody takes one over. The same button settles it on the document.
 */
import { computed, ref } from 'vue';
import PageSection from '../../PageSection.vue';
import ReadList from '../ReadList.vue';
import ReadRow from '../ReadRow.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { mayChange } from '../../../lib/letterSteps.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useLetterActs } from './useLetterActs.js';
import { useI18n } from '../../../i18n/index.js';
import { valueText } from '../../../lib/legalWords.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { busy, refusals, act, mayFile } = useLetterActs(props, emit);

const amounts = computed(() => props.letter.paper?.amounts ?? []);
const waiting = computed(() => amounts.value.length > 0 && !props.letter.stated_amount && !props.letter.stated_amount_withheld && mayChange(props.letter));
/** Withheld together or not at all: they are figures of one letter. */
const withheld = computed(() => amounts.value.find((row) => row.masked) ?? null);
const mayDecide = computed(() => mayFile.value && !props.letter.masked);

const acting = ref(null);
function settle(row, none) {
    acting.value = row.id;

    return act('extraction-review', { field: 'stated_amount', saw_value: row.value_sha256, ...(none ? { none } : {}) });
}
</script>

<template>
  <PageSection v-if="waiting" :title="t('legal.letter.read.title')" :subtitle="withheld ? null : t('legal.letter.read.subtitle')">
    <p v-if="withheld" class="quiet">{{ t('legal.letter.read.withheld') }} {{ saidIn(withheld.withheld_because, locale) }}</p>
    <ReadList v-else>
      <ReadRow v-for="row in amounts" :key="row.id" :name="t(`legal.document.valueKind.${row.kind}`)" :passage="row">
        <template v-if="row.state === 'confirmed'" #marks><StatusChip tone="positive" :label="t('legal.letter.read.onPaper')" /></template>
        <template #value><bdi>{{ isolateFigures(valueText(row.value, { t, tn, locale })) }}</bdi></template>
        <RefusalNote v-if="acting === row.id" class="refused" :reasons="refusals" />
        <template v-if="mayDecide" #acts>
          <UiButton size="sm" variant="secondary" :loading="busy && acting === row.id" @click="settle(row, false)">{{ t('legal.letter.read.record') }}</UiButton>
          <UiButton v-if="row.state === 'proposed'" size="sm" variant="ghost" @click="settle(row, true)">{{ t('legal.letter.read.leave') }}</UiButton>
        </template>
      </ReadRow>
    </ReadList>
  </PageSection>
</template>

<style scoped>
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.refused { margin-block-start: var(--space-2); }
</style>
