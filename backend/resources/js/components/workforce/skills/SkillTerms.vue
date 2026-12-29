<script setup>
/*
 * What a skill does and under which terms, in words: from what it takes to what it gives, then on which data, at what cost, who
 * looks at the result and what it asks for. The schemas themselves are for programs.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import SkillWay from './SkillWay.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `SkillShown::whole` tells one. */
    skill: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.skills.terms.${key}`);
const listed = (items) => (items.length === 0 ? null : formatList(items, locale.value));
const named = (items) => listed((items ?? []).map((one) => asWritten(inLocale(one, 'name', locale.value))));

const facts = computed(() => [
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
  <div class="terms"><SkillWay :skill="skill" /><FactList :facts="facts" /></div>
</template>

<style scoped>
.terms { container-type: inline-size; display: grid; gap: var(--space-6); min-width: 0; }
/* In a narrow column two facts share a line; the last, which counts up departments, has one to itself. */
@container (max-width: 23.99rem) { .terms :deep(.facts) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-5); } .terms :deep(.facts__row:last-child) { grid-column: 1 / -1; } }
</style>
