<script setup>
/*
 * Whom to begin with: the roles of the catalogue as they stand here. Those made for what the company does come first,
 * and what one lacks stands beside its name before it is chosen.
 */
import { computed, ref } from 'vue';
import FirstFew from '../../FirstFew.vue';
import NothingYet from '../../legal/NothingYet.vue';
import SearchField from '../../legal/SearchField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

/** `roles` of `GET studio/roles`. */
const props = defineProps({ roles: { type: Array, required: true } });
defineEmits(['choose']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.roles.${key}`, values);
const words = ref('');
const department = ref('');
const own = (row, what = 'name') => inLocale(row, what, locale.value);

const departments = computed(() => [{ value: '', label: word('everyDepartment') }, ...[...new Map(props.roles.map((one) => [one.department.key, one.department])).values()].map((one) => ({ value: one.key, label: own(one) }))]);
const plain = (text) => String(text ?? '').normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').toLowerCase();
/** One that fits and nobody has comes before one that is there already, and one made for something else comes last. */
const weight = ({ here, employees }) => (here.fits === false ? 4 : here.there === false ? 2 : 0) + (employees.length > 0 ? 1 : 0);
const found = computed(() => {
    const said = plain(words.value).split(/\s+/).filter(Boolean);

    return props.roles.filter((one) => (department.value === '' || one.department.key === department.value)
        && said.every((word_) => [one.title, one.title_ar, one.about, one.about_ar, one.department.name, one.department.name_ar].some((text) => plain(text).includes(word_))))
        .map((one, at) => ({ one, at })).sort((a, b) => weight(a.one) - weight(b.one) || a.at - b.at).map(({ one }) => one);
});

function standing({ here, employees, for_one_person: isPersonal }) {
    const lacks = here.needs.filter(({ there }) => there === false);

    return [
        employees.length > 0 && !isPersonal ? { key: 'has', says: word('has', { who: formatList(employees.map((one) => own(one)), locale.value) }) } : null,
        here.fits === false ? { key: 'other', says: word('madeForOther'), warns: true } : null,
        lacks.length > 0 ? { key: 'lacks', says: word('lacks', { what: formatList(lacks.map((one) => own(one)), locale.value) }), warns: true } : null,
        here.skills.ready < here.skills.of ? { key: 'skills', says: tn('workforce.studio.roles.skills', here.skills.of, { ready: here.skills.ready }), warns: true } : null,
    ].filter(Boolean);
}
</script>

<template>
  <div class="roles">
    <div class="roles__by">
      <SearchField id="role-q" v-model="words" :label="word('find')" placeholder="" />
      <UiField :label="word('department')" for-id="role-department"><UiSelect id="role-department" v-model="department" :options="departments" /></UiField>
    </div>
    <NothingYet v-if="found.length === 0" :text="word('noneFound')" />
    <FirstFew v-else v-slot="{ rows }" :key="`${words} ${department}`" :rows="found" :most="12">
      <ul class="roles__all">
        <li v-for="one in rows" :key="one.key">
          <button type="button" class="role" @click="$emit('choose', one)">
            <WhoFace :who="{ being: 'ai', look: one.usual.look, ...one.usual }" :size="64" />
            <span class="role__words">
              <strong>{{ own(one, 'title') }}</strong>
              <span>{{ own(one, 'about') }}</span>
              <small v-for="says in standing(one)" :key="says.key" :class="{ role__warns: says.warns }">{{ says.says }}</small>
            </span>
          </button>
        </li>
      </ul>
    </FirstFew>
  </div>
</template>

<style scoped>
.roles { display: grid; gap: var(--space-4); }
.roles__by { display: grid; grid-template-columns: minmax(0, 2fr) minmax(180px, 1fr); gap: var(--space-3); align-items: start; }
.roles__all { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr)); gap: var(--space-2); list-style: none; margin: 0 calc(var(--space-3) * -1); padding: 0; }
.role { display: grid; grid-template-columns: 64px minmax(0, 1fr); gap: var(--space-4); align-items: start; width: 100%; height: 100%; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.role:hover { background: var(--up); }
.role__words { display: grid; gap: var(--space-1); line-height: var(--leading-body); }
.role__words strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.role__words > span { font-size: var(--type-1); color: var(--text-2); }
.role__words small { font-size: var(--type-0); color: var(--text-3); }
.role__words .role__warns { color: var(--warning-text); }
@media (max-width: 600px) { .roles__by { grid-template-columns: minmax(0, 1fr); } }
</style>
