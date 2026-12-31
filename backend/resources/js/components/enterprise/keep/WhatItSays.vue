<script setup>
/*
 * What one version of a procedure says: in short, as a sentence that can be read across a room, then its steps as a road, then its words or the
 * paper that says it. What the steps say already is not said again under them.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RoadOfSteps from './RoadOfSteps.vue';
import { besideItsSteps, wayOf } from '../../../lib/enterprise/written.js';
import { directionOf } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    version: { type: Object, required: true },
    /** How it was followed, where this is the version it was followed by. */
    followed: { type: Object, default: null },
    /** Whether it holds today. */
    holds: Boolean,
    /** Behind a line, or beside a form. */
    small: Boolean,
});

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const SHORT = 280;
const said = computed(() => besideItsSteps(props.version));
const way = computed(() => wayOf(props.version.steps, props.holds ? props.followed : null).steps);
const look = computed(() => (!props.holds ? 'empty' : props.followed?.is_known ? 'flow' : 'open'));
/** A rule is often one sentence, and that one is read before anything else. */
const isSentence = computed(() => way.value.length === 0 && said.value.summary === null && (said.value.text?.length ?? 0) <= SHORT);
</script>

<template>
  <div class="says" :class="{ 'is-small': small }">
    <p v-if="version.forgotten_on" class="says__first">{{ word('forgotten', { day: formatDate(version.forgotten_on, locale) }) }}</p>
    <p v-if="said.summary" class="says__first"><bdi :dir="directionOf(said.summary, locale)">{{ said.summary }}</bdi></p>
    <RoadOfSteps v-if="way.length > 0" :steps="way" :look="look" :small="small" />
    <p v-if="said.text" :class="isSentence ? 'says__first' : 'says__text'" :dir="directionOf(said.text, locale)">{{ said.text }}</p>
    <div v-if="version.paper" class="says__paper">
      <p v-if="version.paper.title === null">{{ word('paperClosed') }}</p>
      <p v-else class="says__name"><OpenableLink :to="version.paper.link"><bdi>{{ version.paper.title }}</bdi></OpenableLink></p>
      <p v-if="version.paper_has_words === false">{{ word('paperUnread') }}</p>
      <p v-if="version.paper_says_otherwise">{{ word('paperReadAnew') }}</p>
    </div>
  </div>
</template>

<style scoped>
.says { display: flex; flex-direction: column; gap: var(--space-5); }
.says p { margin: 0; overflow-wrap: anywhere; }
.says .says__first { max-inline-size: 40ch; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says .says__text { max-inline-size: 72ch; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-wrap; }
.says__paper { display: grid; gap: var(--space-2); }
.says__paper p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says__paper .says__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.says:not(.is-small) { flex: 1; }
.is-small { gap: var(--space-3); }
.says.is-small .says__first { max-inline-size: 60ch; font-size: var(--type-2); }
.says.is-small .says__name { font-size: var(--type-2); }
@media (max-width: 640px) { .says .says__first { font-size: var(--type-4); } }
</style>
