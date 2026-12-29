<script setup>
/* One of the people in the picture as a row that chooses them: face, name, what they are, their state and what they are at. */
import { computed } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { signOf, whoIs } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    chosen: { type: Boolean, default: false },
    /** Close together. */
    brief: { type: Boolean, default: false },
    /** The list says once for all of them what kind of being they are: here it is only heard. */
    alike: { type: Boolean, default: false },
});
defineEmits(['pick']);

const { t, locale } = useI18n();
const who = computed(() => whoIs(props.one));
/** What it is at, or else why it stands as it stands. The sentence of the server for what is closed to this reader is one of these. */
const about = computed(() => props.one.doing?.title ?? saidIn(props.one.why, locale.value));
</script>

<template>
  <button type="button" class="person" :class="{ 'person--chosen': chosen, 'person--brief': brief }" :aria-pressed="chosen" @click="$emit('pick', one.id)">
    <WhoFace :who="who" :size="brief ? 34 : 38" />
    <span class="person__words">
      <span class="person__name"><bdi>{{ inLocale(who, 'name', locale) }}</bdi><small :class="{ 'sr-only': alike }">{{ t(`workforce.parts.being.${one.being === 'ai' ? 'ai' : 'human'}`) }}</small></span>
      <span class="person__state"><MarkSign :sign="signOf(one)" :size="14" />{{ saidIn(one.said, locale) }}<template v-if="one.doing?.steps_said">{{ locale === 'ar' ? '، ' : ', ' }}{{ isolateFigures(saidIn(one.doing.steps_said, locale)) }}</template></span>
      <bdi v-if="about" class="person__about">{{ isolateFigures(about) }}</bdi>
    </span>
  </button>
</template>

<style scoped>
.person {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: var(--space-3);
    width: 100%;
    padding: var(--space-2) var(--space-3);
    font: inherit;
    text-align: start;
    color: var(--hq-ink);
    background: none;
    border: 0;
    border-radius: var(--corner-inner);
    cursor: pointer;
}
.person:hover { background: var(--hq-tint); }
.person:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -2px; }
.person--chosen { background: var(--hq-tint); }
.person__words { display: grid; gap: 0; min-width: 0; }
.person__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.person__name small { font-size: var(--type-0); font-weight: 500; color: var(--hq-muted); }
.person__state { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--hq-muted); }
.person__about { font-size: var(--type-1); line-height: var(--leading-body); text-align: -webkit-match-parent; text-align: match-parent; overflow-wrap: anywhere; }
/* Name and state in one line, and beneath them what it is about. */
.person--brief { padding-block: var(--space-2); }
.person--brief .person__words { grid-template-columns: auto minmax(0, 1fr); gap: 0 var(--space-2); align-items: baseline; }
.person--brief .person__words:has(.person__name small:not(.sr-only)) .person__state { grid-column: 1 / -1; justify-self: start; }
.person--brief .person__state { justify-self: end; gap: var(--space-1); }
.person--brief .person__about { grid-column: 1 / -1; font-size: var(--type-0); }
</style>
