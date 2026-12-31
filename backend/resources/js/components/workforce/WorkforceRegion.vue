<script setup>
/*
 * One region of a page: a panel named for what it holds, with every state it can be in: being read, empty, empty
 * because of what is chosen above, off, closed to this reader, partly closed, out of date, without a connection, failed.
 *
 * A page gives it what it asked for, and whether the answer holds nothing. The rest is said here. What stands in it has
 * no ground of its own: rows are `shared/LineRows`, a table is `framed` and runs to the edges, and only what is several
 * tiles beside each other, like the board of the work, is `plain` and has no panel round it.
 */
import { computed } from 'vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import ResourceState from '../ResourceState.vue';
import Sheet from '../layout/Sheet.vue';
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
    /** What it holds runs to the edges of the panel: a table. */
    framed: { type: Boolean, default: false },
    /** What it holds are tiles of their own: no panel round them. */
    plain: { type: Boolean, default: false },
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
/** The two name the place of the acts each in its own way. */
const place = computed(() => (props.plain ? 'actions' : 'acts'));
const given = computed(() => (props.plain ? { subtitle: props.subtitle } : { notes: props.subtitle ? [props.subtitle] : [] }));
</script>

<template>
  <component :is="plain ? PageSection : Sheet" :title="title" v-bind="given" :quiet="quiet">
    <template v-if="$slots.actions" #[place]><slot name="actions" /></template>
    <component :is="resource ? ResourceState : 'div'" v-bind="resource ? { resource, rows } : {}">
      <template v-if="$slots.coming" #coming="it"><slot name="coming" v-bind="it" /></template>
      <div class="region" :class="{ 'region--panel': !plain, 'region--flush': framed && !nothing, 'region--under': !quiet }">
        <p v-if="holds(stale)" class="note note--old" role="status">{{ word('stale') }}</p>
        <NothingYet v-if="nothing" class="region__none" :text="isNarrowed ? word('narrowed') : empty ?? word('empty')"><slot name="empty" /></NothingYet>
        <slot v-else :answer="answer" />
        <p v-if="holds(withheld)" class="note">{{ word('withheld') }}</p>
      </div>
    </component>
  </component>
</template>

<style scoped>
.region { min-width: 0; }
/* Several pieces in it stand apart like those of a page, so no page lays the gap itself. */
.region:not(.region--panel) { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.region:not(.region--panel) > .note { margin: 0; }
.region--panel { padding: var(--space-4) var(--table-inset) var(--space-5); }
.region--panel.region--under { padding-block-start: 0; }
.region--panel.region--flush { padding: 0; }
.region--panel:not(.region--flush) > :deep(*) { --table-inset: 0px; }
/* Nothing in it is a line of the panel, and no tile in the tile. */
.region--panel > .region__none { padding: var(--space-2) 0; background: none; }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note--old { margin: 0 0 var(--space-3); color: var(--watch); }
.region--flush > .note { padding-inline: var(--table-inset); }
</style>
