<script setup>
/* How far an employee may go by itself, one to four, each with what it means, and from the third on what it may begin. */
import { computed, useId } from 'vue';
import TickList from '../../legal/TickList.vue';
import { BEGINS_FROM, ON_A_SCHEDULE_FROM } from '../../../lib/workforce/studio.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    legend: { type: String, required: true },
    /** `levels` and `may_begin` of `GET studio/choices`. */
    choices: { type: Object, required: true },
    /** It works on a schedule now, which the first level takes away. */
    hasSchedule: { type: Boolean, default: false },
});
const level = defineModel({ type: Number, required: true });
const mayBegin = defineModel('mayBegin', { type: Array, default: () => [] });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.studio.level.${key}`);
const name = useId();
const begins = computed(() => props.choices.may_begin.map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
</script>

<template>
  <div class="level">
    <fieldset>
      <legend class="sr-only">{{ legend }}</legend>
      <label v-for="one in choices.levels" :key="one.key" class="level__one" :class="{ 'level__one--on': one.key === level }">
        <input type="radio" :name="name" :value="one.key" :checked="one.key === level" @change="level = one.key" />
        <span class="level__words"><strong>{{ inLocale(one, 'name', locale) }}</strong><span>{{ inLocale(one, 'says', locale) }}</span></span>
      </label>
    </fieldset>
    <p v-if="level < ON_A_SCHEDULE_FROM && hasSchedule" class="level__note" role="status">{{ word('losesSchedule') }}</p>
    <p v-if="level >= BEGINS_FROM" class="level__note">{{ word('governed') }}</p>
    <TickList v-if="level >= BEGINS_FROM" v-model="mayBegin" :legend="word('mayBegin')" :options="begins" />
  </div>
</template>

<style scoped>
.level { display: grid; gap: 14px; }
fieldset { display: grid; gap: 8px; margin: 0; padding: 0; border: 0; min-width: 0; }
.level__one { display: flex; align-items: flex-start; gap: 12px; padding: 12px 14px; border: 1px solid var(--border); border-radius: var(--radius-md); cursor: pointer; }
.level__one:hover { border-color: var(--border-strong); }
.level__one--on { border-color: var(--brand-ink); background: var(--brand-50); }
.level__one input { margin-block-start: 5px; }
.level__words { display: grid; gap: 2px; line-height: 1.6; }
.level__words span { font-size: 13px; color: var(--text-muted); }
.level__note { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
