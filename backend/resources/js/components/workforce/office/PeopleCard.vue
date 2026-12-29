<script setup>
/* Some of the people in the picture, in a card: those of a count that was opened, or whoever waits for somebody. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import PersonRow from './PersonRow.vue';
import SideCard from './SideCard.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    people: { type: Array, required: true },
    /** What is said where nobody is. */
    none: { type: String, required: true },
    closes: { type: Boolean, default: false },
    most: { type: Number, default: 30 },
    /** They need somebody: the one block of lime on the page. */
    needs: { type: Boolean, default: false },
    /** Lime. Not where the page has its lime row above it. */
    lime: { type: Boolean, default: true },
});
defineEmits(['close', 'pick']);

const { t } = useI18n();
/** Where all of them are employees, or all of them colleagues, that is said once and not at every name. */
const kind = computed(() => { const kinds = new Set(props.people.map(({ being }) => (being === 'ai' ? 'allAi' : 'allHuman'))); return props.needs && props.people.length > 1 && kinds.size === 1 ? [...kinds][0] : null; });
</script>

<template>
  <SideCard :title="title" :closes="closes" :look="needs && lime ? 'need' : null" @close="$emit('close')">
    <template v-if="people.length > 0" #beside><span class="people__count num" :class="{ 'people__count--need': needs }">{{ people.length }}</span></template>
    <p v-if="kind" class="people__kind">{{ t(`workforce.office.needs.${kind}`) }}</p>
    <FirstFew v-if="people.length > 0" v-slot="{ rows }" :rows="people" :most="most"><ul class="people"><li v-for="one in rows" :key="one.id"><PersonRow :one="one" :brief="needs" :alike="kind !== null" @pick="(id) => $emit('pick', id)" /></li></ul></FirstFew>
    <p v-else class="people__none">{{ none }}</p>
    <slot />
  </SideCard>
</template>

<style scoped>
.people { margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.people__count { font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.people__count--need { font-size: var(--type-6); }
.people__kind { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--hq-muted); }
.people__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
</style>
