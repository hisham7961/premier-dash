<script setup>
/*
 * The countries a product is sold to where no file of it is in force, each with what is on file there.
 *
 * It says what the records show. Whether a country asks for a registration is for its approved rules.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import ProductQuantity from './ProductQuantity.vue';
import UiButton from '../../UiButton.vue';
import { onFileThere, soldTo, soldWithout } from '../../../lib/productTrade.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Every country it is sold to, `trade.countries` of a product. */
    lines: { type: Array, required: true },
    /** A file can be opened from here, for the line sent with the event. */
    mayOpen: { type: Boolean, default: false },
});
defineEmits(['open']);

const { t, locale } = useI18n();
const flagged = computed(() => soldWithout(props.lines));
const several = computed(() => new Set(props.lines.map((line) => line.company_id)).size > 1);
</script>

<template>
  <AlertBanner v-if="flagged.length > 0" tone="warning" :title="t('legal.products.trade.flagged')" :body="t('legal.products.trade.flaggedNote')">
    <ul class="lines">
      <li v-for="line in flagged" :key="`${line.company_id}-${line.country.code}`">
        <div>
          <p class="lines__where">
            <strong>{{ soldTo(line.country, locale) }}</strong>
            <ProductQuantity :metric="line.quantity" />
            <bdi v-if="several" class="lines__who">{{ line.company }}</bdi>
          </p>
          <p class="lines__what">{{ isolateFigures(onFileThere(line, { t, locale })) }}</p>
        </div>
        <router-link v-if="line.file" :to="`/legal/products/files/${line.file.id}`" class="lines__go">{{ t('legal.products.trade.seeFile') }}</router-link>
        <UiButton v-else-if="mayOpen" size="sm" @click="$emit('open', line)">{{ t('legal.products.one.openFile') }}</UiButton>
      </li>
    </ul>
  </AlertBanner>
</template>

<style scoped>
.lines { display: grid; margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.lines li {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
    padding-block: var(--space-2);
    border-block-start: 1px solid color-mix(in srgb, var(--warning) 28%, transparent);
}
.lines li > div { flex: 1 1 18rem; min-width: 0; }
.lines__where { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text); }
.lines__who { font-size: var(--type-1); color: var(--text-muted); }
.lines__what { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lines__go { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
.lines__go:hover { text-decoration: underline; }
</style>
