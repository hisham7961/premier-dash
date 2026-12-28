<script setup>
/* What the adviser does by itself, what it prepares for a person, and what it never does. The words are the server's. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import StatusChip from '../../StatusChip.vue';
import { bySentence } from '../../../lib/strategy/officer.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    lists: { type: Object, required: true },
    /** The keys of everything a mandate can allow, so that what is only not in this one is not said to be forbidden. */
    duties: { type: Array, required: true },
});
const { t, locale } = useI18n();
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
</script>

<template>
  <CenterRegion :title="word('title')">
    <div class="lists">
      <section class="list">
        <header><h3 class="list__name">{{ word('alone') }}</h3><p class="list__why">{{ word(lists.alone.length > 0 ? 'aloneBody' : 'aloneNone') }}</p></header>
        <ul class="list__told">
          <li v-for="one in lists.alone" :key="one.key"><strong>{{ sentenceOf(one.name, locale) }}</strong><span class="list__says">{{ sentenceOf(one.says, locale) }}</span></li>
        </ul>
      </section>
      <section class="list">
        <header><h3 class="list__name">{{ word('prepares') }}</h3><p class="list__why">{{ word('preparesBody') }}</p></header>
        <ul v-if="asks.length > 0" class="list__told">
          <li v-for="one in asks" :key="one.key"><strong>{{ sentenceOf(one.name, locale) }}</strong><span class="list__says">{{ sentenceOf(one.says, locale) }}</span><StatusChip tone="info" :label="word('asksFirst')" /></li>
        </ul>
        <div v-for="group in drafts" :key="group.says?.key" class="list__group">
          <p class="list__says">{{ sentenceOf(group.says, locale) }}</p>
          <ul class="list__names"><li v-for="one in group.items" :key="one.key">{{ sentenceOf(one.name, locale) }}</li></ul>
        </div>
      </section>
      <section class="list">
        <header><h3 class="list__name">{{ word('never') }}</h3></header>
        <div v-for="group in never" :key="group.says" class="list__group">
          <p class="list__says">{{ group.says }}</p>
          <ul class="list__names"><li v-for="one in group.items" :key="one.key">{{ sentenceOf(one.name, locale) }}</li></ul>
        </div>
      </section>
    </div>
  </CenterRegion>
</template>

<style scoped>
.lists { display: grid; grid-template-columns: minmax(0, 1fr); background: var(--surface); border-radius: var(--radius-lg); }
.list { display: grid; align-content: start; gap: var(--space-3); min-width: 0; padding: var(--space-4) var(--space-5); }
.list + .list { border-block-start: 1px solid var(--border); }
.list__name { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; }
.list__why, .list__says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.list__told { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.list__told li { display: grid; justify-items: start; gap: var(--space-1); }
.list__told strong { font-weight: 500; }
.list__names { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); list-style: disc; font-size: var(--type-1); line-height: var(--leading-body); }
@media (min-width: 1100px) {
    .lists { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .list + .list { border-block-start: 0; border-inline-start: 1px solid var(--border); }
}
</style>
