<script setup>
/*
 * What every page outside the shell stands in: whose house it is, the two languages, one title, and the page itself, or that it
 * is on its way, or why it does not open. It is the same door as the sign-in's, so whoever goes on from here to there is in one place.
 */
import { watchEffect } from 'vue';
import EntranceFrame from '../components/frame/EntranceFrame.vue';
import UiButton from '../components/UiButton.vue';
import StateScene from '../components/ui/StateScene.vue';
import { LANGUAGES, choose, locale, say } from './language.js';

const props = defineProps({
    title: { type: String, required: true },
    lead: { type: String, default: null },
    /** Nothing can be shown until the server has answered. */
    waiting: { type: Boolean, default: false },
    /** Why there is no page, as a sentence. */
    refused: { type: String, default: null },
    /** Whether it may open when it is asked for again. */
    passes: { type: Boolean, default: false },
    /** As `EntranceFrame` has it: `door` for a form, `room` for papers, `band` for one paper that takes the width. */
    look: { type: String, default: 'door' },
});
defineEmits(['retry']);

watchEffect(() => {
    document.title = [props.title, say('frame.name')].join(locale.value === 'ar' ? '، ' : ', ');
});
</script>

<template>
  <EntranceFrame :look="waiting || refused ? 'door' : look" :name="say('frame.name')" :languages="LANGUAGES" :locale="locale" :label="say('frame.languages')" @choose="choose">
    <template v-if="!waiting && !refused" #about><slot name="about" /></template>
    <main class="asked">
      <div v-if="look !== 'band' || waiting || refused" class="asked__head">
        <h1 class="asked__title">{{ title }}</h1>
        <p v-if="lead && !waiting && !refused">{{ lead }}</p>
      </div>

      <div v-if="waiting" class="coming" role="status">
        <span class="sr-only">{{ say('frame.waiting') }}</span>
        <span v-for="n in 2" :key="n" class="skeleton coming__box" aria-hidden="true" />
        <span class="skeleton coming__act" aria-hidden="true" />
      </div>

      <template v-else-if="refused">
        <StateScene :state="passes ? 'error' : 'forbidden'" class="shut__drawing" />
        <p class="shut" role="alert">{{ refused }}</p>
        <UiButton v-if="passes" variant="signal" size="lg" block @click="$emit('retry')">{{ say('frame.retry') }}</UiButton>
      </template>

      <slot v-else />
    </main>
  </EntranceFrame>
</template>

<style scoped>
.coming { display: grid; gap: var(--space-5); }
.coming__box { height: 52px; border-radius: var(--corner-inner); }
.coming__act { height: 52px; border-radius: var(--corner-pill); }
.asked .shut { color: var(--text); font-size: var(--type-3); line-height: var(--leading-body); }
.shut__drawing { inline-size: 260px; max-inline-size: 100%; }
</style>
