<script setup>
/*
 * One region of a page: a panel named for what it holds, with every state it can be in: being read, empty, empty because
 * of what is chosen above, off, closed to this reader, partly closed, out of date, without a connection, failed.
 *
 * A page gives it what it asked for, and whether the answer holds nothing. The rest is said here. What stands in it has no
 * ground and no edge of its own (`--box-inset`, `--box-ground`): a table is `framed` and runs to the edges, a region
 * within a region is a part of the same panel, and only what is several tiles beside each other is `plain`.
 */
import { computed, inject, provide } from 'vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import ResourceState from '../ResourceState.vue';
import Sheet from '../layout/Sheet.vue';
import { useI18n } from '../../i18n/index.js';
import { useStrategyView } from '../../composables/useStrategyView.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** What `useStrategyResource` gave, or null for a region that is part of an answer that is drawn already. */
    resource: { type: Object, default: null },
    /** Whether the answer has nothing in it: `(answer) => boolean`. */
    isEmpty: { type: Function, default: () => false },
    /** What would stand here, in a sentence. */
    empty: { type: String, default: null },
    /** The server left something out for this reader: `(answer) => boolean`, or whether it did. */
    withheld: { type: [Function, Boolean], default: false },
    /** Part of the answer no longer holds. */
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
const { isNarrowed } = useStrategyView();
const answer = computed(() => props.resource?.data.value ?? null);
const holds = (one) => (typeof one === 'function' ? answer.value !== null && one(answer.value) : one);
const nothing = computed(() => (props.resource === null || answer.value !== null) && props.isEmpty(answer.value));
const word = (key) => t(`strategy.parts.region.${key}`);

const within = inject('strategy.panel', null);
const isPanel = computed(() => !props.plain && !within?.value);
provide('strategy.panel', computed(() => isPanel.value || within?.value === true));
/** The two name the place of the acts each in its own way. */
const place = computed(() => (isPanel.value ? 'acts' : 'actions'));
const given = computed(() => (isPanel.value ? { notes: props.subtitle ? [props.subtitle] : [] } : { subtitle: props.subtitle }));
</script>

<template>
  <component :is="isPanel ? Sheet : PageSection" :title="title" v-bind="given" :quiet="quiet">
    <template v-if="$slots.actions" #[place]><slot name="actions" /></template>
    <component :is="resource ? ResourceState : 'div'" v-bind="resource ? { resource, rows } : {}">
      <div class="region" :class="{ 'region--panel': isPanel, 'region--flush': isPanel && framed && !nothing, 'region--under': !quiet }">
        <p v-if="holds(stale)" class="note note--old" role="status">{{ t('strategy.parts.fresh.region') }}</p>
        <NothingYet v-if="nothing" class="region__none" :text="isNarrowed ? word('narrowed') : empty ?? word('empty')"><slot name="empty" /></NothingYet>
        <slot v-else :answer="answer" />
        <p v-if="holds(withheld)" class="note">{{ word('withheld') }}</p>
      </div>
    </component>
  </component>
</template>

<style scoped>
.region { min-width: 0; }
.region--panel {
    --box-inset: 0px;
    --box-ground: transparent;
    padding: var(--space-5) var(--table-inset);
}
.region--panel.region--under { padding-block-start: var(--space-2); }
.region--panel.region--flush { padding: 0 0 var(--space-3); }
.region--panel:not(.region--flush) > :deep(*) { --table-inset: 0px; }
/* No tile in the tile: what the shared parts lay under themselves elsewhere is the panel here. */
.region--panel :deep(.rows:not(.rows--bare)) { background: none; border-radius: 0; }
.region--panel:not(.region--flush) :deep(.rows__row) { padding-inline: 0; }
.region--panel > .region__none { padding: var(--space-2) 0; background: none; }
.region--flush > :deep(.pager), .region--flush > :deep(.rest) { padding-inline: var(--table-inset); }
.note { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note--old { margin: 0 0 var(--space-3); color: var(--watch); }
.region--flush > .note { padding-inline: var(--table-inset); }
</style>
