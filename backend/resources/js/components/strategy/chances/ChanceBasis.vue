<script setup>
/*
 * What an opportunity rests on: what speaks for it against what speaks against it, weighed on one line, with the law of the place beside it.
 * Under them the signs, the newest in full and the earlier ones by their name and days.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceList from '../EvidenceList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Gripping from '../../layout/Gripping.vue';
import LawCard from '../LawCard.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { daysOf, sentencesOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf, STRENGTH_TONES } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['ask']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.basis.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const weigh = computed(() => [['supports', 'teal'], ['contradicts', 'coral']].map(([role, hue]) => ({ role, hue, n: (props.one.evidence?.rows ?? []).filter((row) => row.role === role).length })));
const isWeighed = computed(() => weigh.value.some(({ n }) => n > 0));
const signs = computed(() => [...props.one.signs].sort((one, other) => other.seen_on.localeCompare(one.seen_on)).map((sign) => ({
    key: sign.id, name: inLocale(sign, 'title', locale.value), to: sign.link, state: labelOf(sign.strength, locale.value), tone: STRENGTH_TONES[sign.strength.value],
    about: [
        inLocale(sign, 'body', locale.value), inLocale(sign, 'method', locale.value),
        [sign.days ? word('days', { days: daysOf({ start: sign.days[0], end: sign.days[1] }, locale.value) }) : null, sign.data_as_of ? word('asOf', { when: formatDateTime(sign.data_as_of, locale.value) }) : word('seen', { day: formatDate(sign.seen_on, locale.value) })].filter(Boolean).join(' '),
        ...sentencesOf(sign.limitations, locale.value),
    ],
})));
</script>

<template>
  <Gripping form="step" :wide="8">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('evidence')" :wide="12" :grips="grips">
        <div v-if="isWeighed" class="weigh">
          <p v-for="side in weigh" :key="side.role" :class="`hue-${side.hue}`"><strong class="num">{{ count(side.n) }}</strong><span>{{ t(`strategy.parts.evidence.roles.${side.role}`) }}</span></p>
          <span class="weigh__bar" aria-hidden="true"><i v-for="side in weigh.filter(({ n }) => n > 0)" :key="side.role" :class="`hue-${side.hue}`" :style="{ flexGrow: side.n }" /></span>
        </div>
        <EvidenceList :evidence="one.evidence" />
        <template v-if="one.may.prepare" #foot><UiButton size="sm" @click="emit('ask', 'evidence')">{{ t('strategy.chances.form.evidence') }}</UiButton></template>
      </Tile>
    </template>
    <template #beside="{ grips }"><Tile :title="one.law.country ? word('lawOf', { country: countryName(one.law.country, locale) }) : word('law')" :wide="12" :grips="grips"><LawCard class="law" brief :standing="one.law" /><template #foot><p class="note">{{ word('lawNote') }}</p></template></Tile></template>
  </Gripping>
  <CenterRegion v-if="signs.length > 0" :title="word('signs')" :subtitle="word('signsNote')">
    <RowList :rows="signs.slice(0, 1)" />
    <FoldedPart v-for="sign in signs.slice(1)" :key="sign.key" :label="sign.name" :says="sign.about.at(-1)"><RowList bare :rows="[sign]" /></FoldedPart>
  </CenterRegion>
  <p v-else class="note">{{ word('noSigns') }}</p>
</template>

<style scoped>
.weigh { display: grid; grid-template-columns: repeat(2, auto); justify-content: space-between; gap: var(--space-3); margin-block-end: var(--space-5); }
.weigh p { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.weigh p:nth-child(2) { flex-direction: row-reverse; }
.weigh strong { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.weigh__bar { grid-column: 1 / -1; display: flex; gap: var(--space-1); block-size: 20px; }
.weigh__bar i { flex: 1 1 0; border-radius: var(--corner-mark); background: linear-gradient(var(--hue-lit, var(--hue)), var(--hue)); }
.law { --box-inset: 0; --box-ground: transparent; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
