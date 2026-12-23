<script setup>
/*
 * What a tax answer is missing, a piece at a time, each with where it is put right. A piece that only
 * Odoo can supply leads nowhere here.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ what, detail, detail_ar, company }`, as the server lists them; the company by its name, or null. */
    missing: { type: Array, required: true },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();

const PUT_RIGHT = {
    books: () => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'who' } }),
    registration: () => ({ name: 'legal.taxRegistrations' }),
    approved_rule: () => ({ name: 'legal.sources' }),
    taxes: () => (auth.can('admin.manage_settings') ? { name: 'legal.tax' } : undefined),
};

const rows = computed(() => props.missing.map((one, at) => ({
    key: `${one.what} ${at}`,
    name: t(`legal.tax.missing.${one.what}`),
    to: PUT_RIGHT[one.what]?.(),
    about: [one.company && asWritten(one.company), inLocale(one, 'detail', locale.value)],
})));
</script>

<template>
  <PageSection v-if="rows.length > 0" :title="t('legal.tax.missing.title')"><RowList :rows="rows" /></PageSection>
</template>
