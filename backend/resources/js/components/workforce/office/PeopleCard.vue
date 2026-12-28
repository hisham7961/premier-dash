<script setup>
/* Some of the people in the picture, in a card: those of a count that was opened, or whoever waits for somebody. */
import FirstFew from '../../FirstFew.vue';
import PersonRow from './PersonRow.vue';
import SideCard from './SideCard.vue';

defineProps({
    title: { type: String, required: true },
    people: { type: Array, required: true },
    /** What is said where nobody is. */
    none: { type: String, required: true },
    closes: { type: Boolean, default: false },
    most: { type: Number, default: 30 },
    /** They need somebody: the one block of lime on the page. */
    needs: { type: Boolean, default: false },
});
defineEmits(['close', 'pick']);
</script>

<template>
  <SideCard :title="title" :closes="closes" :look="needs ? 'need' : null" @close="$emit('close')">
    <template v-if="people.length > 0" #beside><span class="people__count num" :class="{ 'people__count--need': needs }">{{ people.length }}</span></template>
    <FirstFew v-if="people.length > 0" v-slot="{ rows }" :rows="people" :most="most"><ul class="people"><li v-for="one in rows" :key="one.id"><PersonRow :one="one" :brief="needs" @pick="(id) => $emit('pick', id)" /></li></ul></FirstFew>
    <p v-else class="people__none">{{ none }}</p>
    <slot />
  </SideCard>
</template>

<style scoped>
.people { margin: 0 -10px; padding: 0; list-style: none; }
.people__count { font-size: 24px; line-height: 1; font-weight: 700; }
.people__count--need { font-size: 44px; }
.people__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
</style>
