<script setup>
/*
 * Gaps under their kind, as many names beside each other as there is room for. What all of one kind have in common, what is asked for and what
 * speaks against it, is said once at the head of the kind; a name carries only what is its own.
 *
 *     <GapNames :kinds="[{ key, name, says: [text], against: [text], rows: [{ id, to, name, says, against, seen, state }] }]" />
 */
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ kinds: { type: Array, required: true } });
const { t } = useI18n();
</script>

<template>
  <div class="kinds">
    <section v-for="one in kinds" :key="one.key">
      <header>
        <h3>{{ one.name }}</h3>
        <p v-if="one.says">{{ isolateFigures(one.says) }}</p>
        <p v-if="one.against"><span>{{ t('strategy.markets.gap.against') }}</span> {{ isolateFigures(one.against) }}</p>
      </header>
      <ul>
        <li v-for="row in one.rows" :key="row.id">
          <OpenableName :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName>
          <p v-if="row.says">{{ isolateFigures(row.says) }}</p>
          <p v-if="row.against"><span>{{ t('strategy.markets.gap.against') }}</span> {{ isolateFigures(row.against) }}</p>
          <small>{{ isolateFigures(row.seen) }}</small>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-6); min-width: 0; }
.kinds section { display: grid; gap: var(--space-3) var(--space-5); min-width: 0; }
.kinds h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.kinds p { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.kinds p span { color: var(--text-3); }
.kinds p span::after { content: ':'; }
.kinds ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.kinds li { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.kinds small { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 1000px) { .kinds section { grid-template-columns: 15rem minmax(0, 1fr); } }
</style>
