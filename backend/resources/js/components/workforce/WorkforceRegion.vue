<script setup>
/*
 * One region of a page with every state it can be in: being read, empty, empty because of what is
 * chosen above, off, closed to this reader, partly closed, out of date, without a connection, failed.
 *
 * A page gives it what it asked for, and whether the answer holds nothing. The rest is said here.
 */
import { computed } from 'vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import ResourceState from '../ResourceState.vue';
import { useI18n } from '../../i18n/index.js';
import { useWorkforceView } from '../../composables/useWorkforceView.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** What `useWorkforceResource` gave, or null for a region that is part of an answer that is drawn already. */
    resource: { type: Object, default: null },
    /** Whether the answer has nothing in it: `(answer) => boolean`. */
    isEmpty: { type: Function, default: () => false },
    /** What would stand here, in a sentence. */
    empty: { type: String, default: null },
    /** The server left something out for this reader: `(answer) => boolean`, or whether it did. */
    withheld: { type: [Function, Boolean], default: false },
    /** Part of the answer is older than it should be: a source that did not answer, a worker not heard of. */
    stale: { type: [Function, Boolean], default: false },
    framed: { type: Boolean, default: false },
    /** The page or its tab has this name already, so the heading is only read aloud. */
    quiet: { type: Boolean, default: false },
    rows: { type: Number, default: 4 },
});

const { t } = useI18n();
const { isNarrowed } = useWorkforceView();
const answer = computed(() => props.resource?.data.value ?? null);
const holds = (one) => (typeof one === 'function' ? answer.value !== null && one(answer.value) : one);
const nothing = computed(() => (props.resource === null || answer.value !== null) && props.isEmpty(answer.value));
const word = (key) => t(`workforce.parts.region.${key}`);
</script>

<template>
  <PageSection :title="title" :subtitle="subtitle" :framed="framed && !nothing" :quiet="quiet">
    <template v-if="$slots.actions" #actions><slot name="actions" /></template>
    <component :is="resource ? ResourceState : 'div'" v-bind="resource ? { resource, rows } : {}">
      <p v-if="holds(stale)" class="note note--old" role="status">{{ word('stale') }}</p>
      <NothingYet v-if="nothing" :text="isNarrowed ? word('narrowed') : empty ?? word('empty')"><slot name="empty" /></NothingYet>
      <slot v-else :answer="answer" />
      <p v-if="holds(withheld)" class="note">{{ word('withheld') }}</p>
    </component>
  </PageSection>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note--old { margin: 0 0 var(--space-2); padding: var(--space-2) var(--space-3); color: var(--warning-text); background: var(--warning-tint); border-radius: var(--radius-sm); }
</style>
