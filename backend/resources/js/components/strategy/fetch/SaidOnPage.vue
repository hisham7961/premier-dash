<script setup>
/*
 * What a public page says of each thing on it: the name of the thing, and under it each value large beneath what it is, with how it was found
 * where that differs, what is doubted, the words it was read from and their translation. `leads` is the piece that leads: no ground of its own.
 *
 *     <SaidOnPage :things="[{ key, name, rows: [{ id, label, value, how, doubts, quoted, language, translations }] }]" leads />
 */
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({ things: { type: Array, required: true }, leads: { type: Boolean, default: false } });
</script>

<template>
  <ul class="things" :class="{ 'is-leading': leads, 'is-one': things.length === 1 }">
    <li v-for="thing in things" :key="thing.key" :class="{ 'is-short': thing.rows.length === 1 }">
      <h3 v-if="thing.name"><bdi>{{ thing.name }}</bdi></h3>
      <dl>
        <div v-for="fact in thing.rows" :key="fact.id" :class="{ 'is-long': String(fact.value).length > 24, 'is-wide': String(fact.value).length > 9 }">
          <dt>{{ fact.label }}</dt>
          <dd>
            <bdi class="things__value">{{ fact.value }}</bdi>
            <small v-if="fact.how">{{ isolateFigures(fact.how) }}</small>
            <StatusChip v-for="doubt in fact.doubts" :key="doubt.key" tone="warning" :label="doubt.says" />
            <q v-if="fact.quoted" :lang="fact.language"><bdi dir="auto">{{ fact.quoted }}</bdi></q>
            <p v-for="other in fact.translations" :key="other.language"><bdi :lang="other.language">{{ other.words }}</bdi><span>{{ other.by }}</span></p>
          </dd>
        </div>
      </dl>
    </li>
  </ul>
</template>

<style scoped>
.things { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.things:not(.is-leading) > li { padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.is-leading { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); margin-block: auto; }
.things h3 { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.things dl { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 11rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.things .is-long { grid-column: span 2; }
.things dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.things dd { display: grid; justify-items: start; gap: var(--space-1); margin: 0; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.things__value { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.is-leading > li:not(.is-short) .things__value { font-size: var(--type-4); }
.is-leading > li:not(.is-short) .is-long .things__value { font-size: var(--type-2); }
.things small, .things q, .things dd p { margin: 0; font-size: var(--type-1); color: var(--text-3); overflow-wrap: anywhere; }
.things dd p span { margin-inline-start: var(--space-2); }
.things q::before, .things q::after { content: none; }
.things q bdi::before { content: open-quote; }
.things q bdi::after { content: close-quote; }
.things q bdi:dir(ltr) { quotes: '\201C' '\201D'; }
.things q bdi:dir(rtl) { quotes: '\00AB' '\00BB'; }
@container (max-width: 24rem) { .things dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } .things :is(.is-long, .is-wide) { grid-column: 1 / -1; } }
</style>
