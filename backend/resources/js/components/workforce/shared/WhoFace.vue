<script setup>
/*
 * The face of somebody of the office, or their initials. An employee that is no person has a square face
 * with a mark at its corner, a colleague a round one: told by the shape, and never by the colour alone.
 * It says nothing aloud, because the name always stands beside it (`WhoLine`).
 */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { faceOf } from '../../../lib/workforce/faces.js';
import { initialsOf } from '../../../lib/workforce/people.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    who: { type: Object, required: true },
    size: { type: Number, default: 36 },
    /** The figure a colleague is drawn as in the office, where that is what is chosen. Anywhere else a person has initials. */
    pictured: { type: Boolean, default: false },
});

const { locale } = useI18n();
const isAi = computed(() => props.who.being === 'ai');
/** The letters are of the scale, as large as two of them have room. */
const LETTERS = [[90, 'var(--type-5)'], [60, 'var(--type-4)'], [44, 'var(--type-2)'], [34, 'var(--type-1)'], [0, 'var(--type-0)']];
const letters = computed(() => LETTERS.find(([from]) => props.size >= from)[1]);
const picture = computed(() => (isAi.value || props.pictured ? faceOf(props.who.look) : null));
</script>

<template>
  <span class="face" :class="{ 'face--ai': isAi }" :style="{ width: `${size}px`, height: `${size}px`, fontSize: letters }" aria-hidden="true">
    <img v-if="picture" class="face__picture" :src="picture" alt="" loading="lazy" />
    <span v-else>{{ initialsOf(inLocale(who, 'name', locale)) }}</span>
    <span v-if="isAi" class="face__mark"><UiIcon name="assistant" :size="Math.max(10, Math.round(size * 0.3))" /></span>
  </span>
</template>

<style scoped>
.face {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: none;
    border: 1px solid var(--border-strong);
    border-radius: var(--corner-pill);
    background: var(--surface-sunken);
    color: var(--text);
    font-weight: 500;
    line-height: var(--leading-tight);
}
.face--ai { border-radius: 28%; background: var(--brand-50); color: var(--brand-ink); border-color: var(--border); }
.face__picture { width: 100%; height: 100%; object-fit: cover; border-radius: inherit; }
.face__mark {
    position: absolute;
    inset-block-end: -7px;
    inset-inline-end: -7px;
    display: inline-flex;
    padding: var(--space-1);
    border-radius: var(--corner-pill);
    background: var(--surface);
    color: var(--brand-ink);
}
</style>
