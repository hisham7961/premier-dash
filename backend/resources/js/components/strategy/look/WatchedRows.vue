<script setup>
/* Things that are followed, one a line: what each is, how it stands, when it was seen, and when it is looked at next. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import { useWatchedWords } from '../../../composables/useWatchedWords.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** With the name of the list, where the rows are of several. */
    lists: { type: Boolean, default: false },
});

const words = useWatchedWords();
const rows = computed(() => props.items.map((item) => ({ ...words.row(item, { list: props.lists }), item })));
</script>

<template>
  <RowList :rows="rows"><template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :item="row.item" /></template></RowList>
</template>
