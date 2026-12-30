<script setup>
/*
 * What was found and waits for a person, a line each, with one press for "it is so" and one for "it is
 * not". Statements and rows of a register look the same here, because the question is the same.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({
    /** Facts, or rows of a register, as the server lists them. */
    rows: { type: Array, required: true },
    /** `/facts`, `/brands`, `/offers` or `/assets`. */
    path: { type: String, required: true },
    may: { type: Boolean, default: false },
});
const emit = defineEmits(['decided']);
const { t, locale } = useI18n();
const know = useKnow();
const { busy, refusals, decide } = useDecisions((done) => emit('decided', done));

const PAGES = { '/facts': '/strategy/knowledge?fact=', '/brands': '/strategy/brands/', '/offers': '/strategy/brands?tab=offers&offer=', '/assets': '/strategy/assets?asset=' };
const reasons = (one) => [one.found_as, ...(one.why ?? []), ...(one.supported_by ?? [])].map((said) => sentenceOf(said, locale.value));

const lines = computed(() => props.rows.map((one) => {
    const said = props.path === '/facts' ? know.wordsOf(one) : null;

    return {
        key: one.id, to: `${PAGES[props.path]}${one.id}`,
        name: said ? said.text ?? t('strategy.parts.notKnown') : one.address ?? inLocale(one, 'name', locale.value),
        about: [
            said ? formatFacts([said.title, ...said.notes], locale.value) : formatFacts([know.nameOf(props.path === '/offers' ? 'offer_kinds' : 'asset_kinds', one.kind), one.address ? inLocale(one, 'name', locale.value) : null, one.sku], locale.value) || null,
            ...reasons(one),
            one.said_on ? t('strategy.know.says.foundOn', { day: formatDate(one.last_found_on, locale.value) }) : null,
        ],
    };
}));
</script>

<template>
  <div class="proposals">
    <FirstFew v-slot="{ rows: shown }" :rows="lines" :most="6">
      <RowList :rows="shown">
        <template v-if="may" #acts="{ row }">
          <UiButton size="sm" :variant="lines.length === 1 ? 'primary' : 'secondary'" :disabled="busy" :aria-label="t('strategy.know.decide.confirmOf', { name: row.name })" @click="decide(path, [row.key], 'confirm')">{{ t('strategy.know.decide.isSo') }}</UiButton>
          <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="t('strategy.know.decide.refuseOf', { name: row.name })" @click="decide(path, [row.key], 'refuse')">{{ t('strategy.know.decide.isNotSo') }}</UiButton>
        </template>
      </RowList>
    </FirstFew>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.proposals { display: grid; gap: var(--space-2); }
</style>
