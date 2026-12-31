<script setup>
/*
 * All that is on record of one supply, drawn as its two ways: what moved, from where it was sent to where it arrived, and under it whose it
 * was, from who supplied it to who bought it. A place a person recorded is full, one the books say is an outline, and one nobody knows
 * is broken and says so. The way of what moved is whole only once its direction is settled.
 */
import { computed } from 'vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { valueText } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ field, value, source }]`, as the server gives them. */
    values: { type: Array, required: true },
    settled: { type: Boolean, default: false },
    /** It is a transfer of data, and what it is of is a kind of data. */
    isData: { type: Boolean, default: false },
    /** The country of the entity: its places are pale, and those abroad have the hue of the world outside. */
    home: { type: String, default: null },
});
const { t, locale } = useI18n();

const fact = (field) => {
    const { value = null, source = null } = props.values.find((one) => one.field === field) ?? {};

    return {
        field, name: t(`legal.crossBorder.field.${field}`), code: value,
        said: valueText(field, value, { t, locale: locale.value }) ?? t('legal.crossBorder.supply.notSaid'),
        look: value === null ? 'unknown' : source?.table === 'cross_border_facts' ? 'byPeople' : 'fromBooks',
    };
};
const ways = computed(() => [
    { key: 'moves', ends: [fact('dispatch_country'), fact('destination_country')], over: fact(props.isData ? 'data_category' : 'supply_kind'), isWhole: props.settled },
    { key: 'whose', ends: [fact('supplier_country'), fact('customer_country')], over: props.isData ? null : fact('customer_is_a_business'), isWhole: false },
]);
const storage = computed(() => fact('storage_country'));
const drawn = computed(() => [...ways.value.flatMap(({ ends, over }) => [...ends, over]), storage.value].filter(Boolean));
const sources = computed(() => ['byPeople', 'fromBooks'].filter((look) => drawn.value.some((one) => one.look === look)));
const saysFrom = ({ look }) => (look === 'unknown' ? null : t(`legal.crossBorder.supply.${look}`));
</script>

<template>
  <div class="ways" role="group" :aria-label="t('legal.crossBorder.supply.whatIsKnown')">
    <dl v-for="way in ways" :key="way.key" class="ways__one" :class="`ways__one--${way.key}`">
      <div v-for="(end, at) in way.ends" :key="end.field" class="ways__end" :class="[`is-${end.look}`, `ways__end--${at}`, { 'is-home': end.code !== null && end.code === home }]">
        <dt>{{ end.name }}</dt>
        <dd><bdi>{{ end.said }}</bdi><span v-if="saysFrom(end)" class="sr-only">{{ inOneLine([saysFrom(end)], locale) }}</span></dd>
      </div>
      <div class="ways__over">
        <template v-if="way.over"><dt>{{ way.over.name }}</dt><dd :class="{ 'is-open': way.over.look === 'unknown' }">{{ way.over.said }}<span v-if="saysFrom(way.over)" class="sr-only">{{ saysFrom(way.over) }}</span></dd></template>
        <i class="ways__line" :class="{ hatched: way.key === 'moves' && !way.isWhole }" aria-hidden="true" />
      </div>
    </dl>
    <div class="ways__key">
      <p v-for="look in sources" :key="look"><i :class="`is-${look}`" aria-hidden="true" />{{ t(`legal.crossBorder.supply.${look}`) }}</p>
      <p>{{ storage.name }}: <b>{{ storage.said }}</b></p>
    </div>
  </div>
</template>

<style scoped>
.ways { container-type: inline-size; display: grid; gap: var(--space-4); margin-block-start: auto; padding-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.ways__one { display: grid; grid-template-columns: minmax(8rem, 3fr) minmax(0, 4fr) minmax(8rem, 3fr); margin: 0; }
.ways dt { color: inherit; opacity: 0.85; }
.ways dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.ways__end { --place: var(--sky-fill); --word: var(--sky-on); --rim: var(--sky); }
/* Full or an outline is who says it. The hue is the place's own, so the key takes none. */
.ways__key i { --place: var(--text-2); --rim: var(--text-2); }
.ways__end { grid-row: 1; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); color: var(--word); background: var(--place); }
.ways__end--0 { grid-column: 1; }
.ways__end--1 { grid-column: 3; }
.ways__end.is-home { --place: var(--bone); --word: var(--on-bone); --rim: var(--bone); }
.ways__end.is-fromBooks { color: var(--text); background: none; box-shadow: inset 0 0 0 2px var(--rim); }
.ways__end.is-unknown { color: var(--text); background: none; outline: 2px dashed var(--text-3); outline-offset: -2px; }
.ways__one--moves .ways__end { padding-block: var(--space-4); }
.ways__over { grid-column: 2; grid-row: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; min-inline-size: 0; }
.ways__over dd.is-open { font-weight: var(--weight-text); }
.ways__line { inline-size: 100%; margin-block-start: var(--space-1); border-block-start: 2px solid var(--text-3); }
.ways__one--moves .ways__line { --hatch-line: var(--hatch); block-size: 16px; border: 0; }
.ways__one--moves .ways__line:not(.hatched) { background: var(--sky); }
.ways__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); color: var(--text-2); }
.ways__key p { display: inline-flex; align-items: center; gap: var(--space-2); margin: 0; }
.ways__key b { font-weight: var(--weight-word); color: var(--text); }
.ways__key i { inline-size: 16px; block-size: 12px; border-radius: 30%; background: var(--place); }
.ways__key i.is-fromBooks { background: none; box-shadow: inset 0 0 0 2px var(--rim); }
@container (max-width: 520px) {
    .ways__one { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2); }
    .ways__end--1 { grid-column: 2; }
    .ways__over { grid-column: 1 / -1; grid-row: 2; flex-flow: row wrap; justify-content: space-between; align-items: baseline; text-align: start; }
    .ways__over dd { font-size: var(--type-2); }
    .ways__line { order: -1; margin-block: 0 var(--space-1); }
    .ways__one--moves .ways__line { block-size: 10px; }
}
</style>
