<script setup>
/*
 * Where a record belongs and how its reader came to it: the list it is in, then the page before.
 * `lib/legalTrail.js` says which two they are. Beside them stands whose record it is, where the title does not say it.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiIcon from '../UiIcon.vue';
import { asTyped } from '../../lib/bilingual.js';
import { trailOf } from '../../lib/legalTrail.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    whose: { type: String, default: null },
    /** What the list is called and what narrows it, where only the record can say: `{ label, query }`. */
    within: { type: Object, default: null },
    /** What this page is called. Under the same name as its list, the page is no way back to it. */
    title: { type: String, default: null },
    /** The list stands in the row of parts right under this one, and is not named over it as well. */
    parted: { type: Boolean, default: false },
});

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const here = route.path;

// Following a link changes the address before this page is gone.
const steps = computed((drawn) => (route.path !== here && drawn
    ? drawn
    : trailOf(router, route, opens, props.within?.query)));

/** A link of its own begins as a line does. Inside "Back to …" the same words keep their small letter. */
const alone = (words) => words.charAt(0).toUpperCase() + words.slice(1);
const says = ({ name, isBefore }) => (isBefore ? t('legal.trail.backTo', { place: t(name) }) : props.within?.label ?? alone(t(name)));
const shown = computed(() => steps.value.filter((step) => step.isBefore || (!props.parted && says(step) !== props.title)));
const owner = computed(() => (props.whose && asTyped(props.title ?? '').includes(asTyped(props.whose)) ? null : props.whose));
</script>

<template>
  <nav v-if="shown.length > 0" class="trail" :aria-label="t('legal.trail.label')">
    <router-link v-for="step in shown" :key="step.to" :to="step.to" class="trail__step">
      <UiIcon v-if="!step.isBefore" name="chevron" :size="14" class="trail__mark" /><bdi>{{ says(step) }}</bdi>
    </router-link>
    <p v-if="owner" class="trail__whose"><bdi>{{ owner }}</bdi></p>
  </nav>
</template>

<style scoped>
.trail {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0 var(--space-4);
    margin-block: calc(-1 * var(--space-3));
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.trail__step {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    min-height: 44px;
    font-weight: 500;
    color: var(--text-2);
    text-decoration: none;
}
.trail__step:hover { color: var(--text); text-decoration: underline; }
.trail__whose { display: flex; align-items: center; min-block-size: 44px; margin: 0; color: var(--text-3); }
/* On a phone a long name goes on in a second line beside the way back, and the page begins a row higher.
   Nobody presses it: in a row of its own it is as tall as its words. */
@media (max-width: 640px) {
    .trail:has(.trail__whose) { flex-grow: 1; margin-block: calc(-1 * var(--space-2)) calc(-1 * var(--space-1)); }
    .trail__whose { flex: 1 1 6rem; min-inline-size: 0; min-block-size: 0; line-height: var(--leading-head); }
    /* What kind of record it is stands beside the way back, and whose it is has the next line whole: two lines and not three. */
    .head:has(> .head__subtitle--brief):not(:has(> .head__side :not(.acts))) > .trail:has(.trail__whose) {
        display: contents;
        > .trail__step { margin-block: calc(-1 * var(--space-2)); }
        > .trail__whose { flex-basis: 100%; order: 1; font-size: var(--type-1); }
    }
}

/* The chevron points the way the page reads, and this one leads back. */
.trail__mark { transform: scaleX(-1); }
html[dir='rtl'] .trail__mark { transform: none; }
</style>
