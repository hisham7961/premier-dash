<script setup>
/* The skills that were used in this time, most used first: a bar for how often, its failures and refusals as parts of their own, and how long one takes. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { tookSo } from '../../../lib/workforce/health.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `tools` of `GET health` */
    tools: { type: Array, required: true },
    wide: { type: Number, default: 7 },
});

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.ops.health.${key}`);
const count = (value) => formatNumber(value, { locale: locale.value });
const most = computed(() => Math.max(1, ...props.tools.map((one) => one.used)));
const rows = computed(() => [...props.tools].sort((a, b) => b.used - a.used).map((one) => ({
    ...one, name: saidIn(one.names, locale.value) ?? word('otherTool'),
    parts: ['failed', 'refused'].map((key) => ({ key, share: (Math.min(one[key], one.used) / most.value) * 100 })).filter(({ share }) => share > 0),
    says: inOneLine([one.ms === null ? null : `${word('took')} ${tookSo(one.ms, t, tn, locale.value)}`, `${word('lastUsed')} ${formatDateTime(one.last_at, locale.value)}`].filter(Boolean), locale.value),
})));
</script>

<template>
  <Tile :title="word('tools')" :wide="wide">
    <NothingYet v-if="tools.length === 0" :text="word('noTools')" />
    <ul v-else class="used">
      <li v-for="one in rows" :key="one.skill">
        <p class="used__name"><bdi>{{ one.name }}</bdi></p>
        <p class="used__count"><b class="num">{{ count(one.used) }}</b>{{ ' ' }}<span class="sr-only">{{ word('used') }}</span></p>
        <span class="used__bar" aria-hidden="true" :style="{ inlineSize: `max(12px, ${(one.used / most) * 100}%)` }"><i v-for="part in one.parts" :key="part.key" :class="`is-${part.key}`" :style="{ inlineSize: `${(part.share * most) / one.used}%` }" /></span>
        <p class="used__says">{{ isolateFigures(one.says) }}<template v-for="key in ['failed', 'refused']" :key="key"><b v-if="one[key] > 0" :class="`is-${key}`">{{ word(key) }}: {{ count(one[key]) }}</b></template></p>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.used { display: grid; gap: var(--space-4) var(--space-7); margin: 0; padding: 0; list-style: none; }
.used li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: baseline; }
.used p { margin: 0; }
.used__name { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.used__count b { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.used__bar { grid-column: 1 / -1; display: flex; justify-content: end; block-size: 16px; border-radius: var(--corner-mark); background: var(--sky-hue); overflow: hidden; }
.used__bar .is-failed { background: var(--coral-hue); }
.used__bar .is-refused { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, var(--tile) 3px 7px); }
.used__says { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.used__says b { font-weight: var(--weight-name); color: var(--coral-ink); }
</style>
