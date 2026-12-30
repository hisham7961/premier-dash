<script setup>
/* The places nobody has, by what is missing: what is missing is said once, and under it for whom, each with the act that fills it. */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `empty` of `GET organisation`: `[{ what, department, who }]` */
    gaps: { type: Array, required: true },
    /** What fills a place, or null where this reader has no act for it. */
    fills: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.organisation.${key}`, values);
const nameOf = (one) => asWritten(inLocale(one.who ?? one.department, 'name', locale.value) ?? '');
const says = (one) => word(`gap.${one.what}`, { who: asWritten(inLocale(one.who, 'name', locale.value) ?? ''), department: asWritten(inLocale(one.department, 'name', locale.value) ?? '') });
/** Two and more of a kind stand under one name of it; one by itself says its whole sentence. */
const kinds = computed(() => [...Map.groupBy(props.gaps, ({ what }) => what)].map(([what, some]) => ({ what, some, title: some.length > 1 && nameOf(some[0]) ? word(`gaps_of.${what}`) : null })));
</script>

<template>
  <div v-for="{ what, some, title } in kinds" :key="what" class="kind">
    <h3 v-if="title">{{ title }}</h3>
    <ul>
      <li v-for="(one, index) in some" :key="index">
        <bdi>{{ title ? nameOf(one) : says(one) }}</bdi>
        <UiButton v-if="fills(one)" size="sm" :aria-label="`${word('fill')}: ${says(one)}`" @click="fills(one)()">{{ word('fill') }}</UiButton>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.kind + .kind { margin-block-start: var(--space-4); }
.kind h3 { margin: 0 0 var(--space-2); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.kind ul { margin: 0; padding: 0; list-style: none; }
.kind li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 44px; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.kind li + li { border-block-start: 1px solid var(--line); }
</style>
