<script setup>
/* Who a company somebody is about to enter might already be. A question, and they may go on. */
import AlertBanner from '../../AlertBanner.vue';
import UiButton from '../../UiButton.vue';
import { nameOf } from '../../../lib/entityWords.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** What `/legal/entities/duplicates` found: a record here, or a company in Odoo that has none. */
    found: { type: Array, required: true },
});
/** Asks for the Odoo company to be the one that is entered. */
defineEmits(['use']);

const { t, locale } = useI18n();
const filters = useFilterStore();

const why = ({ kind, because }) => [
    ...because.map((key) => t(`legal.onboarding.alike.because.${key}`)),
    ...(kind === 'company' ? [t('legal.onboarding.alike.inOdoo')] : []),
].join(' ');

/** A record is read through its Odoo company, so one of its companies has to be among those shown. */
function show({ company_ids: ids }) {
    if (ids.length > 0 && !ids.some((id) => filters.companies.includes(id))) filters.setCompanies([ids[0]]);
}
</script>

<template>
  <AlertBanner :title="t('legal.onboarding.alike.title')" :body="t('legal.onboarding.alike.body')">
    <ul class="alike">
      <li v-for="one in found" :key="`${one.kind}${one.id}`">
        <span class="alike__what">
          <bdi class="alike__name">{{ nameOf(one, locale) }}</bdi>
          <span class="alike__why">{{ why(one) }}</span>
        </span>
        <router-link v-if="one.kind === 'entity'" class="alike__go" :to="{ name: 'legal.entity', params: { entity: one.id } }" :aria-label="t('legal.onboarding.alike.openOf', { name: nameOf(one, locale) })" @click="show(one)">{{ t('legal.onboarding.alike.open') }}</router-link>
        <UiButton v-else size="sm" :aria-label="t('legal.onboarding.alike.useOf', { name: nameOf(one, locale) })" @click="$emit('use', one.id)">{{ t('legal.onboarding.alike.use') }}</UiButton>
      </li>
    </ul>
  </AlertBanner>
</template>

<style scoped>
.alike { margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.alike li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding-block: var(--space-2); }
.alike li + li { border-block-start: 1px solid color-mix(in srgb, var(--warning) 28%, transparent); }
.alike__what { min-width: 0; }
.alike__name { display: block; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.alike__why { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.alike__go { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
