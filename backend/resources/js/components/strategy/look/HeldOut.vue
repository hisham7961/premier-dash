<script setup>
/*
 * What research never opens: each name large behind a hatched bar, with the reason in the words of whoever left it out, who and when. What the
 * profile leaves out says so and is changed there.
 *
 *     <HeldOut :kinds="[{ key, name, rows: [{ id, name, because, isQuoted, line, own }] }]"><template #acts="{ row }">…</template></HeldOut>
 */
import { isolateFigures } from '../../figureText.js';

defineProps({ kinds: { type: Array, required: true } });
</script>

<template>
  <div class="left">
    <section v-for="kind in kinds" :key="kind.key">
      <h3>{{ kind.name }}</h3>
      <ul>
        <li v-for="row in kind.rows" :key="row.id">
          <div class="left__says">
            <strong><bdi>{{ row.name }}</bdi></strong>
            <p><q v-if="row.isQuoted"><bdi>{{ row.because }}</bdi></q><template v-else>{{ row.because }}</template></p>
            <small v-if="row.line">{{ isolateFigures(row.line) }}</small>
          </div>
          <slot name="acts" :row="row" />
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.left { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-6) var(--space-5); margin-block: auto; }
.left h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.left ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.left li { display: grid; justify-items: start; gap: var(--space-3); }
.left__says { min-inline-size: 0; }
.left strong { display: inline-block; max-inline-size: 100%; padding: var(--space-1) var(--space-3); border-radius: var(--corner-small); background: repeating-linear-gradient(135deg, var(--ring-rest) 0 4px, transparent 4px 10px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.left p { margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.left small { font-size: var(--type-1); color: var(--text-3); }
</style>
