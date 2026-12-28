<script setup>
/*
 * What each column of a file is that its heading does not tell: one nobody here knows, one that
 * stands there twice, one without a name. Only whoever has the file knows.
 */
import { computed } from 'vue';
import FormFields from '../FormFields.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Those that are asked about, in the order they stand: `{letter, heading}`. */
    columns: { type: Array, required: true },
    /** What such a file can have, as the server says it: `{columns, kinds}`. */
    asks: { type: Object, default: null },
    /** `() => Promise`: reads the file again, with what was said. */
    read: { type: Function, required: true },
    /** Something was said since the file was read. */
    isSaidAnew: { type: Boolean, default: false },
});
/** What was said of each, by its letter. */
const said = defineModel({ type: Object, required: true });

/** What is said of a column that has nothing to do with the records. */
const LEFT_OUT = 'left_out';

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();

/** A column every file has, or what some kind of record says. It goes by its name, which several kinds can share. */
const choices = computed(() => {
    const { columns: known = [], kinds = [] } = props.asks ?? {};
    const names = [...known, ...kinds.flatMap((kind) => [...kind.needs, ...kind.may_have])].map((one) => nameOf(one, locale.value));

    return [{ value: LEFT_OUT, label: t('legal.fromFile.columns.leaveOut') }, ...[...new Set(names)].map((name) => ({ value: name, label: name }))];
});
const fields = computed(() => props.columns.map(({ letter, heading }) => ({
    key: letter, type: 'choice', options: choices.value,
    label: heading ? t('legal.fromFile.columns.one', { letter, heading: asWritten(heading) }) : t('legal.fromFile.columns.unnamed', { letter }),
})));
</script>

<template>
  <PageSection :title="t('legal.fromFile.columns.title')">
    <form class="columns" @submit.prevent="run(read)">
      <FormFields v-model="said" :fields="fields" />
      <RefusalNote :reasons="refusals" />
      <UiButton type="submit" :variant="isSaidAnew ? 'primary' : 'secondary'" :loading="busy">{{ t('legal.fromFile.columns.again') }}</UiButton>
    </form>
  </PageSection>
</template>

<style scoped>
.columns { display: grid; gap: var(--space-4); justify-items: start; max-width: 46rem; }
.columns > :first-child { inline-size: 100%; }
</style>
