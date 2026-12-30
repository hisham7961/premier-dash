<script setup>
/*
 * What differs in one version of a connector: under each kind of data its lines, the place by name and what is written
 * there. Where something stood before it, both are shown, the old one struck through.
 */
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ label, rows: [{ key, name, change, before, now, isPart }] }`, the label empty where it is of all data. */
    sets: { type: Array, required: true },
    /** Every line is new, and that was said over them. */
    allNew: { type: Boolean, default: false },
});
const { t } = useI18n();
const word = (key) => t(`enterprise.builder.version.${key}`);
</script>

<template>
  <div class="sets">
    <section v-for="set in sets" :key="set.label" class="set">
      <h4 v-if="set.label || sets.length > 1">{{ set.label || word('ofAll') }}</h4>
      <dl>
        <div v-for="row in set.rows" :key="row.key">
          <dt>{{ row.name }}<small v-if="!allNew">{{ row.change }}</small></dt>
          <dd>
            <p v-if="row.before !== null"><span class="heard">{{ word('before') }}</span> <code class="gone" dir="ltr">{{ row.before }}</code></p>
            <p v-if="row.now !== null"><span class="heard">{{ word('now') }}</span> <code dir="ltr">{{ row.now }}</code></p>
            <p v-if="row.isPart" class="part">{{ word('isPart') }}</p>
          </dd>
        </div>
      </dl>
    </section>
  </div>
</template>

<style scoped>
.sets { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-5) var(--space-7); }
.set { min-inline-size: 0; }
h4 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
dl { margin: 0; }
dl > div { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); border-block-start: 1px solid var(--border); }
dt { color: var(--text-2); }
dt small { display: block; font-size: var(--type-0); color: var(--text-muted); }
dd { min-inline-size: 0; margin: 0; }
dd p { margin: 0; }
code { font-size: var(--type-1); overflow-wrap: anywhere; text-align: start; }
.gone { color: var(--text-muted); text-decoration: line-through; }
.part { color: var(--text-muted); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
