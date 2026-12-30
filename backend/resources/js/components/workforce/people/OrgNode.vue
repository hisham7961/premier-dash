<script setup>
/*
 * Somebody in the tree of an office with whoever stands under them. At the top they stand large with their teams side by side under them,
 * each team in a piece of its own; a long team is folded until it is asked for, and shows its faces until then.
 */
import { computed, ref } from 'vue';
import StateMark from '../shared/StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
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
    /** Whoever reviews most of them: said once under the tree, and not again beside each. */
    usual: { type: String, default: null },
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
/** Teams first, so that who works alone stands together after them. */
const team = computed(() => (props.depth > 0 ? props.node.team : [...props.node.team].sort((a, b) => (b.team.length > 0) - (a.team.length > 0))));
const name = computed(() => asWritten(inLocale(props.node, 'name', locale.value)));
const reviewer = computed(() => props.node.reviewer === props.usual ? null : props.everybody[props.node.reviewer] ?? null);
</script>

<template>
  <li class="node" :class="[`node--${Math.min(depth, 2)}`, { 'node--team': under > 0 }]">
    <div class="node__one" :class="{ 'node__one--gone': !node.reaches_the_office }">
      <button v-if="under > 0" type="button" class="node__fold" :aria-expanded="isOpen" :aria-label="word(isOpen ? 'hide' : 'show', { name })" @click="isOpen = !isOpen"><span :class="{ 'node__turned': isOpen }"><UiIcon name="chevron" :size="16" /></span></button>
      <WhoLine :who="node" :size="depth === 0 && under > 0 ? 60 : 36" class="node__who" />
      <span class="node__marks">
        <StatusChip v-if="node.is_an_owner" tone="neutral" :label="word('owner')" />
        <StatusChip v-if="!node.reaches_the_office" tone="warning" :label="word(node.has_left ? 'left' : 'gone')" />
        <StateMark v-if="node.being === 'ai' && node.state !== 'active'" of="deployment" :state="node.state" />
        <span v-if="node.line === 'by_the_department'" class="node__quiet">{{ word('byDepartment') }}</span>
        <span v-if="reviewer" class="node__quiet node__reviewer">{{ word('reviewedBy') }} <bdi>{{ inLocale(reviewer, 'name', locale) }}</bdi></span>
        <span v-else-if="usual && node.being === 'ai' && node.reviewer === null" class="node__quiet">{{ word('noReviewer') }}</span>
        <span v-if="under > 0 && !isOpen" class="node__quiet node__folded"><WhoFace v-for="one in node.team.slice(0, 5)" :key="one.id" :who="one" :size="24" />{{ isolateFigures(tn('workforce.people.organisation.team', under, { n: formatNumber(under) })) }}</span>
      </span>
      <UiButton v-if="movable && node.being === 'ai'" size="sm" variant="ghost" class="node__move" :aria-label="word('move', { name })" @click="$emit('move', node)">{{ word('moveShort') }}</UiButton>
    </div>
    <ul v-if="under > 0 && isOpen" class="node__team">
      <OrgNode v-for="one in team" :key="one.id" :node="one" :everybody="everybody" :usual="usual" :movable="movable" :depth="depth + 1" @move="$emit('move', $event)" />
    </ul>
  </li>
</template>

<style scoped>
.node { min-width: 0; }
.node__one { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; min-height: 52px; }
.node__one--gone { padding-inline: var(--space-2); border: 1px dashed var(--edge); border-radius: var(--corner-inner); }
.node__who { grid-area: 1 / 1; justify-self: start; }
.node__marks { grid-area: 2 / 1 / 3 / 4; padding-block-end: var(--space-1); padding-inline-start: calc(36px + var(--space-3)); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.node__marks:empty { display: none; }
.node__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.node__folded { display: flex; align-items: center; gap: var(--space-1); }
.node__fold { display: inline-grid; place-items: center; grid-area: 1 / 3; width: 32px; height: 32px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-3); cursor: pointer; }
.node__fold:hover { background: var(--control); color: var(--text); }
.node__fold span { display: grid; transform: rotate(90deg); }
.node__fold .node__turned { transform: rotate(-90deg); }
.node__move { grid-area: 1 / 2; }
.node__team { margin: 0; padding: 0; list-style: none; }
.node--0.node--team > .node__one :deep(.who__name) { font-size: var(--type-4); font-weight: var(--weight-lead); }
.node--0 > .node__team { columns: 2 260px; column-gap: var(--space-3); margin-block-start: var(--space-3); padding-block-start: var(--space-4); border-block-start: 1px solid var(--edge); }
.node--1 { break-inside: avoid; margin-block-end: var(--space-1); padding-inline: var(--space-3); }
.node--1.node--team { margin-block-end: var(--space-3); padding-block: var(--space-2); border-radius: var(--corner-inner); background: var(--fill); }
.node--1 > .node__team, .node--2 > .node__team { margin-inline-start: var(--space-4); padding-inline-start: var(--space-4); border-inline-start: 1px solid var(--edge); }
@media (max-width: 640px) { .node--0 > .node__team { columns: 1; } .node--1 { margin-block-end: var(--space-2); } .node--1 { padding-inline: var(--space-2); } }
@media (pointer: coarse) { .node__fold { width: 44px; height: 44px; } }
</style>
