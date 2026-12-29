<script setup>
/*
 * The whole office by what it showed: each employee a tower on its face, with one storey for each skill of its terms. A storey
 * that was passed for is solid, one still to be shown is an empty frame. Whoever showed most stands first, and each leads to its
 * exercises.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { standsBy } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ rows: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.overview.${key}`, values);
const openable = useOpenable();
/** More storeys than this make a tower nobody counts: it then ends in a broken edge, and the words say how many there are. */
const MOST = 9;
const towers = computed(() => props.rows.map((row) => {
    const [all, solid] = [row.skills, row.holds.covers.length];
    const drawn = Math.min(all, MOST);
    const full = all > MOST ? Math.round((solid / all) * MOST) : solid;
    const to = openable(`/workforce/academy/employees/${row.employee.id}`);

    return {
        key: row.employee.id, who: whoOf(row.employee), solid, all, stands: standsBy(row),
        storeys: Array.from({ length: drawn }, (_, i) => ({ i, isSolid: i < full })), isCut: all > MOST,
        says: `${inLocale(row.employee, 'name', locale.value)}: ${word(standsBy(row))}. ${tn('workforce.academy.overview.towerSays', all, { shown: solid })}`,
        as: to ? RouterLink : 'span', way: to ? { to } : {},
    };
}).sort((a, b) => b.solid / (b.all || 1) - a.solid / (a.all || 1) || b.solid - a.solid || b.all - a.all));
const KINDS = [['shown', 3], ['partly', 1], ['notYet', 0]];
</script>

<template>
  <div class="city">
    <ul class="city__row">
      <li v-for="(one, at) in towers" :key="one.key">
        <component :is="one.as" v-bind="one.way" class="tower" :class="`tower--${one.stands}`" :aria-label="one.says" :title="one.says" :style="{ '--at': at }">
          <span class="tower__stack" :class="{ 'tower__stack--cut': one.isCut }" aria-hidden="true"><i v-for="storey in one.storeys" :key="storey.i" :class="{ solid: storey.isSolid }" /></span>
          <WhoFace :who="one.who" :size="24" />
        </component>
      </li>
    </ul>
    <ul class="city__key">
      <li v-for="[key, solid] in KINDS" :key="key"><span class="city__sign" aria-hidden="true"><i v-for="n in 3" :key="n" :class="{ solid: 4 - n <= solid }" /></span><span><strong>{{ word(key) }}</strong> {{ word(`${key}Note`) }}</span></li>
    </ul>
  </div>
</template>

<style scoped>
.city { display: grid; gap: var(--space-5); }
.city ul { margin: 0; padding: 0; list-style: none; }
.city__row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-4) 0; }
.city__row li { flex: 1 1 28px; max-inline-size: 36px; }
.tower { display: grid; justify-items: center; gap: var(--space-2); min-block-size: 44px; border-radius: var(--corner-mark); color: inherit; text-decoration: none; }
.tower__stack { display: flex; flex-direction: column-reverse; gap: var(--space-1); inline-size: 22px; }
.tower__stack i { block-size: 13px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px var(--rest-lit); transition: background-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring); }
.tower__stack .solid { background: var(--teal); box-shadow: none; }
.tower__stack--cut { border-block-start: 2px dotted var(--rest-lit); padding-block-start: var(--space-1); }
a.tower:is(:hover, :focus-visible) .tower__stack i:not(.solid) { box-shadow: inset 0 0 0 1.5px var(--text); }
.city__key { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: var(--space-2) var(--space-5); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.city__key li { display: flex; align-items: flex-start; gap: var(--space-2); }
.city__key strong { font-weight: var(--weight-word); color: var(--text); }
.city__sign { display: grid; flex: none; gap: var(--space-1); inline-size: 14px; padding-block-start: var(--space-1); }
.city__sign i { block-size: 5px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1px var(--rest-lit); }
.city__sign .solid { background: var(--teal); box-shadow: none; }
</style>
