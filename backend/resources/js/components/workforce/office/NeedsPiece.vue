<script setup>
/* Whoever needs somebody, as the block of lime beside the roll call: each with what they wait for, and the meetings held now. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import FirstFew from '../../FirstFew.vue';
import MeetingsNow from './MeetingsNow.vue';
import PersonRow from './PersonRow.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    people: { type: Array, required: true },
    gatherings: { type: Array, default: () => [] },
    picked: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['pick']);
const { t } = useI18n();
const word = (key) => t(`workforce.office.needs.${key}`);
/** Where all of them are of one kind, that is said once. */
const kind = computed(() => { const kinds = new Set(props.people.map(({ being }) => (being === 'ai' ? 'allAi' : 'allHuman'))); return props.people.length > 1 && kinds.size === 1 ? [...kinds][0] : null; });
</script>

<template>
  <Tile class="needs" :title="word('title')" :hue="people.length > 0 ? 'lime' : 'teal'" :grips="grips">
    <template v-if="people.length > 0" #acts><strong class="needs__count"><FigureText :value="people.length" kind="count" /></strong></template>
    <p v-if="kind" class="needs__kind">{{ word(kind) }}</p>
    <FirstFew v-if="people.length > 0" v-slot="{ rows }" :rows="people" :most="5"><ul class="needs__all"><li v-for="one in rows" :key="one.id"><PersonRow :one="one" brief :chosen="one.id === picked" :alike="kind !== null" @pick="(id) => $emit('pick', id)" /></li></ul></FirstFew>
    <p v-else class="needs__none">{{ word('none') }}</p>
    <MeetingsNow v-if="gatherings.length > 0" :gatherings="gatherings" @pick="(room) => $emit('pick', room)" />
  </Tile>
</template>

<style scoped>
.needs { --hq-ink: var(--text); --hq-muted: var(--text-2); --hq-lead: var(--text); --hq-tint: rgb(13 17 5 / 0.09); }
.needs__count { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.needs__kind { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); }
.needs__all { margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.needs__none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
