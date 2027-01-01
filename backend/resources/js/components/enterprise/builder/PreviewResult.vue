<script setup>
/* What a preview found: the first rows as they would be taken in, what would be refused, and what nobody described. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { readable } from '../../../lib/enterprise/builder.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ seen: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.preview.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const list = (all) => inOneLine(all, locale.value);
const value = (one) => (one.value_label ? say(one.value_label) : one.type === 'moment' ? formatDateTime(one.value, locale.value) : one.type === 'day' ? formatDate(one.value, locale.value) : readable(one, word('yes'), word('no'), word('closed')));
const refused = computed(() => props.seen.refused.map((one, nth) => ({ key: `${one.key}-${nth}`, name: one.key ?? word('noNumber'), about: [one.label ? `${say(one.label)}: ${say(one.says)}` : say(one.says)] })));
const notes = computed(() => [
    [word('unknownWords'), list(props.seen.unknown_words.map((one) => `${one.word} (${number(one.times)})`))], [word('missing'), list(props.seen.missing_labels?.map(say) ?? props.seen.missing)],
    [word('undescribed'), list(props.seen.undescribed.map(({ place }) => place))], [word('untold'), list(props.seen.untold.map(({ label }) => say(label)))], [word('without'), list((props.seen.without ?? []).map(({ label }) => say(label)))],
].filter(([, text]) => text !== ''));
</script>

<template>
  <div class="seen" role="status">
    <span v-if="seen.came > 0" class="bar" aria-hidden="true"><i v-if="seen.taken > 0" class="bar__taken" :style="{ flexGrow: seen.taken }" /><i v-if="seen.refused_all > 0" class="bar__refused" :style="{ flexGrow: seen.refused_all }" /></span>
    <p class="sum">{{ tn('enterprise.builder.preview.sum', seen.came, { came: number(seen.came), taken: number(seen.taken), refused: number(seen.refused_all) }) }} <template v-if="seen.goes_on">{{ word('goesOn') }}</template></p>
    <p class="quiet">{{ word(seen.asked === 'account' ? 'askedAccount' : seen.asked ? 'askedOnce' : 'askedNobody') }}</p>
    <section v-for="row in seen.rows" :key="row.key" class="row">
      <h4><bdi>{{ row.key }}</bdi></h4>
      <dl>
        <div v-for="one in row.fields.filter(({ value: its }) => its !== null)" :key="one.field" :class="{ wide: one.type === 'rows' }">
          <dt>{{ say(one.label) }}</dt>
          <dd v-if="one.type === 'rows'"><p v-for="(inner, nth) in one.value" :key="nth">{{ list(inner.filter(({ value: held }) => held !== null).map((its) => `${say(its.label)} \u2068${value(its)}\u2069`)) }}</p></dd>
          <dd v-else><bdi>{{ value(one) }}</bdi></dd>
        </div>
      </dl>
    </section>
    <template v-if="refused.length > 0"><h4>{{ tn('enterprise.builder.preview.refused', seen.refused_all) }}</h4><RowList :rows="refused" bare /></template>
    <dl v-if="notes.length > 0" class="notes"><div v-for="[label, text] in notes" :key="label"><dt>{{ label }}</dt><dd><bdi>{{ text }}</bdi></dd></div></dl>
  </div>
</template>

<style scoped>
.seen { display: grid; gap: var(--space-3); min-inline-size: 0; }
.bar { display: flex; gap: var(--space-1); block-size: 20px; }
.bar i { min-inline-size: 8px; border-radius: var(--corner-pill); }
.bar__taken { background: var(--teal-hue); }
.bar__refused { background: var(--coral-hue); }
.sum { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
h4 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.row { padding-block: var(--space-4); border-block-start: 1px solid var(--border); }
dl { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 9rem), 1fr)); gap: var(--space-3) var(--space-4); margin: 0; }
.notes { grid-template-columns: 1fr; padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
dt { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: 0; font-size: var(--type-1); overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
dd p { margin: 0 0 var(--space-1); }
.wide { grid-column: 1 / -1; }
</style>
