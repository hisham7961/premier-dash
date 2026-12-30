<script setup>
/*
 * What a page puts into the command bar: its name, whose figures they are and over which days, the state of them, and at the end
 * of the row of its pages the views that were kept, what it is there for, and what can be done on it.
 *
 *     <InBar place="scope"><ScopePill /></InBar>
 *
 *     <InBar place="scope" coming />      its place while it is not known yet, so that the name beside it and the page under it stand
 *
 * The page goes on owning it. In a small window whose figures they are, over which days and the kept views stand in the row beneath the
 * pages of the area, and what can be done stands where the page has it. A page with nothing on it yet has what can be done with the sentence that says so.
 */
import { computed } from 'vue';
import { actsAt } from '../../composables/useFirstWindow.js';
import { useNarrow } from '../../composables/useNarrow.js';

const props = defineProps({
    place: { type: String, required: true }, // name | scope | state | kept | purpose | acts
    /** It is what begins the page, and goes to the sentence that says there is nothing on it yet. A way of looking at the page stays. */
    begins: { type: Boolean, default: false },
    /** What will stand there is still on its way. */
    coming: { type: Boolean, default: false },
});

const narrow = useNarrow();
const isTaken = computed(() => props.begins && actsAt.value !== null);
const to = computed(() => (isTaken.value ? actsAt.value : narrow.value && ['scope', 'kept'].includes(props.place) ? '#row-scope' : `#bar-${props.place}`));
const stays = computed(() => narrow.value && props.place === 'acts' && !isTaken.value);
</script>

<template>
  <Teleport defer :to="to" :disabled="stays"><slot><span v-if="coming" class="coming skeleton" :class="`coming--${place}`" aria-hidden="true" /></slot></Teleport>
</template>

<style scoped>
.coming { display: block; flex: none; block-size: 44px; border-radius: var(--corner-pill); }
.coming--scope { inline-size: 220px; }
.coming:is(.coming--state, .coming--kept, .coming--purpose) { inline-size: 44px; }
</style>
