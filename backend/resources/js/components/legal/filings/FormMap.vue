<script setup>
/*
 * A form seen whole: the number of every field in its box, section by section, by what fills it. A figure of the books or something on
 * record is solid, what a person answers is drawn round, and a field nothing fills is hatched.
 */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, label, section, source }]` in the order of the form. */
    fields: { type: Array, required: true },
});

const { t } = useI18n();
const SOURCES = ['figure', 'fact', 'answer', 'none'];
const sections = computed(() => Object.entries(Object.groupBy(props.fields, ({ section }) => section ?? '')));
const kinds = computed(() => SOURCES.map((source) => ({ source, count: props.fields.filter((field) => field.source === source).length })).filter(({ count }) => count > 0));
</script>

<template>
  <div class="map">
    <div class="map__form">
      <section v-for="[name, all] in sections" :key="name">
        <h3 v-if="name"><bdi>{{ name }}</bdi></h3>
        <ul><li v-for="field in all" :key="field.key" :class="`is-${field.source}`" :title="field.label"><svg v-if="field.source === 'none'" aria-hidden="true"><rect width="100%" height="100%" rx="12" fill="url(#hatch-plain)" /></svg><bdi>{{ field.key }}</bdi></li></ul>
      </section>
    </div>
    <p class="map__key"><span v-for="kind in kinds" :key="kind.source"><i :class="`is-${kind.source}`" aria-hidden="true"><svg v-if="kind.source === 'none'"><rect width="100%" height="100%" fill="url(#hatch-plain)" /></svg></i>{{ t(`legal.filing.forms.sources.${kind.source}`) }} <b class="num">{{ kind.count }}</b></span></p>
  </div>
</template>

<style scoped>
.map__form { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.map h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.map ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.map li { position: relative; display: grid; place-items: center; min-inline-size: 58px; block-size: 52px; padding-inline: var(--space-2); overflow: clip; border-radius: var(--corner-small); font-size: var(--type-2); font-weight: var(--weight-figure); }
.map li svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.map li bdi { position: relative; }
.is-figure { background: var(--sky-fill); color: var(--sky-on); }
.is-fact { background: var(--bone); color: var(--on-bone); }
.is-answer { box-shadow: inset 0 0 0 1.5px var(--hatch); }
.map li.is-none { box-shadow: inset 0 0 0 1.5px var(--hatch); }
.map li.is-none bdi { padding: 1px var(--space-2); border-radius: var(--corner-mark); background: var(--tile); color: var(--text); }
.map__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0 0; font-size: var(--type-1); color: var(--text-2); }
.map__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.map__key i { inline-size: 14px; block-size: 14px; overflow: clip; border-radius: var(--corner-mark); }
.map__key svg { display: block; inline-size: 14px; block-size: 14px; }
.map__key b { color: var(--text); }
</style>
