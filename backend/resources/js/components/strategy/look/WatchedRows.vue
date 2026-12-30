<script setup>
/* Things that are followed, one a line: what each is, how it stands, when it was seen, and when it is looked at next. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import { useWatchedWords } from '../../../composables/useWatchedWords.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** With the name of the list, where the rows are of several. */
    lists: { type: Boolean, default: false },
});

const words = useWatchedWords();
const told = computed(() => props.items.map((item) => ({ ...words.row(item, { list: props.lists }), item })));
/** A sentence that is said of every one of them stands once under all of them. */
const ofAll = computed(() => (told.value.length < 2 ? [] : told.value[0].about.filter((line) => typeof line === 'string' && told.value.every(({ about }) => about.includes(line)))));
const rows = computed(() => told.value.map((row) => ({ ...row, about: row.about.filter((line) => !ofAll.value.includes(line)) })));
</script>

<template>
  <div class="followed">
    <RowList :rows="rows"><template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :item="row.item" /></template></RowList>
    <SaidLines v-if="ofAll.length > 0" :said="ofAll" />
  </div>
</template>

<style scoped>
.followed { display: grid; gap: var(--space-3); }
</style>
