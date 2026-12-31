<script setup>
/*
 * The days something happened to a company, on the course of its years and under it by name: each says what it was, and opens the
 * company as it stood then. The years run from left to right in both languages.
 */
import { computed, ref } from 'vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { nameOf } from '../../../lib/entityWords.js';
import { inLanguage, today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What happened, the latest first, as the course of the company says it: `{ on, name… }`. */
    events: { type: Array, required: true },
    entity: { type: Number, required: true },
});
const MOST = 8;
const { t, locale } = useI18n();
const near = ref(null);

const days = computed(() => {
    const found = new Map();
    for (const one of props.events) {
        if (!one.on || one.on > today()) continue;
        if (!found.has(one.on)) found.set(one.on, []);
        /* What it was by its own title, and only its kind where that is kept from the reader. */
        const name = (one.masked || one.withheld ? null : inLanguage(locale.value, one.title, one.title_ar)) || nameOf(one, locale.value);
        if (!found.get(one.on).includes(name)) found.get(one.on).push(name);
    }

    return [...found].slice(0, MOST).map(([on, names]) => ({ on, says: formatDate(on, locale.value), what: formatList(names, locale.value), to: { name: 'legal.entity-day', params: { entity: props.entity, day: on } } }));
});
const from = computed(() => Date.parse(days.value.at(-1)?.on));
const at = (on) => `${((Date.parse(on) - from.value) / Math.max(1, Date.parse(today()) - from.value)) * 100}%`;
</script>

<template>
  <div class="turned">
    <div v-if="days.length > 1" class="turned__course" aria-hidden="true">
      <i v-for="one in days" :key="one.on" class="turned__mark" :class="{ 'is-near': near === one.on }" :style="{ insetInlineStart: at(one.on) }" />
      <span class="turned__end"><bdi>{{ days.at(-1).says }}</bdi></span><span class="turned__end turned__end--now">{{ t('legal.folder.today') }}</span>
    </div>
    <ul class="turned__days">
      <li v-for="one in days" :key="one.on"><router-link :to="one.to" class="turned__day" @pointerenter="near = one.on" @pointerleave="near = null" @focus="near = one.on" @blur="near = null"><b>{{ one.says }}</b><span dir="auto">{{ one.what }}</span></router-link></li>
    </ul>
  </div>
</template>

<style scoped>
.turned { display: grid; gap: var(--space-5); }
.turned__course { direction: ltr; position: relative; block-size: 64px; margin-inline: var(--space-2); }
.turned__course::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 14px; block-size: 4px; border-radius: var(--corner-pill); background: var(--text-3); }
.turned__mark { position: absolute; inset-block-start: 6px; inline-size: 20px; block-size: 20px; transform: translateX(-50%); border: 5px solid var(--fill-a, var(--tile)); border-radius: var(--corner-pill); background: var(--sky); transition: transform var(--time-quick) var(--spring); }
.turned__mark.is-near { transform: translateX(-50%) scale(1.4); z-index: 1; }
.turned__end { position: absolute; inset-block-start: 36px; inset-inline-start: 0; font-size: var(--type-1); color: var(--text-2); }
.turned__end--now { inset-inline: auto 0; }
.turned__days { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; }
.turned__day { display: grid; grid-template-columns: 8.5rem minmax(0, 1fr); align-items: baseline; gap: var(--space-3); min-block-size: 44px; padding: var(--space-2) var(--space-3); margin-inline: calc(-1 * var(--space-3)); border-radius: var(--corner-inner); color: var(--text); text-decoration: none; }
.turned__day:hover { background: var(--up); }
.turned__day b { font-size: var(--type-2); font-weight: var(--weight-name); }
.turned__day span { text-align: match-parent; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
