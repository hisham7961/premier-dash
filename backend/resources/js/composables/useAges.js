/*
 * How old an amount that is owed is: the five ages the server states, as the columns of a drawing.
 *
 *     const ages = useAges(() => customer.value?.aging, () => customer.value?.open_balance);
 *     <Columns v-model:at="ages.at.value" :items="ages.columns.value" :is-time="false" … />
 *
 * `oldest` is the oldest of them that is late and still owed, which is where the eye is led and what waits for somebody.
 * An age that could not be converted has a hatched ground and no column. Nothing is added up here: the whole is the
 * server's own figure, and only the share of what is older than ninety days is worked out, to be said as a share.
 */
import { computed, ref, watch } from 'vue';
import { useI18n } from '../i18n/index.js';
import { isAvailable } from '../lib/metric.js';
import { formatPercent } from '../lib/money.js';

const AGES = ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus'];

export function useAges(aging, whole) {
    const { t, locale } = useI18n();
    const told = computed(() => aging() ?? null);
    const nameOf = (key) => t(key === 'current' ? 'finance.ageingCurrent' : `finance.${key}`);

    const columns = computed(() => (told.value === null ? [] : AGES.filter((key) => told.value[key]).map((key) => ({
        key,
        name: nameOf(key),
        short: nameOf(key),
        value: isAvailable(told.value[key]) ? told.value[key].value : null,
    }))));
    const last = computed(() => columns.value.findLastIndex((one) => one.key !== 'current' && Number(one.value ?? 0) > 0));
    const oldest = computed(() => (last.value < 0 ? null : { ...columns.value[last.value], metric: told.value[columns.value[last.value].key] }));

    const at = ref(null);
    watch(last, (index) => { at.value = Math.max(0, index); }, { immediate: true });

    /** The first that has a figure speaks for all of them: they share one currency and its precision. */
    const like = computed(() => (told.value === null ? null : AGES.map((key) => told.value[key]).find((metric) => metric?.currency) ?? null));
    const share = computed(() => {
        const [old, all] = [told.value?.overdue_90_plus, whole()].map((metric) => (isAvailable(metric) ? Number(metric.value) : null));
        // What was paid ahead can bring the whole under its oldest part, and a share of that says nothing.
        if (!(old > 0) || !(all > 0) || old > all) return null;

        return t('finance.ageingFinding', { share: formatPercent(String((old / all) * 100), { locale: locale.value, decimals: 0 }) });
    });

    return { columns, oldest, at, share, currency: computed(() => like.value?.currency ?? null), decimals: computed(() => like.value?.decimals ?? 3) };
}
