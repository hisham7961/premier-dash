<script setup>
/* What the adviser does by itself, what it prepares for a person, and what it never does: three parts beside each other, each with its count and
 * the names it holds; what one of them means opens under its name. The words are the server's. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Tile from '../../layout/Tile.vue';
import { bySentence } from '../../../lib/strategy/officer.js';
import { formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    lists: { type: Object, required: true },
    /** The keys of everything a mandate can allow, so that what is only not in this one is not said to be forbidden. */
    duties: { type: Array, required: true },
});
const { t, locale } = useI18n();
/** On a phone the three stand as their counts, and the names of one open under it. */
const isNarrow = useNarrow('row');
const word = (key) => t(`strategy.cso.officer.lists.${key}`);

/** Every kind of thing that is never done, with why. What stands under one reason stands together. */
const never = computed(() => {
    const isDuty = ({ key }) => props.duties.includes(key);
    const off = props.lists.never.filter(isDuty);

    return [
        ...bySentence(props.lists.never.filter((one) => !isDuty(one))).map(({ says, items }) => ({ says: says ? sentenceOf(says, locale.value) : word('noMandate'), items })),
        ...(off.length > 0 ? [{ says: word('notInMandate'), items: off }] : []),
    ];
});
const drafts = computed(() => bySentence(props.lists.prepares.filter((one) => !one.asks_first)));
const asks = computed(() => props.lists.prepares.filter((one) => one.asks_first));
const inWords = (groups) => groups.map(({ says, items }) => ({ says: sentenceOf(says, locale.value), items }));
/** The three as one list of parts: `told` are names that open what they mean, `groups` names under one sentence. */
const said = computed(() => [
    { key: 'alone', many: props.lists.alone.length, why: word(props.lists.alone.length > 0 ? 'aloneBody' : 'aloneNone'), told: props.lists.alone, groups: [] },
    { key: 'prepares', many: props.lists.prepares.length, why: word('preparesBody'), toldUnder: asks.value.length > 0 ? word('asksFirst') : null, told: asks.value, groups: inWords(drafts.value) },
    { key: 'never', many: props.lists.never.length, why: null, told: [], groups: never.value },
]);
</script>

<template>
  <Tile :title="word('title')" :wide="12">
    <div class="lists">
      <section v-for="list in said" :key="list.key" class="list" :class="`list--${list.key}`">
        <h3 class="list__name"><i aria-hidden="true" />{{ word(list.key) }}<b class="num">{{ formatNumber(list.many, { locale }) }}</b></h3>
        <component :is="isNarrow ? FoldedPart : 'div'" class="list__within" v-bind="isNarrow ? { label: word('whatIsIn') } : {}">
        <p v-if="list.why" class="list__why">{{ list.why }}</p>
        <p v-if="list.toldUnder" class="list__says">{{ list.toldUnder }}</p>
        <ul v-if="list.told.length > 0" class="list__told">
          <li v-for="one in list.told" :key="one.key"><details><summary>{{ sentenceOf(one.name, locale) }}</summary><p class="list__says">{{ sentenceOf(one.says, locale) }}</p></details></li>
        </ul>
        <div v-for="group in list.groups" :key="group.says" class="list__group">
          <p class="list__says">{{ group.says }}</p>
          <ul class="list__names"><li v-for="one in group.items" :key="one.key">{{ sentenceOf(one.name, locale) }}</li></ul>
        </div>
        </component>
      </section>
    </div>
  </Tile>
</template>

<style scoped>
.lists { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-6); }
.list { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.list__name { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.list__name b { margin-inline-start: auto; font-size: var(--type-4); font-weight: var(--weight-figure); }
.list__name i { flex: none; inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: var(--teal-hue); }
.list--prepares .list__name i { background: var(--amber-hue); }
.list--never .list__name i { background: none; box-shadow: inset 0 0 0 2px var(--text-3); }
.list__within, .list__within :deep(.fold__within) { display: grid; gap: var(--space-3); }
.list__why, .list__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.list__told, .list__names { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.list__group { display: grid; gap: var(--space-2); }
.list__names li, .list__told summary { padding: var(--space-2) var(--space-3); border-radius: var(--corner-pill); background: var(--control); color: var(--text); }
.list__told summary { cursor: pointer; }
.list__told details[open] { padding-block-end: var(--space-2); }
.list__told li:has([open]) { flex-basis: 100%; }
.list__told details[open] p { margin: var(--space-2) var(--space-3) 0; }
</style>
