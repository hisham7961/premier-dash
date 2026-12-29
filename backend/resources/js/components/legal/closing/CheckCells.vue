<script setup>
/* Every check of the books as a cell: something found, something found and explained, one that could not be made, and nothing found. */
import { computed } from 'vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ findings: { type: Array, required: true }, notChecked: { type: Array, default: () => [] } });
const { t, tn, locale } = useI18n();
const name = (row) => inLocale(row, 'label', locale.value);

/** What was found first, then what could not be looked at, then the rest. */
const cells = computed(() => [
    ...props.findings.filter(({ status }) => status !== 'clean').map((row) => ({ key: row.key, is: row.explanation ? 'said' : 'found', name: name(row), said: row.explanation ? t('legal.closing.checks.explained') : tn('legal.closing.checks.found', row.affected) })),
    ...props.notChecked.map((row) => ({ key: row.key, is: 'not', name: name(row), said: t(row.nothing_to_check ? 'legal.closing.checks.nothing' : 'legal.closing.checks.notChecked') })),
    ...props.findings.filter(({ status }) => status === 'clean').map((row) => ({ key: row.key, is: 'clean', name: name(row), said: t('legal.closing.checks.clean') })),
]);
</script>

<template>
  <ul v-if="cells.length > 0" class="cells">
    <li v-for="cell in cells" :key="cell.key" :class="`cell--${cell.is}`"><i aria-hidden="true" /><span>{{ cell.name }}</span><b>{{ cell.said }}</b></li>
  </ul>
</template>

<style scoped>
.cells { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-2); margin: 0 0 var(--space-5); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.cells li { display: grid; grid-template-rows: 92px 1fr auto; gap: var(--space-1); }
.cells i { border-radius: var(--corner-small); background: linear-gradient(to top, var(--sky-hue), color-mix(in srgb, var(--sky-hue) 72%, white)); }
.cells span { color: var(--text-2); }
.cells b { font-weight: var(--weight-name); }
.cell--found i { background: var(--coral-hue); }
.cell--said i { background: var(--graphite-hue); }
.cell--not i { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 9px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
@media (max-width: 640px) { .cells li { grid-template: auto auto / 44px minmax(0, 1fr); gap: 0 var(--space-3); } .cells i { grid-row: 1 / 3; min-block-size: 44px; } }
</style>
