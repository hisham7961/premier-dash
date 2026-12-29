<script setup>
/*
 * Past periods in their order, each with two columns: the tax on record, solid, and what the rule of its own days gives, hatched because
 * it is worked out. A period where the two agree is a low block, and one that could not be compared an empty place. Each that differs is
 * opened by a press.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, state }` in order. */
    periods: { type: Array, required: true },
    findings: { type: Array, required: true },
    name: { type: Function, required: true },
});
defineEmits(['open']);
const { t } = useI18n();

const figure = (row, key) => { const value = Number(row?.figures?.[key]); return Number.isFinite(value) ? Math.max(0, value) : 0; };
const groups = computed(() => props.periods.map((period) => ({ ...period, rows: props.findings.filter((row) => row.affected_periods.includes(period.key) && row.figures?.tax_estimated !== undefined) })));
const largest = computed(() => Math.max(1, ...props.findings.flatMap((row) => [figure(row, 'tax_recorded'), figure(row, 'tax_estimated')])));
const high = (row, key) => `${Math.max(2, (figure(row, key) / largest.value) * 100)}%`;
</script>

<template>
  <div class="beside">
    <ol class="beside__periods">
      <li v-for="period in groups" :key="period.key" :class="`is-${period.state}`">
        <template v-if="period.rows.length > 0">
          <button v-for="row in period.rows" :key="row.id" type="button" class="beside__pair" @click="$emit('open', row.id)">
            <span class="beside__columns" aria-hidden="true"><i class="is-record" :style="{ blockSize: high(row, 'tax_recorded') }" /><i class="is-rule hatched hatched--worked-out" :style="{ blockSize: high(row, 'tax_estimated') }" /></span>
            <span class="beside__name">{{ name(period.key) }}</span>
            <span v-if="row.figures.difference !== undefined && periods.length <= 8" class="beside__apart"><MoneyText :value="row.figures.difference" :currency="row.currency" :decimals="row.currency_decimals" /></span>
          </button>
        </template>
        <span v-else class="beside__pair"><span class="beside__columns" aria-hidden="true"><i class="is-whole" :class="{ hatched: period.state === 'not_checked' }" /></span><span class="beside__name">{{ name(period.key) }}</span></span>
      </li>
    </ol>
    <ul class="beside__key"><li><i class="is-record" aria-hidden="true" />{{ t('legal.audit.col.recorded') }}</li><li><i class="is-rule hatched hatched--worked-out" aria-hidden="true" />{{ t('legal.audit.col.byRule') }}</li><li v-if="periods.some(({ state }) => state === 'not_checked')"><i class="hatched" aria-hidden="true" />{{ t('legal.audit.law.notCompared') }}</li></ul>
  </div>
</template>

<style scoped>
.beside__periods { display: flex; gap: var(--space-2); margin: 0; padding: 0 0 var(--space-1); overflow-x: auto; list-style: none; }
.beside__periods li { display: flex; flex: 1 0 58px; gap: var(--space-1); min-inline-size: 0; }
.beside__pair { display: grid; flex: 1; grid-template-rows: 176px auto; align-content: start; gap: var(--space-1); min-inline-size: 0; padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-0); line-height: var(--leading-body); text-align: center; }
button.beside__pair { cursor: pointer; }
.beside__columns { display: flex; align-items: flex-end; justify-content: center; gap: var(--space-1); }
.beside__columns i { flex: 1; max-inline-size: 46px; border-radius: var(--corner-small); }
button.beside__pair:hover i { filter: brightness(1.12); }
.beside__name { margin-block-start: var(--space-1); font-weight: var(--weight-name); }
.beside__apart { color: var(--text-2); }
.is-record { background: var(--sky-fill); }
.is-whole { block-size: 20px; }
.is-examined .is-whole { background: var(--sky-hue); }
.is-not_checked .is-whole { block-size: 100%; max-inline-size: none; }
.is-not_attempted .is-whole { background: var(--rest); }
@media (max-width: 640px) { .beside__periods { gap: var(--space-1); } .beside__periods li { flex-basis: 38px; } .beside__apart { display: none; } }
.beside__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.beside__key li { display: flex; align-items: center; gap: var(--space-2); }
.beside__key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
</style>
