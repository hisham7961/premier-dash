<script setup>
/* Who somebody is: face, name, title, and in words whether it is an AI employee or a colleague. The name leads to their page. */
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
  <span v-if="who" class="who">
    <WhoFace :who="who" :size="size" />
    <span class="who__words">
      <span class="who__name"><router-link v-if="to" :to="to"><bdi>{{ own('name') }}</bdi></router-link><bdi v-else>{{ own('name') }}</bdi></span>
      <span class="who__about"><span class="who__being">{{ t(`workforce.parts.being.${who.being === 'ai' ? 'ai' : 'human'}`) }}</span><bdi v-for="one in about" :key="one">{{ one }}</bdi></span>
    </span>
  </span>
  <span v-else class="who__nobody">{{ t('workforce.parts.nobody') }}</span>
</template>

<style scoped>
.who { display: inline-flex; align-items: center; gap: 10px; min-width: 0; max-width: 100%; text-align: start; }
.who__words { display: grid; gap: 1px; min-width: 0; }
.who__name { font-size: 14px; line-height: 1.5; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.who__name a { color: inherit; text-decoration: none; }
.who__name a:hover { text-decoration: underline; }
.who__about { display: flex; flex-wrap: wrap; gap: 0 8px; font-size: 12.5px; line-height: 1.5; color: var(--text-muted); overflow-wrap: anywhere; }
.who__being { font-weight: 600; }
.who__being:not(:last-child) { padding-inline-end: 8px; border-inline-end: 1px solid var(--border-strong); }
.who__nobody { font-size: 13.5px; color: var(--text-muted); }
</style>
