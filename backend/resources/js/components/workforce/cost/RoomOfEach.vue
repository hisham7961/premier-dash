<script setup>
/*
 * Who has room: every AI employee at work with a place for each task they take at once. A filled place is a task under way, a ring is free, and
 * what waits for one of them stands before the places. Whoever has something on the table comes first. What they can do opens under the name.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { pageOfEmployee } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `employees` of `GET costs/load`. */
    employees: { type: Array, required: true },
});
const { t, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.load.${key}`, words);
const MOST = 12;
const count = (value) => formatNumber(value, { locale: locale.value });
const rows = computed(() => props.employees.map((one) => {
    const name = inLocale(one, 'name', locale.value);

    return {
        ...one, name, who: { id: `d${one.deployment}`, being: 'ai', name: one.name, name_ar: one.name_ar },
        full: Math.min(MOST, one.running), open: Math.min(MOST, Math.max(0, one.free)),
        says: inOneLine([one.running > 0 ? `${say('running')} ${count(one.running)}` : null, one.waiting > 0 ? `${say('queue')} ${count(one.waiting)}` : null, one.free > 0 ? `${say('free')} ${count(one.free)}` : say('full')], locale.value),
        skills: one.skills.length > 0 ? formatList(one.skills.map((skill) => inLocale(skill, 'name', locale.value) ?? t('workforce.cost.unnamed')), locale.value) : say('noSkills'),
    };
}).sort((one, other) => (other.running + other.waiting) - (one.running + one.waiting)));
</script>

<template>
  <div class="room">
    <ul>
      <li v-for="row in rows" :key="row.deployment">
        <WhoFace :who="row.who" :size="36" />
        <div class="room__who">
          <OpenableName :to="pageOfEmployee(row.deployment)"><bdi>{{ row.name }}</bdi></OpenableName>
          <p>{{ row.says }}</p>
          <StateMark v-if="row.state !== 'active'" of="deployment" :state="row.state" />
          <details><summary>{{ say('skills') }}<UiIcon name="down" :size="14" /></summary><p>{{ row.skills }}</p></details>
        </div>
        <span class="room__places" aria-hidden="true"><i v-for="n in Math.min(MOST, row.waiting)" :key="`w${n}`" class="is-waiting" /><i v-for="n in row.full" :key="`r${n}`" class="is-full" /><i v-for="n in row.open" :key="`f${n}`" /></span>
      </li>
    </ul>
    <p class="room__key"><span><i class="is-waiting" />{{ say('queue') }}</span><span><i class="is-full" />{{ say('running') }}</span><span><i />{{ say('freePlace') }}</span></p>
  </div>
</template>

<style scoped>
.room { container-type: inline-size; }
.room ul { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-2) var(--space-6); margin: 0; padding: 0; list-style: none; }
.room li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); align-items: start; padding-block: var(--space-3); }
.room p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.room__who { display: grid; justify-items: start; min-inline-size: 0; font-size: var(--type-2); }
.room summary { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: 32px; font-size: var(--type-1); color: var(--text-2); cursor: pointer; list-style: none; }
.room summary::-webkit-details-marker { display: none; }
.room details[open] summary svg { transform: rotate(180deg); }
.room__places { display: flex; flex-wrap: wrap; justify-content: end; gap: var(--space-1); max-inline-size: 84px; padding-block-start: var(--space-1); }
.room i { box-sizing: border-box; flex: none; inline-size: 16px; block-size: 16px; border: 2px solid var(--sky-hue); border-radius: var(--corner-small); }
.room .is-full { background: var(--sky-hue); }
.room .is-waiting { border-color: var(--amber-hue); border-radius: var(--corner-pill); background: var(--amber-hue); }
.room .room__key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin-block-start: var(--space-4); }
.room__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
@container (max-width: 1080px) { .room ul { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (max-width: 660px) { .room ul { grid-template-columns: minmax(0, 1fr); } }
</style>
