<script setup>
/*
 * One question of the queue: what the two are called, what stands against it, and how much hangs on it. The two circles say how
 * sure it is, in the hue of its kind; the word is written where it is not what nearly every question here carries. Why it is
 * asked stands under the names, and only what the names do not say already.
 */
import { computed } from 'vue';
import EvidenceLines from './EvidenceLines.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SideNames from './SideNames.vue';
import StatusChip from '../../StatusChip.vue';
import Twins from '../../marks/Twins.vue';
import ViewFigure from '../ViewFigure.vue';
import { asked, hueOfKind, sidesOf, SURE } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    match: { type: Object, required: true },
    to: { type: [String, Object], required: true },
    /** Whether it can be answered together with those that are ticked. */
    fits: { type: Boolean, default: true },
    /** Its sureness is the one nearly every question here carries, and the register says it once. */
    sureIsUsual: { type: Boolean, default: false },
    /** The question before it was about the same record: this is another candidate for it. */
    again: { type: Boolean, default: false },
});
const ticked = defineModel('ticked', { type: Boolean, default: false });
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const sides = computed(() => sidesOf(props.match, t, locale.value));
</script>

<template>
  <li class="match" :class="{ 'is-again': again, 'is-ticked': ticked }">
    <label class="match__tick" :title="fits ? undefined : t('enterprise.links.doesNotFit')">
      <input v-model="ticked" type="checkbox" :disabled="!fits && !ticked"><span class="sr-only">{{ t('enterprise.links.choose', { what: asked(match, t, locale) }) }}</span>
    </label>
    <Twins class="match__mark" :sure="match.sureness.key" :size="22" :hue="hueOfKind(match.kind)" :against="match.against.length > 0" :unknown="match.worth?.state !== 'ok'" />
    <div class="match__who">
      <OpenableLink class="match__open" :to="to"><SideNames :sides="sides" :again="again" /></OpenableLink>
      <EvidenceLines class="match__for" :lines="match.for" brief />
    </div>
    <EvidenceLines v-if="match.against.length > 0" class="match__against" :lines="match.against" against />
    <div class="match__worth">
      <span v-if="sureIsUsual" class="sr-only">{{ say(match.sureness.title) }}</span>
      <StatusChip v-else :label="say(match.sureness.title)" :tone="SURE[match.sureness.key]" />
      <ViewFigure v-if="match.worth" :metric="match.worth" />
    </div>
  </li>
</template>

<style scoped>
.match { display: grid; grid-template-columns: 40px 48px minmax(0, 5fr) minmax(0, 3fr) minmax(120px, auto); gap: var(--space-1) var(--space-3); align-items: start; padding-block: var(--space-4); padding-inline: var(--space-2) var(--space-4); border-block-start: 1px solid var(--line); }
.match:first-child, .match.is-again { border-block-start: 0; }
.match.is-again { padding-block-start: 0; }
.match.is-ticked { background: var(--up); border-radius: var(--corner-inner); }
.match__tick { display: grid; place-items: center; inline-size: 40px; min-block-size: 40px; margin-block-start: calc(var(--space-2) * -1); cursor: pointer; }
.match__tick input { inline-size: 18px; block-size: 18px; accent-color: var(--text); }
.match__who { min-inline-size: 0; }
.match__open { display: block; color: inherit; text-decoration: none; }
.match__open:hover { text-decoration: underline; text-underline-offset: 3px; }
.match__open :deep(.names) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); }
.match__for { margin-block-start: var(--space-2); }
.match__worth { grid-column: 5; display: grid; justify-items: end; gap: var(--space-2); font-weight: var(--weight-name); }
@media (max-width: 860px) {
    .match { grid-template-columns: 40px minmax(0, 1fr) auto; }
    .match__mark { grid-column: 2; grid-row: 1; }
    .match__worth { grid-column: 3; grid-row: 1; }
    .match__who, .match__against { grid-column: 2 / -1; }
}
</style>
