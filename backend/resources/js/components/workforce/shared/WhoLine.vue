<script setup>
/*
 * Who somebody is: face, name, title. The name leads to their page. An AI employee is what this center is made of: the
 * square face with its mark says it, and it is read aloud. A colleague is the exception here and is said to be one.
 */
import { computed } from 'vue';
import WhoFace from './WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `lib/workforce/people.js` describes one, or null where nobody is named. */
    who: { type: Object, default: null },
    size: { type: Number, default: 36 },
    /** Without a way to their page, where the row round it leads somewhere already. */
    plain: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const opens = useOpenable();
const own = (key) => inLocale(props.who, key, locale.value);
const to = computed(() => (props.plain || !props.who?.to ? null : opens(props.who.to)));
const about = computed(() => [own('title'), own('department')].filter(Boolean));
</script>

<template>
  <span v-if="who" class="who-line">
    <WhoFace :who="who" :size="size" />
    <span class="who__words">
      <span class="who__name"><router-link v-if="to" :to="to"><bdi>{{ own('name') }}</bdi></router-link><bdi v-else>{{ own('name') }}</bdi></span>
      <span class="who__about"><span :class="who.being === 'ai' ? 'sr-only' : 'who__being'">{{ t(`workforce.parts.being.${who.being === 'ai' ? 'ai' : 'human'}`) }}</span><bdi v-for="one in about" :key="one">{{ one }}</bdi></span>
    </span>
  </span>
  <span v-else class="who__nobody">{{ t('workforce.parts.nobody') }}</span>
</template>

<style scoped>
.who-line { display: inline-flex; align-items: center; gap: var(--space-3); min-width: 0; max-width: 100%; text-align: start; }
.who__words { display: grid; gap: 0; min-width: 0; }
.who__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.who__name a { color: inherit; text-decoration: none; }
.who__name a:hover { text-decoration: underline; }
.who__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
/* Title and department are two things, joined by the comma of the language. */
.who__about > :not(.sr-only, :last-child)::after { content: ','; }
.who__about:lang(ar) > :not(.sr-only, :last-child)::after { content: '،'; }
.who__being { font-weight: 500; }
.who__nobody { font-size: var(--type-1); color: var(--text-muted); }
</style>
