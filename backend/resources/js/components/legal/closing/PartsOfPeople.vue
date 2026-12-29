<script setup>
/*
 * Who may take which part in the books of one company: a line for each person, a column for each part, and a block where the two meet.
 * How somebody came to it is said where it is not by their role. A column nobody is in shows its place empty, coral where a year could not
 * be approved.
 */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ prepare: [{ name, how }], review, approve }` */
    holders: { type: Object, required: true },
    parts: { type: Array, required: true },
    isShort: { type: Boolean, default: false },
});
const { t } = useI18n();
const word = (key) => t(`legal.closing.people.${key}`);

/** Those of one name are told apart by the server's number where it gives one. */
const keyOf = (holder) => holder.id ?? holder.name;
/** Whoever can approve comes first, then whoever takes the most parts. */
const people = computed(() => {
    const by = new Map();
    for (const part of props.parts) for (const holder of props.holders[part] ?? []) by.set(keyOf(holder), { key: keyOf(holder), name: holder.name, how: { ...by.get(keyOf(holder))?.how, [part]: holder.how } });
    const weight = ({ how }) => (how.approve ? 10 : 0) + Object.keys(how).length;

    return [...by.values()].sort((a, b) => weight(b) - weight(a));
});
</script>

<template>
  <table class="parts">
    <thead><tr><th scope="col"><span class="sr-only">{{ word('person') }}</span></th><th v-for="part in parts" :key="part" scope="col">{{ word(part) }}<b>{{ holders[part]?.length || word('nobody') }}</b></th></tr></thead>
    <tbody>
      <tr v-for="person in people" :key="person.key">
        <th scope="row"><bdi>{{ person.name }}</bdi></th>
        <td v-for="part in parts" :key="part"><span class="parts__cell" :class="[person.how[part] ? `is-${person.how[part]}` : 'is-none', { 'is-short': part === 'approve' && isShort }]"><span v-if="person.how[part]" :class="{ 'sr-only': person.how[part] === 'role' }">{{ word(`how.${person.how[part]}`) }}</span></span></td>
      </tr>
      <tr v-if="people.length === 0"><th scope="row">{{ word('nobody') }}</th><td v-for="part in parts" :key="part"><span class="parts__cell is-none" /></td></tr>
    </tbody>
  </table>
</template>

<style scoped>
.parts { inline-size: 100%; border-spacing: 0 5px; border-collapse: separate; table-layout: fixed; }
.parts th { font-weight: var(--weight-text); text-align: start; }
.parts thead th { padding: 0 5px var(--space-1); font-size: var(--type-1); vertical-align: bottom; color: var(--text-2); }
.parts thead b { display: block; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.parts thead th:first-child { inline-size: 34%; }
.parts tbody th { padding-inline-end: var(--space-3); font-size: var(--type-2); line-height: var(--leading-head); overflow-wrap: anywhere; }
.parts td { padding: 0 2.5px; }
.parts__cell { display: flex; align-items: center; min-block-size: 38px; padding-inline: var(--space-3); border-radius: var(--corner-small); background: linear-gradient(to top, var(--orchid-hue), color-mix(in srgb, var(--orchid-hue) 78%, white)); color: var(--orchid-on); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
.is-none { background: var(--rest); }
.is-short:not(.is-none) { background: var(--coral-hue); color: var(--coral-on); }
@media (max-width: 640px) { .parts tbody th { font-size: var(--type-1); } .parts__cell { padding-inline: var(--space-2); font-size: var(--type-0); overflow-wrap: anywhere; } }
</style>
