<script setup>
/* What is tied to what, and why. A tie that is only asked is answered here, and one that stands can be taken apart. */
import { computed } from 'vue';
import EvidenceLines from '../links/EvidenceLines.vue';
import SideLine from './SideLine.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asReasons } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    ties: { type: Array, required: true },
    /** The record the page is about: only the other side is shown. */
    about: { type: Object, default: null },
    mayDecide: { type: Boolean, default: false },
});
defineEmits(['confirm', 'undo']);
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const isAbout = (side) => props.about !== null && side.key === props.about.key && side.kind.key === props.about.kind.key && side.origin === props.about.origin;
const rows = computed(() => props.ties.map((tie) => ({ ...tie, shown: isAbout(tie.from) ? [tie.to] : isAbout(tie.to) ? [tie.from] : [tie.from, tie.to] })));
</script>

<template>
  <ul class="ties">
    <li v-for="tie in rows" :key="tie.id">
      <SideLine v-for="side in tie.shown" :key="`${side.kind.key}${side.key}`" :side="side" :amount="tie.shown.length === 1 ? tie.amount : null" />
      <div class="ties__why">
        <EvidenceLines :lines="asReasons(tie.for)" /><EvidenceLines v-if="tie.against.length > 0" :lines="asReasons(tie.against)" against />
        <p v-if="tie.decided_by" class="ties__who">{{ t('enterprise.ties.saidBy', { name: tie.decided_by }) }}<template v-if="tie.why"> <bdi>{{ tie.why }}</bdi></template></p>
        <p v-if="tie.rate" class="ties__who">{{ t('enterprise.ties.atRate', { rate: tie.rate.value, day: tie.rate.on ? formatDate(tie.rate.on, locale) : t('enterprise.ties.noDay') }) }}</p>
      </div>
      <div class="ties__acts">
        <StatusChip :label="say(tie.state.title)" :tone="tie.state.key === 'proposed' ? 'warning' : 'positive'" />
        <template v-if="mayDecide && tie.amount !== undefined && !tie.from.hidden && !tie.to.hidden">
          <UiButton v-if="tie.state.key === 'proposed'" size="sm" @click="$emit('confirm', tie)">{{ t('enterprise.ties.confirm.act') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="$emit('undo', tie)">{{ t('enterprise.ties.undo.act') }}</UiButton>
        </template>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.ties { list-style: none; margin: 0; padding: 0; }
/* Held apart by the room between them: a list in a panel is not ruled paper (SYSTEM.md, 28 December). */
.ties li { display: grid; gap: var(--space-2); padding: var(--space-4) 0; }
.ties li:first-child { padding-top: 0; }
.ties__who { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.ties__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); }
</style>
