<script setup>
/* How often each subject is looked at, with what it was before anybody changed it. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import PageSection from '../../PageSection.vue';
import UiSelect from '../../UiSelect.vue';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    subjects: { type: Array, required: true },
    /** Every rhythm there is. */
    cadences: { type: Array, required: true },
    /** `{ subject: cadence }`, saved or not. */
    chosen: { type: Object, required: true },
});
const emit = defineEmits(['choose']);

const { t, locale } = useI18n();
/** Those somebody changed are what a reader comes back for. What is chosen here and not saved yet moves no row. */
const isUsual = (row) => row.cadence.code === row.default.code;
const arranged = computed(() => [...props.subjects].sort((a, b) => isUsual(a) - isUsual(b)));
const choose = (subject, cadence) => emit('choose', { ...props.chosen, [subject]: cadence });
</script>

<template>
  <PageSection id="often" :title="t('legal.centre.often')" :subtitle="t('legal.centre.oftenIntro')">
    <FirstFew v-slot="{ rows }" :rows="arranged" :most="8"><ul class="list">
      <li v-for="{ subject, default: usual } in rows" :key="subject.code">
        <label :for="`often-${subject.code}`" class="list__what">
          {{ said(subject, locale) }}
          <span v-if="chosen[subject.code] !== usual.code" class="list__usual">{{ t('legal.centre.usually', { cadence: said(usual, locale) }) }}</span>
        </label>
        <UiSelect
          :id="`often-${subject.code}`"
          class="list__often"
          :model-value="chosen[subject.code]"
          :options="cadences.map((one) => ({ value: one.code, label: said(one, locale) }))"
          @update:model-value="choose(subject.code, $event)"
        />
      </li>
    </ul></FirstFew>
  </PageSection>
</template>

<style scoped>
.list { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.list > li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-5); padding: var(--space-2) var(--space-4); }
.list > li + li { border-block-start: 1px solid var(--border); }
.list__what { flex: 1; font-size: var(--type-1); line-height: var(--leading-body); }
.list__usual { display: block; font-size: var(--type-1); color: var(--text-muted); }
.list__often { width: 11rem; flex: none; }
</style>
