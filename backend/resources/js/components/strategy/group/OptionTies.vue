<script setup>
/* How options belong together: what somebody wrote, what looks as if it did, and the other ends that are not in this view. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { optionAt } from '../../../lib/strategy/group.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    worked: { type: Object, required: true },
    called: { type: Function, required: true },
    titles: { type: Object, required: true },
    forms: { type: Object, default: null },
});

/** What a guess of the center would be written down as. */
const AS = { one_investment: 'same_investment', undoes: 'conflicts' };
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.laid.${key}`, values);
const all = computed(() => ({ ...Object.fromEntries(props.worked.outside.map((one) => [one.id, one.title])), ...props.titles }));
const named = (id) => asWritten(all.value[id] ?? word('elsewhere'));
const ties = computed(() => props.worked.ties.map((one) => ({
    key: one.id, one, name: t(`strategy.group.tied.${one.kind}`, { one: named(one.option_id), other: named(one.other_option_id) }), quote: one.because,
})));
const guesses = computed(() => props.worked.may_be.map((one) => ({ ...one, key: one.option_ids.join('-'), pair: one.option_ids.map(named) })));
const outside = computed(() => props.worked.outside.map((one) => ({ key: one.id, name: one.title, to: optionAt(one), about: [props.called(one.company_id), word('outsideNote')], state: t(`strategy.group.states.${one.state}`) })));
</script>

<template>
  <section v-if="forms || ties.length > 0 || guesses.length > 0 || outside.length > 0" class="ties">
    <div class="ties__head"><h3>{{ word('ties') }}</h3><UiButton v-if="forms" size="sm" :loading="forms.dialog.opening.value === 'tie'" @click="forms.tie()">{{ word('tie') }}</UiButton></div>
    <div v-for="one in guesses" :key="one.key" class="ties__ask">
      <p>{{ isolateFigures(sentenceOf(one.said, locale)) }}</p>
      <p class="ties__pair"><span v-for="title in one.pair" :key="title">{{ title }}</span></p>
      <UiButton v-if="forms" size="sm" @click="forms.tie({ option_id: one.option_ids[0], other_option_id: one.option_ids[1], kind: AS[one.kind] })">{{ word(`write.${one.kind}`) }}</UiButton>
    </div>
    <RowList v-if="ties.length > 0" :rows="ties"><template v-if="forms" #acts="{ row }"><UiButton size="sm" @click="forms.untie(row.one, [named(row.one.option_id), named(row.one.other_option_id)])">{{ word('untie') }}</UiButton></template></RowList>
    <p v-else class="ties__none">{{ word('noTies') }}</p>
    <RowList v-if="outside.length > 0" :rows="outside" />
  </section>
</template>

<style scoped>
.ties { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.ties__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-3); }
.ties h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.ties p { margin: 0; }
.ties__ask { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-3) var(--space-4); color: var(--watch); background: var(--warning-tint); border-radius: var(--corner-inner); }
.ties__pair { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-weight: 500; }
.ties__none { color: var(--text-3); }
</style>
