<script setup>
/* One thing the company hangs on: how much goes through it, what it is and what is tied to it, how long it can be gone, and what holds then. */
import DropMenu from '../../ui/DropMenu.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import ViewFigure from '../ViewFigure.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** As the page reads it: `{ id, one, name, kind, quote, ties, weak, bears, share, plan, isCovered }`. */
    row: { type: Object, required: true },
    /** What this reader may do with it: `[{ key, label, isBusy, act }]`; empty for whoever only reads. */
    acts: { type: Array, required: true },
    mayPlan: { type: Boolean, default: false },
    isNear: { type: Boolean, default: false },
});
const { t } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
</script>

<template>
  <li :id="row.id" class="thing" :class="[row.isCovered ? 'hue-teal' : 'hue-coral', { 'is-near': isNear }]">
    <div class="thing__what">
      <p class="thing__name"><bdi>{{ row.name }}</bdi></p>
      <p>{{ row.kind }}</p>
      <p v-for="line in row.ties" :key="line">{{ line }}</p>
      <p v-for="weak in row.weak" :key="weak.text" :class="{ 'is-weak': weak.isGrave }">{{ weak.text }}</p>
      <p v-if="row.quote" class="thing__quote"><bdi>{{ row.quote }}</bdi></p>
      <p v-if="row.one.has_risk"><OpenableLink v-if="row.one.risk" :to="row.one.risk">{{ word('openRisk') }}</OpenableLink><template v-else>{{ word('hasRisk') }}</template></p>
    </div>
    <div class="thing__share">
      <template v-if="row.one.share"><p class="thing__figure"><ViewFigure :metric="row.one.share" /></p><span v-if="row.share !== null" class="thing__bar" aria-hidden="true"><Stretch look="full" :hue="row.isCovered ? 'teal' : 'coral'" :round="4" :style="{ flex: `0 0 ${row.share}%` }" /></span><p>{{ row.shareOf }}</p></template>
      <template v-else><p>{{ t('enterprise.ground.notKnown') }}</p><p class="thing__head">{{ word('goesThrough') }}</p></template>
    </div>
    <div class="thing__bears"><template v-if="row.bears"><p class="thing__figure">{{ row.bears }}</p><p class="thing__head">{{ word('withoutIt') }}</p></template><p v-else>{{ word('nobodySaid') }}</p></div>
    <div class="thing__acts">
      <UiButton v-if="row.one.plan || mayPlan" size="sm" :variant="row.one.plan ? 'ghost' : 'secondary'" :to="row.plan" :aria-label="calledBy(word(row.one.plan ? 'openPlan' : 'writePlan'), `${word(row.one.plan ? 'openPlan' : 'writePlan')}: ${row.name}`)">{{ word(row.one.plan ? 'openPlan' : 'writePlan') }}</UiButton>
      <DropMenu v-if="acts.length > 0" :label="calledBy(word('moreActs'), `${word('moreActs')}: ${row.name}`)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <button v-for="act in acts" :key="act.key" type="button" :disabled="act.isBusy" @click="act.act(row.one)">{{ act.label }}</button>
      </DropMenu>
    </div>
  </li>
</template>

<style scoped>
.thing { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 3fr) minmax(0, 2fr) minmax(0, 3fr); align-items: start; gap: var(--space-3) var(--space-5); margin-inline: calc(-1 * var(--space-3)); padding: var(--space-3); border-radius: var(--corner-mark); transition: background var(--time-quick); }
.thing.is-near { background: var(--up); }
.thing p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.thing .thing__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.thing .thing__figure { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.thing .thing__quote { margin-block-start: var(--space-2); padding-inline-start: var(--space-3); color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.thing .is-weak { color: var(--hue-ink); }
/* In a wide window the name of the column stands once over all of them. */
.thing__head { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
.thing__bar { display: flex; block-size: 8px; margin-block: var(--space-2) var(--space-1); background: var(--up); border-radius: var(--corner-mark); }
.thing__acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-1) var(--space-2); }
@media (max-width: 900px) {
    .thing__head { position: static; inline-size: auto; block-size: auto; clip-path: none; }
    .thing { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .thing__what, .thing__acts { grid-column: 1 / -1; }
    .thing__acts { justify-content: flex-start; }
}
</style>
