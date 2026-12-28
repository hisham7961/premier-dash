<script setup>
/* One question of the queue: both sides beside each other, why it is asked, and how much hangs on it. */
import { computed } from 'vue';
import EvidenceLines from './EvidenceLines.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import ViewFigure from '../ViewFigure.vue';
import { nameOf, SURE } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    match: { type: Object, required: true },
    to: { type: [String, Object], required: true },
    /** Whether it can be answered together with those that are ticked. */
    fits: { type: Boolean, default: true },
    /** Its sureness is the one nearly every question here carries, and the register says it once above them. */
    sureIsUsual: { type: Boolean, default: false },
});
const ticked = defineModel('ticked', { type: Boolean, default: false });
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const sides = computed(() => ['ours', 'theirs'].map((side) => ({ side, part: props.match[side][0] ?? null })));
const title = computed(() => t('enterprise.links.isItOne', { one: nameIn(sides.value[0].part) ?? say(props.match.name), other: nameIn(sides.value[1].part) ?? t('enterprise.links.hidden') }));
const nameIn = (part) => (part === null || part.hidden ? null : nameOf(part, locale.value));
</script>

<template>
  <li class="match">
    <label class="match__tick" :title="fits ? undefined : t('enterprise.links.doesNotFit')">
      <input v-model="ticked" type="checkbox" :disabled="!fits && !ticked"><span class="sr-only">{{ t('enterprise.links.choose', { what: title }) }}</span>
    </label>
    <OpenableLink class="match__sides" :to="to" :aria-label="title">
      <span v-for="{ side, part } in sides" :key="side" class="match__side">
        <bdi v-if="nameIn(part)" class="match__name">{{ nameIn(part) }}</bdi>
        <span v-else class="match__name match__name--hidden">{{ part?.hidden ? t('enterprise.links.hidden') : say(match.name) }}</span>
        <span v-if="part" class="match__origin"><bdi>{{ say(part.origin) }}</bdi></span>
      </span>
    </OpenableLink>
    <div class="match__why"><EvidenceLines :lines="match.for" /><EvidenceLines v-if="match.against.length > 0" :lines="match.against" against /></div>
    <div class="match__worth">
      <!-- Said once over the register, so here it is for the ear alone. -->
      <span v-if="sureIsUsual" class="sr-only">{{ say(match.sureness.title) }}</span>
      <StatusChip v-else :label="say(match.sureness.title)" :tone="SURE[match.sureness.key]" />
      <ViewFigure v-if="match.worth" :metric="match.worth" />
    </div>
  </li>
</template>

<style scoped>
/*
 * No rule between two matches: a match is several lines tall, so the room above and below it has to be plainly
 * greater than the room between its own lines, which is what holds it apart now (SYSTEM.md, 28 December).
 */
.match { display: grid; grid-template-columns: 40px minmax(0, 5fr) minmax(0, 4fr) minmax(120px, auto); gap: var(--space-1) var(--space-4); align-items: start; padding: var(--space-5) 0; }
.match__tick { display: grid; place-items: center; width: 40px; min-height: 40px; cursor: pointer; }
.match__tick input { width: 18px; height: 18px; accent-color: var(--brand-600); }
.match__sides { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); min-height: 40px; color: inherit; text-decoration: none; border-radius: var(--radius-sm); }
.match__sides:hover .match__name { text-decoration: underline; text-underline-offset: 3px; }
.match__sides:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 4px; }
.match__side { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.match__side + .match__side { border-inline-start: 1px solid var(--border); padding-inline-start: var(--space-4); }
.match__name { font-weight: 500; overflow-wrap: anywhere; }
.match__name--hidden, .match__origin { font-weight: 400; font-size: var(--type-1); color: var(--text-muted); }
.match__why { display: grid; gap: var(--space-2); }
.match__worth { display: grid; justify-items: end; gap: var(--space-2); font-weight: 500; }
@media (max-width: 860px) {
    .match { grid-template-columns: 40px minmax(0, 1fr); }
    .match__why, .match__worth { grid-column: 2; }
    .match__worth { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
}
</style>
