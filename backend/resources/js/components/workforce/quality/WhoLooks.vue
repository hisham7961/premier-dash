<script setup>
/*
 * Who has to look at the work, by its risk: the kinds of work that ask for the same stand together, with the step they
 * are on. The steps are those of the server, from the checks alone up to a qualified person, and the higher one stands
 * the more of them are filled. How many are drawn for a second look is said once for a risk where all of it agrees.
 */
import { computed } from 'vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risks: { type: Array, required: true },
    /** The kinds of work: `[{ code, en, ar, look: { risk: level }, sample: { risk: share } }]`. */
    kinds: { type: Array, required: true },
    /** The levels in their order, the least first. */
    levels: { type: Array, required: true },
});

const { t, locale } = useI18n();
const drawn = (n) => isolateFigures(t('workforce.quality.rules.drawn', { n: formatNumber(n, { locale: locale.value }) }));
const columns = computed(() => props.risks.map((risk) => {
    const shares = new Set(props.kinds.map(({ sample }) => sample[risk]));
    const groups = [...Map.groupBy(props.kinds, ({ look, sample }) => `${look[risk].code} ${sample[risk]}`).values()].map((some) => ({
        key: some[0].code, kinds: formatList(some.map((one) => saidIn(one, locale.value)), locale.value), look: saidIn(some[0].look[risk], locale.value),
        step: props.levels.findIndex(({ code }) => code === some[0].look[risk].code) + 1, drawn: shares.size > 1 ? drawn(some[0].sample[risk]) : null,
    })).sort((one, other) => other.step - one.step);

    return { risk, label: t(`workforce.parts.risk.${risk}`), groups, drawn: shares.size === 1 ? drawn([...shares][0]) : null, share: shares.size === 1 ? Number([...shares][0]) : null };
}));
</script>

<template>
  <div class="looks">
    <section v-for="one in columns" :key="one.risk" class="looks__risk">
      <h3>{{ one.label }}</h3>
      <dl>
        <div v-for="group in one.groups" :key="group.key" class="looks__group">
          <dt>{{ group.kinds }}</dt>
          <dd>
            <span class="looks__steps" :class="group.step > 2 ? 'hue-orchid' : 'hue-sky'" aria-hidden="true"><i v-for="n in levels.length" :key="n" :class="{ 'is-on': n <= group.step }" /></span>
            {{ group.look }}
            <small v-if="group.drawn">{{ group.drawn }}</small>
          </dd>
        </div>
      </dl>
      <p v-if="one.drawn" class="looks__drawn"><span class="looks__share" aria-hidden="true"><i :style="{ inlineSize: `${one.share}%` }" /></span>{{ one.drawn }}</p>
    </section>
  </div>
</template>

<style scoped>
.looks { display: grid; flex: 1; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap: var(--space-6); }
.looks__risk { display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
.looks h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-text); color: var(--text-2); }
.looks dl { display: grid; gap: var(--space-5); margin: 0; }
.looks__group { display: grid; gap: var(--space-2); }
.looks dt { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.looks dd { display: grid; justify-items: start; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.looks dd small { font-size: inherit; color: var(--text-2); }
.looks__steps { display: flex; align-items: end; gap: var(--space-1); block-size: 40px; }
.looks__steps i { inline-size: 18px; block-size: calc(25% * var(--at, 1)); border-radius: var(--corner-mark); background: var(--ring-rest); }
.looks__steps i:nth-child(2) { --at: 2; }
.looks__steps i:nth-child(3) { --at: 3; }
.looks__steps i:nth-child(n + 4) { --at: 4; }
.looks__steps i.is-on { background: var(--hue); }
@media (max-width: 640px) {
    /* In a hand the steps stand beside the kinds of work and not between them and what they ask for. */
    .looks__group { grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); align-items: center; }
    .looks dt { grid-area: 1 / 1; font-size: var(--type-2); }
    .looks dd { display: contents; }
    .looks__steps { grid-area: 1 / 2 / span 2; }
}
.looks__drawn { display: grid; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.looks__share { display: block; block-size: 6px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.looks__share i { display: block; block-size: 100%; border-radius: inherit; background: var(--amber-hue); }
</style>
