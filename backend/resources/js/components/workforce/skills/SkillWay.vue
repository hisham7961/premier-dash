<script setup>
/*
 * What a skill does, from what it is asked with to what it hands back: on the one side what it takes, solid where it always needs it and
 * an outline where it can go without, in the middle what it leaves behind, on the other side what it gives.
 */
import { computed } from 'vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** As `SkillShown::whole` tells one. */ skill: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.skills.terms.${key}`);
const nameOf = (one) => inLocale(one, 'name', locale.value);
/** Null is what the data has, whatever that is; an empty list is none of them. */
const gives = computed(() => {
    const { figures, tables } = props.skill.gives;
    if (figures === null && tables === null) return [{ key: 'both', name: word('any.both') }];

    return [['figures', figures], ['tables', tables]].flatMap(([what, items]) => (items === null ? [{ key: what, name: word(`any.${what}`) }] : items.map((one) => ({ key: `${what}.${one.key}`, name: nameOf(one) }))));
});
</script>

<template>
  <div class="path">
    <div class="path__end path__end--in"><h3>{{ word('takes') }}</h3><ul v-if="skill.takes.length > 0"><li v-for="one in skill.takes" :key="one.key" :class="one.required ? 'solid' : 'may'">{{ one.required ? t('workforce.skills.terms.always', { what: nameOf(one) }) : nameOf(one) }}</li></ul></div>
    <div class="path__mid"><span>{{ word('leaves') }}</span><strong>{{ t(`workforce.skills.leaves.${skill.effect}`) }}</strong></div>
    <div class="path__end"><h3>{{ word('gives') }}</h3><ul><li v-for="one in gives" :key="one.key" class="solid">{{ one.name }}</li></ul></div>
  </div>
</template>

<style scoped>
.path { container-type: inline-size; display: grid; line-height: var(--leading-body); }
.path { grid-template-columns: minmax(0, 1fr) minmax(130px, 190px) minmax(0, 1fr); align-items: center; }
.path :is(h3, ul) { margin: 0; padding: 0; list-style: none; }
.path h3 { margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.path ul { display: grid; justify-items: start; gap: var(--space-2); }
.path li { max-inline-size: 100%; padding: var(--space-1) var(--space-3); border-radius: var(--corner-inner); font-size: var(--type-1); overflow-wrap: anywhere; }
.solid { background: var(--up); }
.may { box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
/* Both sides lie against the middle. */
.path__end--in { text-align: end; } .path__end--in ul { justify-items: end; }
/* What is in the middle reaches into both sides, as wide as the band that carries it. */
.path__mid { position: relative; display: grid; align-content: center; justify-items: center; gap: var(--space-1); min-block-size: 132px; margin-inline: var(--space-6); padding: var(--space-3); border-radius: var(--corner-tile); background: var(--sky); color: var(--sky-on); text-align: center; }
.path__mid::before, .path__mid::after { content: ''; position: absolute; inset-block: 40px; inline-size: 22px; background: linear-gradient(var(--sky) 0 0) center / 100% 26px no-repeat; }
.path__mid::before { inset-inline-start: -21px; } .path__mid::after { inset-inline-end: -21px; }
.path__mid span { font-size: var(--type-1); }
.path__mid strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
@media (max-width: 640px) {
    .path { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
    .path__end--in { text-align: start; } .path__end--in ul { justify-items: start; }
    .path__mid { justify-self: stretch; min-block-size: 92px; margin-inline: 0; }
    .path__mid::before, .path__mid::after { inset-inline: 50% auto; inset-block: -21px auto; inline-size: 26px; block-size: 22px; margin-inline-start: calc(-1 * var(--space-3)); background: var(--sky); }
    .path__mid::after { inset-block: auto -21px; }
}
</style>
