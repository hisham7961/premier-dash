<script setup>
/*
 * Where a record belongs and how its reader came to it: the list it is in, then the page before.
 * `lib/legalTrail.js` says which two they are. Beside them stands whose record it is.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiIcon from '../UiIcon.vue';
import { trailOf } from '../../lib/legalTrail.js';
import { useAuthStore } from '../../stores/auth.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    whose: { type: String, default: null },
    /** What the list is called and what narrows it, where only the record can say: `{ label, query }`. */
    within: { type: Object, default: null },
});

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const here = route.path;

// Following a link changes the address before this page is gone.
const steps = computed((drawn) => (route.path !== here && drawn
    ? drawn
    : trailOf(router, route, (permission) => auth.canSomewhere(permission), props.within?.query).filter(({ to }) => opens(to) !== null)));

/** A link of its own begins as a line does. Inside "Back to …" the same words keep their small letter. */
const alone = (words) => words.charAt(0).toUpperCase() + words.slice(1);
const says = ({ name, isBefore }) => (isBefore ? t('legal.trail.backTo', { place: t(name) }) : props.within?.label ?? alone(t(name)));
</script>

<template>
  <nav v-if="steps.length > 0" class="trail" :aria-label="t('legal.trail.label')">
    <router-link v-for="step in steps" :key="step.to" :to="step.to" class="trail__step">
      <UiIcon v-if="!step.isBefore" name="chevron" :size="14" class="trail__mark" /><bdi>{{ says(step) }}</bdi>
    </router-link>
    <p v-if="whose" class="trail__whose"><bdi>{{ whose }}</bdi></p>
  </nav>
</template>

<style scoped>
.trail {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0 16px;
    margin-block: -6px -10px;
    font-size: 13.5px;
    line-height: 1.7;
}
.trail__step {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    min-height: 32px;
    font-weight: 600;
    color: var(--brand-ink);
}
.trail__whose { margin: 0; color: var(--text-muted); }

/* The chevron points the way the page reads, and this one leads back. */
.trail__mark { transform: scaleX(-1); }
html[dir='rtl'] .trail__mark { transform: none; }
</style>
