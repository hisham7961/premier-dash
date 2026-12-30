<script setup>
/*
 * Conditions read out as they stand in their boxes: a line each, what joins them above, a group inside a group. One whose boxes are not
 * filled yet is an open line that names what it still wants.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { leafInWords } from '../../../lib/legalRuleForm.js';
import { stillNeeded } from '../../../lib/formFields.js';
import { formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ name: 'SaidConditions' });
const props = defineProps({
    node: { type: Object, required: true },
    /** The boxes of one condition. */
    fields: { type: Array, required: true },
    operators: { type: Array, required: true },
});
const { t, locale } = useI18n();
const words = computed(() => ({ t, locale: locale.value }));
const joined = computed(() => said(props.operators.find(({ code }) => code === props.node.op), locale.value));
const lacks = (leaf) => stillNeeded(props.fields, leaf.values);
</script>

<template>
  <div class="said">
    <p v-if="node.parts.length > 1" class="said__joined">{{ joined }}</p>
    <ul>
      <li v-for="part in node.parts" :key="part.key" :class="{ 'is-open': part.leaf ? lacks(part).length > 0 : part.parts.length === 0 }">
        <span v-if="part.not" class="said__not">{{ t('legal.law.not') }}</span>
        <template v-if="part.leaf">
          <b>{{ isolateFigures(leafInWords(fields, part.values, words)) }}</b>
          <span v-if="lacks(part).length > 0">{{ t('legal.form.needed', { fields: formatList(lacks(part), locale) }) }}</span>
        </template>
        <span v-else-if="part.parts.length === 0">{{ t('legal.law.emptyGroup') }}</span>
        <SaidConditions v-else :node="part" :fields="fields" :operators="operators" />
      </li>
    </ul>
  </div>
</template>

<style scoped>
.said { font-size: var(--type-2); line-height: var(--leading-body); }
p, ul { margin: 0; padding: 0; list-style: none; }
.said__joined, .said span { font-size: var(--type-1); color: var(--text-2); }
li { display: grid; gap: 0; margin-block-start: var(--space-2); padding-inline-start: var(--space-3); border-inline-start: 3px solid var(--sky); }
li.is-open { border-inline-start: 3px dashed var(--amber); }
b { font-weight: var(--weight-name); }
</style>
