<script setup>
/*
 * What companies think of doing together: what for, and what each gives and gets, stand side by side; under them the dealings between them, what
 * could go wrong and what the law says between each two.
 */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import LawCard from '../LawCard.vue';
import ListNotes from '../../legal/ListNotes.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { callsBy } from '../../../lib/strategy/group.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.together.${key}`, values);
const called = computed(() => callsBy({ companies: [...props.record.companies, ...props.scope.companies] }, locale.value));
const content = computed(() => props.record.content);
const days = computed(() => ['starts_on', 'ends_on', 'review_on'].filter((key) => content.value[key]).map((key) => ({ key, day: formatDate(content.value[key], locale.value) })));
const dealings = computed(() => content.value.dealings.map((one, index) => ({
    key: index, what: one.what, between: word('fromTo', { from: asWritten(called.value(one.from)), to: asWritten(called.value(one.to)) }),
    amount: one.amount ? word(`each.${one.every}`, { amount: `${formatDecimal(one.amount, { decimals: decimalsOf(one.amount), locale: locale.value })} ${one.currency}`, basis: t(`strategy.parts.project.bases.${one.basis}`) }) : null,
})));
</script>

<template>
  <Gripping form="step" :wide="8" :rows="[380, 170]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('sides')" :period="t(`strategy.group.about.${content.about}`)" :wide="12" :grips="grips">
        <div class="together">
          <p v-if="content.purpose" class="together__for"><span class="sr-only">{{ word('purpose') }}</span> <bdi dir="auto">{{ content.purpose }}</bdi></p>
          <div class="together__sides">
            <article v-for="one in content.sides" :key="one.company_id">
              <h3><bdi>{{ called(one.company_id) }}</bdi></h3>
              <dl><div v-for="key in ['gives', 'gets']" :key="key" :class="`together__${key}`"><dt>{{ word(key) }}</dt><dd><bdi v-if="one[key]" dir="auto">{{ one[key] }}</bdi><span v-else>{{ word('notWritten') }}</span></dd></div></dl>
            </article>
          </div>
          <dl v-if="days.length > 0" class="together__days"><div v-for="one in days" :key="one.key"><dt>{{ word(one.key) }}</dt><dd>{{ isolateFigures(one.day) }}</dd></div></dl>
        </div>
      </Tile>
    </template>
    <template #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
    <Tile :hue="content.risks ? 'coral' : null" :title="word('risks')" :wide="12"><p class="says"><bdi v-if="content.risks" dir="auto">{{ content.risks }}</bdi><template v-else>{{ word('noRisks') }}</template></p></Tile>
  </Gripping>
  <ListNotes :notes="sentencesOf(record.said ?? [], locale)" />
  <Tile :title="word('dealings')" :wide="12">
    <ul v-if="dealings.length > 0" class="dealings"><li v-for="one in dealings" :key="one.key"><div><strong><bdi>{{ one.what }}</bdi></strong><small>{{ isolateFigures(one.between) }}</small></div><b v-if="one.amount">{{ isolateFigures(one.amount) }}</b><small v-else>{{ word('noAmount') }}</small></li></ul>
    <p v-else class="none">{{ word('noDealings') }}</p>
    <ListNotes v-if="dealings.length > 0" :notes="[word('dealingsNote')]" />
  </Tile>
  <Tile :title="word('law')" :wide="12">
    <div class="between"><LawCard v-for="one in record.between" :key="`${one.one}-${one.other}`" :standing="one.standing" :title="word('betweenTwo', { one: asWritten(called(one.one)), other: asWritten(called(one.other)) })" /></div>
    <ListNotes :notes="[word('lawNote')]" />
  </Tile>
</template>

<style scoped>
.together { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-6); block-size: 100%; }
.together p, .together dl, .together dd, .says, .none { margin: 0; }
.together__for { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.together__sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: var(--space-5); }
.together article { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.together h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.together article dl { display: grid; gap: var(--space-2); }
.together article dl div { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--violet-hue) 26%, transparent); }
.together article dl .together__gives { background: color-mix(in srgb, var(--azure-hue) 30%, transparent); }
.together dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.together dd { font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.together__days { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.together__days dd { font-size: var(--type-3); font-weight: var(--weight-figure); }
.says { font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.dealings { display: grid; gap: var(--space-4); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.dealings li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-5); }
.dealings strong { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.dealings b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.dealings small, .none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.between { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-3); align-items: start; margin-block-end: var(--space-3); }
</style>
