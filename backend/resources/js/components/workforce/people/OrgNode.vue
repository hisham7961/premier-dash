<script setup>
/* Somebody in the tree of an office with whoever stands under them. A long team is folded until it is asked for. */
import { computed, ref } from 'vue';
import StateMark from '../shared/StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { everybodyUnder } from '../../../lib/workforce/staff.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** One of `treeOf`: who, `team`, `line`, `reviewer`, `reaches_the_office`. */
    node: { type: Object, required: true },
    /** Everybody by id, to name a reviewer. */
    everybody: { type: Object, required: true },
    movable: { type: Boolean, default: false },
    depth: { type: Number, default: 0 },
});
defineEmits(['move']);

/** Further down than this, and in a team larger than this, it is folded at first. */
const [DEPTH, MANY] = [2, 12];
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.people.organisation.${key}`, values);
const under = computed(() => everybodyUnder(props.node));
const isOpen = ref(props.depth < DEPTH && (props.depth === 0 || props.node.team.length <= MANY));
const name = computed(() => asWritten(inLocale(props.node, 'name', locale.value)));
const reviewer = computed(() => props.everybody[props.node.reviewer] ?? null);
</script>

<template>
  <li class="node">
    <div class="node__one" :class="{ 'node__one--gone': !node.reaches_the_office }">
      <button v-if="under > 0" type="button" class="node__fold" :aria-expanded="isOpen" :aria-label="word(isOpen ? 'hide' : 'show', { name })" @click="isOpen = !isOpen"><span :class="{ 'node__turned': isOpen }"><UiIcon name="chevron" :size="16" /></span></button>
      <WhoLine :who="node" class="node__who" />
      <span class="node__marks">
        <StatusChip v-if="node.is_an_owner" tone="neutral" :label="word('owner')" />
        <StatusChip v-if="!node.reaches_the_office" tone="warning" :label="word(node.has_left ? 'left' : 'gone')" />
        <StateMark v-if="node.being === 'ai'" of="deployment" :state="node.state" />
        <span v-if="node.line === 'by_the_department'" class="node__quiet">{{ word('byDepartment') }}</span>
        <span v-if="reviewer" class="node__quiet node__reviewer">{{ word('reviewedBy') }} <bdi>{{ inLocale(reviewer, 'name', locale) }}</bdi></span>
        <span v-if="under > 0 && !isOpen" class="node__quiet">{{ isolateFigures(tn('workforce.people.organisation.team', under, { n: formatNumber(under) })) }}</span>
      </span>
      <UiButton v-if="movable && node.being === 'ai'" size="sm" variant="ghost" :aria-label="word('move', { name })" @click="$emit('move', node)">{{ word('moveShort') }}</UiButton>
    </div>
    <ul v-if="under > 0 && isOpen" class="node__team">
      <OrgNode v-for="one in node.team" :key="one.id" :node="one" :everybody="everybody" :movable="movable" :depth="depth + 1" @move="$emit('move', $event)" />
    </ul>
  </li>
</template>

<style scoped>
.node { min-width: 0; }
.node__one { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); min-height: 52px; padding: var(--space-2) var(--space-3); border-radius: var(--radius-md); background: var(--surface); }
.node__one--gone { border-style: dashed; box-shadow: inset 0 0 0 1px var(--edge); }
.node__who { flex: 1 1 200px; }
.node__marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.node__quiet { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.node__fold { display: inline-grid; place-items: center; flex: none; width: 32px; height: 32px; margin-inline-start: calc(-1 * var(--space-1)); padding: 0; border: 0; border-radius: var(--radius-sm); background: none; color: var(--text-muted); cursor: pointer; }
.node__fold:hover { background: var(--surface-sunken); color: var(--text); }
.node__fold span { display: grid; }
[dir='rtl'] .node__fold span { transform: scaleX(-1); }
.node__fold .node__turned, [dir='rtl'] .node__fold .node__turned { transform: rotate(90deg); }
.node__team { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; padding: 0; padding-inline-start: var(--space-5); margin-inline-start: var(--space-4); border-inline-start: 2px solid var(--border); list-style: none; }
@media (max-width: 640px) { .node__team { padding-inline-start: var(--space-3); margin-inline-start: var(--space-2); } .node__who { flex-basis: 150px; } }
@media (pointer: coarse) { .node__fold { width: 44px; height: 44px; } }
</style>
