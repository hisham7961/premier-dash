<script setup>
/*
 * What a skill does and under which terms, in words: what it leaves behind, on which data, at what cost, who
 * looks at the result, what it is asked with and what it asks for. The schemas themselves are for programs.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `SkillShown::whole` tells one. */
    skill: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.skills.terms.${key}`);
const nameOf = (one) => asWritten(inLocale(one, 'name', locale.value));
const listed = (items) => (items.length === 0 ? null : formatList(items, locale.value));
const named = (items) => listed((items ?? []).map(nameOf));

/** Null is what the data has, whatever that is; an empty list is none of them. */
const given = (what) => (props.skill.gives[what] === null ? word(`any.${what}`) : named(props.skill.gives[what]));
const gives = computed(() => (props.skill.gives.figures === null && props.skill.gives.tables === null ? word('any.both') : listed([given('figures'), given('tables')].filter(Boolean))));

const facts = computed(() => [
    { key: 'leaves', value: t(`workforce.skills.leaves.${props.skill.effect}`) },
    { key: 'gives', value: gives.value },
    { key: 'takes', value: listed(props.skill.takes.map((one) => (one.required ? t('workforce.skills.terms.always', { what: nameOf(one) }) : nameOf(one)))) },
    { key: 'data', value: t(`workforce.skills.data.${props.skill.data}`) },
    { key: 'reach', value: t(`workforce.skills.reach.${props.skill.reach}`) },
    { key: 'costs', value: t(`workforce.skills.costs.${props.skill.cost}`) },
    { key: 'looks', value: t(`workforce.skills.looks.${props.skill.review}`) },
    { key: 'rights', value: named(props.skill.rights) ?? word('noRight') },
    { key: 'more', value: named(props.skill.more_with) },
    { key: 'needs', value: listed(props.skill.needs.map(({ said }) => saidIn(said, locale.value))) },
    { key: 'worksFor', value: named(props.skill.works_for) },
    { key: 'suits', value: named(props.skill.suits) },
].map((fact) => ({ ...fact, label: word(fact.key), sentence: true })));
</script>

<template>
  <FactList :facts="facts" />
</template>
