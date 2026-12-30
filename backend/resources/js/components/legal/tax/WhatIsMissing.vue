<script setup>
/*
 * What a tax answer is missing, on the signal: the first piece by itself, the others under it, each with its reason and where it is put
 * right. A piece that only Odoo can supply leads nowhere here. Nothing missing takes one quiet line.
 */
import { computed } from 'vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ what, detail, detail_ar, company }]`, as the server lists them; the company by its name, or null. */
    missing: { type: Array, required: true },
    /** From `Gripping`. */
    grips: { type: Object, default: null },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();
const PUT_RIGHT = {
    books: () => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'who' } }),
    registration: () => ({ name: 'legal.taxRegistrations' }),
    approved_rule: () => ({ name: 'legal.sources' }),
    taxes: () => ({ name: 'legal.tax' }),
};
/** One kind of piece is named once, with every reason it is missing for. */
const rows = computed(() => [...Map.groupBy(props.missing, ({ what }) => what)].map(([what, all]) => ({
    key: what,
    kind: t('legal.tax.missing.title'),
    title: t(`legal.tax.missing.${what}`),
    to: PUT_RIGHT[what]?.() ?? null,
    says: [...new Set(all.map((one) => [one.company && asWritten(one.company), inLocale(one, 'detail', locale.value)].filter(Boolean).join(': ')))].filter(Boolean),
})));
</script>

<template>
  <NeedsYou :hue="(auth.can('tax.prepare_calculations') || auth.can('tax.manage_settings')) ? 'lime' : 'graphite'" :title="t('legal.tax.missing.title')" :items="rows.slice(0, 1)" :nothing="t('legal.tax.missing.none')" :grips="grips">
    <template #first>
      <p v-for="line in rows[0].says" :key="line" class="says">{{ isolateFigures(line) }}</p>
      <ul v-if="rows.length > 1" class="also">
        <li v-for="one in rows.slice(1)" :key="one.key">
          <OpenableName :to="one.to">{{ one.title }}</OpenableName>
          <span v-for="line in one.says" :key="line">{{ isolateFigures(line) }}</span>
        </li>
      </ul>
    </template>
  </NeedsYou>
</template>

<style scoped>
.says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.says + .says { margin-block-start: var(--space-1); }
.also { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.also li { display: grid; font-weight: var(--weight-name); }
.also span { font-weight: var(--weight-text); }
</style>
