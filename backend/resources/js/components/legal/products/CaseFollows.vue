<script setup>
/*
 * Who has to be told of a report of harm or of a recall, and by when: a line for each duty the rules began with it, its day at the end
 * and the letter asked for beside it. The letters there are stand under them. What holds nothing takes no room here.
 */
import DaysAway from '../DaysAway.vue';
import RefusalNote from '../RefusalNote.vue';
import RowList from '../RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** From `useCaseFollows()`. */
    follows: { type: Object, required: true },
    /** Whether this reader may write to an authority about it. */
    mayWrite: { type: Boolean, default: false },
});
const { t } = useI18n();
const here = (key, words) => t(`legal.products.follows.${key}`, words);
const about = (duty) => [duty.doubt, duty.toWhom, duty.by, ...duty.how];
</script>

<template>
  <Tile v-if="follows.duties.value.length > 0" :title="here('duties')" :wide="follows.letters.value.length > 0 ? 7 : 12">
    <p v-if="follows.note.value" class="note">{{ follows.note.value }}</p>
    <RowList bare :rows="follows.duties.value.map((duty) => ({ ...duty, about: about(duty) }))">
      <template #aside="{ row }"><DaysAway v-if="row.waits" :on="row.waits" /></template>
      <template v-if="mayWrite" #acts="{ row }">
        <UiButton size="sm" :loading="follows.busy.value" :aria-label="here('prepareFor', { duty: row.name })" @click="follows.write(row.key)">{{ here('prepare') }}</UiButton>
      </template>
    </RowList>
  </Tile>
  <Tile v-if="follows.letters.value.length > 0" :title="here('letters')" :wide="follows.duties.value.length > 0 ? 5 : 12">
    <template v-if="mayWrite" #acts><UiButton size="sm" :loading="follows.busy.value" @click="follows.write()">{{ here('prepareOther') }}</UiButton></template>
    <RowList bare :rows="follows.letters.value" />
    <template #foot><p class="note">{{ here('lettersNote') }}</p></template>
  </Tile>
  <RefusalNote class="refused" :reasons="follows.refusals.value" />
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.refused { grid-column: 1 / -1; }
</style>
