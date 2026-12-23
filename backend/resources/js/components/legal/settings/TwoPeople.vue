<script setup>
/*
 * Which decisions take a second person.
 *
 * Asking for one where nobody else may decide would leave a decision nobody can take, so the switch
 * is closed there and says why. Some always take two, by what they are: those are named and not
 * offered as a choice.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import PageSection from '../../PageSection.vue';
import UiSwitch from '../../UiSwitch.vue';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    decisions: { type: Array, required: true },
    /** The codes chosen now, saved or not. */
    chosen: { type: Array, required: true },
});
const emit = defineEmits(['choose']);

const { t, tn, locale } = useI18n();

const offered = computed(() => props.decisions.filter((one) => !one.always_needs_two));
const fixed = computed(() => props.decisions.filter((one) => one.always_needs_two));

/** One that is on can still be turned off, whoever is left to decide it. */
const isClosed = (one) => one.who_may_decide < 2 && !props.chosen.includes(one.code);
const why = ({ who_may_decide: n }) => ({ 0: t('legal.centre.nobody'), 1: t('legal.centre.onlyOne') }[n] ?? null);
const choose = (code, on) => emit('choose', on ? [...props.chosen, code] : props.chosen.filter((one) => one !== code));
</script>

<template>
  <PageSection :title="t('legal.centre.twoPeople')" :subtitle="t('legal.centre.twoPeopleIntro')">
    <FirstFew v-slot="{ rows }" :rows="offered" :most="8"><ul class="list">
      <li v-for="one in rows" :key="one.code">
        <div class="list__what">
          <UiSwitch :model-value="chosen.includes(one.code)" :disabled="isClosed(one)" :label="said(one, locale)" @update:model-value="choose(one.code, $event)" />
          <p v-if="why(one)" class="list__why">{{ why(one) }}</p>
        </div>
        <span v-if="!why(one)" class="list__who">{{ isolateFigures(tn('legal.centre.people', one.who_may_decide)) }}</span>
      </li>
    </ul></FirstFew>
    <template v-if="fixed.length > 0">
      <p class="always">{{ t('legal.centre.always') }}</p>
      <FirstFew v-slot="{ rows }" :rows="fixed" :most="6"><ul class="names"><li v-for="one in rows" :key="one.code">{{ said(one, locale) }}</li></ul></FirstFew>
    </template>
  </PageSection>
</template>

<style scoped>
.list { margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.list > li { display: flex; align-items: center; justify-content: space-between; gap: 4px 20px; padding: 8px 16px; }
.list > li + li { border-block-start: 1px solid var(--border); }
.list__what { flex: 1; min-width: 0; }
.list__why { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.list__who { flex: none; font-size: 13px; color: var(--text-muted); }
.always { margin: 16px 0 4px; font-size: 13.5px; font-weight: 600; line-height: 1.7; }
.names { margin: 0; padding-inline-start: 1.2em; font-size: 14px; line-height: 1.8; color: var(--text-muted); }
@media (min-width: 900px) { .names { columns: 2; column-gap: 32px; } .names li { break-inside: avoid; } }
</style>
