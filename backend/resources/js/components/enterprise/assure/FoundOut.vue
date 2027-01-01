<script setup>
/* What was found behind it, the ways that were weighed with the one that was recommended first and whole, and what was done of it. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const options = computed(() => (props.one.options ?? []).map((its, at) => ({ ...its, at, isChosen: at === props.one.recommended })).sort((a, b) => Number(b.isChosen) - Number(a.isChosen)));
</script>

<template>
  <div class="found">
    <p v-if="!one.found" class="found__quiet">{{ word('notFound') }}</p>
    <div v-if="one.found || one.done_note" class="found__part">
      <p v-if="one.found" class="found__says"><bdi>{{ one.found }}</bdi></p>
      <template v-if="one.done_note"><h3>{{ word('says') }}</h3><p><bdi>{{ one.done_note }}</bdi></p><p v-if="one.done_on" class="found__quiet">{{ inOneLine([asWritten(one.done_by), formatDate(one.done_on, locale)], locale) }}</p></template>
    </div>
    <ul v-if="options.length > 0" :aria-label="word('options')">
      <li v-for="its in options" :key="its.at" :class="{ 'is-chosen': its.isChosen }">
        <span class="found__mark" aria-hidden="true"><UiIcon v-if="its.isChosen" name="check" :size="14" /></span>
        <span class="found__option"><b dir="auto">{{ its.name }}</b><em v-if="its.isChosen">{{ word('recommended') }}</em><span dir="auto">{{ its.says }}</span></span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.found { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); align-items: start; gap: var(--space-4) var(--space-7); margin-block-start: var(--space-3); }
.found__part { display: grid; gap: var(--space-3); }
.found p, .found h3 { margin: 0; }
.found p { max-inline-size: 72ch; font-size: var(--type-2); line-height: var(--leading-body); white-space: pre-wrap; }
.found h3 { margin-block-start: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.found .found__quiet { margin-block-start: calc(var(--space-2) * -1); font-size: var(--type-1); color: var(--text-2); }
.found ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.found li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); }
.found__mark { display: grid; place-items: center; inline-size: 24px; block-size: 24px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 2px var(--rest-lit); }
.is-chosen .found__mark { background: var(--teal-hue); color: var(--teal-on); box-shadow: none; }
.found__option { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.found__option b { display: inline; color: var(--text-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.is-chosen b { color: var(--text); }
.found__option em { margin-inline-start: var(--space-2); font-style: normal; font-weight: var(--weight-name); color: var(--teal-ink); }
.found__option > span { display: block; }
</style>
