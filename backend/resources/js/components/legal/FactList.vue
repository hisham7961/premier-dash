<script setup>
/* What is known about one thing, a line each: a label, and what stands beside it. */
import { isolateFigures } from '../figureText.js';
import OpenableName from '../OpenableName.vue';
import { runs } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /**
     * `{ key, label, value, to?, note?, sentence?, mono?, lang? }`. A name keeps its own direction. A line that is mostly in the
     * reader's language runs with the reader, also where a minus or a name of the other script stands first in it, and a
     * `sentence` of this page always does. `to` is the page of what the value names, where this reader can open it
     * (`useOpenable`), and `lang` its language where that is not the page's. A fact with no value is not drawn.
     */
    facts: { type: Array, required: true },
});

const { locale } = useI18n();
const written = ({ value, mono }) => (mono ? String(value) : isolateFigures(String(value)));
/** A code and what is said to be in another language run as their own letters do. */
const wayOf = (fact) => (fact.mono || fact.lang ? null : runs(String(fact.value), locale.value));
/** An address too long for its line goes on after the @, and not in the middle of a name. */
const parts = (fact) => written(fact).split(/(?<=\S@)(?=\S)/);
</script>

<template>
  <dl class="facts">
    <template v-for="fact in facts" :key="fact.key">
      <div v-if="fact.value !== null && fact.value !== undefined && fact.value !== ''" class="facts__row">
        <dt>{{ fact.label }}</dt>
        <dd>
          <template v-if="fact.sentence">{{ isolateFigures(String(fact.value)) }}</template>
          <OpenableName v-else-if="fact.to" :to="fact.to"><bdi :lang="fact.lang" :dir="wayOf(fact)">{{ written(fact) }}</bdi></OpenableName>
          <bdi v-else :lang="fact.lang" :dir="wayOf(fact)" :class="{ mono: fact.mono }"><template v-for="(part, index) in parts(fact)" :key="index"><wbr v-if="index > 0" />{{ part }}</template></bdi>
          <div v-if="fact.note" class="facts__note">{{ isolateFigures(String(fact.note)) }}</div>
        </dd>
      </div>
    </template>
  </dl>
</template>

<style scoped>
.facts { container-type: inline-size; display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* In a narrow column the label stands over what it says, and from there on beside it. */
.facts__row { display: grid; align-content: start; gap: 0 var(--space-4); }
.facts dt { color: var(--text-3); }
.facts dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.facts .mono { font-size: var(--type-0); }
.facts__note { color: var(--text-3); }
@container (min-width: 24rem) { .facts__row { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); } }
</style>
