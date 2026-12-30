<script setup>
/*
 * Two records face to face, with a thread between what they say of the same matter: whole where both say it, broken where they
 * differ, and only begun where one of them is silent. What differs stands first, for it is what decides. The two circles
 * between their names say how sure it is, or what was answered.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidValue from './SaidValue.vue';
import Twins from '../../marks/Twins.vue';
import { besideEachOther, hueOfKind, nameOf } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    match: { type: Object, required: true },
    /** Where each side's thing stands: `{ ours, theirs }`, null where there is no other. */
    ways: { type: Object, required: true },
});
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const SIDES = ['ours', 'theirs'];
const lookOf = (row) => (row.differs ? 'broken' : row.ours.length > 0 && row.theirs.length > 0 ? 'whole' : 'begun');
const rows = computed(() => besideEachOther(props.match.ours, props.match.theirs).map((row) => ({ ...row, look: lookOf(row) })).sort((one, other) => ORDER.indexOf(one.look) - ORDER.indexOf(other.look)));
const ORDER = ['broken', 'whole', 'begun'];
const settled = computed(() => ({ linked: 'one', rejected: 'two' })[props.match.state.key] ?? null);
</script>

<template>
  <div class="both" role="table" :aria-label="t('enterprise.links.bothSides')">
    <div class="both__row both__row--head" role="row">
      <span role="columnheader" class="both__mid"><span class="sr-only">{{ t('enterprise.links.what') }}</span><Twins :sure="match.sureness.key" :settled="settled" :size="64" :hue="hueOfKind(match.kind)" :against="match.against.length > 0" /></span>
      <div v-for="side in SIDES" :key="side" role="columnheader" class="both__whose" :class="`is-${side}`">
        <span class="sr-only">{{ t(`enterprise.links.${side}`) }}</span>
        <ul>
          <li v-for="part in match[side]" :key="part.id">
            <strong><bdi>{{ part.hidden ? t('enterprise.links.hidden') : nameOf(part, locale) }}</bdi></strong>
            <span><bdi>{{ say(part.origin) }}</bdi></span>
            <span v-if="!part.hidden && part.name"><bdi>{{ say(part.calls) }}</bdi></span>
            <span v-if="part.is_there === false">{{ t('enterprise.links.gone') }}</span>
            <OpenableLink v-if="part.link" :to="part.link">{{ t('enterprise.links.openInOdoo') }}</OpenableLink>
          </li>
        </ul>
        <OpenableLink v-if="ways[side]" :to="ways[side]">{{ t(`enterprise.links.${side === 'ours' ? 'madeOf' : 'otherMadeOf'}`) }}</OpenableLink>
      </div>
    </div>
    <div v-for="row in rows" :key="row.key" role="row" class="both__row" :class="`is-${row.look}`">
      <span role="rowheader" class="both__mid both__field"><span>{{ say(row.title) }}</span><i aria-hidden="true" /><span v-if="row.differs" class="both__differs">{{ t('enterprise.links.differs') }}</span></span>
      <div v-for="side in SIDES" :key="side" role="cell" :class="`is-${side}`">
        <p v-for="{ part, value } in row[side]" :key="part.id"><SaidValue :value="value" /><small v-if="match[side].length > 1"> <bdi>{{ say(part.origin) }}</bdi></small></p>
        <p v-if="row[side].length === 0" class="both__quiet">{{ t(`enterprise.links.${match[side].some(({ hidden }) => hidden) ? 'hidden' : 'nothing'}`) }}</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.both { margin-block-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); }
.both__row { display: grid; grid-template-columns: minmax(0, 1fr) 148px minmax(0, 1fr); grid-template-areas: 'ours mid theirs'; align-items: center; gap: 0 var(--space-4); padding-block: var(--space-3); }
.both__row--head { align-items: start; padding-block-end: var(--space-5); }
.is-ours { grid-area: ours; text-align: end; }
.is-theirs { grid-area: theirs; }
.both__mid { grid-area: mid; display: grid; justify-items: center; }
.both__whose ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.both__whose li { display: grid; }
.both__whose strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.both__whose span, .both__whose a { font-size: var(--type-1); color: var(--text-2); overflow-wrap: anywhere; }
.both__whose a { display: inline-flex; align-items: center; min-block-size: 32px; color: var(--text); text-decoration-line: underline; text-underline-offset: 3px; }
.is-ours li a { justify-self: end; }
.both__field { gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-tight); text-align: center; color: var(--text-2); }
.both__field i { inline-size: 100%; block-size: 4px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.is-broken i { background: linear-gradient(90deg, var(--coral-hue) 38%, transparent 38% 62%, var(--coral-hue) 62%); }
.is-begun i { background: repeating-linear-gradient(90deg, var(--text-3) 0 6px, transparent 6px 12px); block-size: 2px; }
.is-broken p { font-weight: var(--weight-lead); }
.both__differs { font-weight: var(--weight-name); color: var(--coral-ink); }
.both p { margin: 0; overflow-wrap: anywhere; }
.both small, .both__quiet { font-size: var(--type-1); color: var(--text-2); }
@media (max-width: 640px) {
    .both__row { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-areas: 'mid mid' 'ours theirs'; gap: var(--space-2) var(--space-4); }
    .is-ours { text-align: start; }
    .is-ours li a { justify-self: start; }
    .is-theirs { text-align: end; }
    .is-theirs li a { justify-self: end; }
    .both__field { grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); inline-size: 100%; }
    .both__whose strong { font-size: var(--type-3); }
}
</style>
