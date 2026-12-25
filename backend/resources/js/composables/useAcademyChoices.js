/* The lists the server fills the choices of the academy from, as a select takes them, in the language of the reader. */
import { computed } from 'vue';
import { useI18n } from '../i18n/index.js';
import { useWorkforceResource } from './useWorkforceView.js';

export function useAcademyChoices() {
    const { locale } = useI18n();
    const read = useWorkforceResource((ask) => ask('/academy/choices'));
    const all = computed(() => read.data.value?.data ?? {});

    return { choicesOf: (key) => (all.value[key] ?? []).map((one) => ({ value: one.key, label: one[locale.value] })) };
}
