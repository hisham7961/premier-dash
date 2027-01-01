<script setup>
/*
 * What is held for one outside service. Set up: its address, which key and since when, and what may leave with a fault, each of it a decision of
 * its own. Not set up: what will be asked for, so that nobody opens the form and has to go and look for it.
 *
 *     <ServiceHeld :service="one" :provider="as the server gave it" :widens="WIDENS" :leaves="…" :waits="field" @privacy="(field, next) => …" />
 */
import { computed } from 'vue';
import FactList from '../legal/FactList.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import UiSwitch from '../UiSwitch.vue';
import { formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    service: { type: Object, required: true },
    provider: { type: Object, required: true },
    /** The switches that send more, as against those that take something out. */
    widens: { type: Array, required: true },
    /** What leaves with a fault now, in words. */
    leaves: { type: String, default: null },
    /** The switch that waits for its answer. */
    waits: { type: String, default: null },
    /** What the server says of keys. */
    note: { type: String, default: null },
});
defineEmits(['privacy']);
const { t, locale } = useI18n();
const label = (row) => (locale.value === 'ar' ? row.label_ar : row.label);

const facts = computed(() => {
    const provider = props.provider;

    return [
        ...Object.entries(provider.public_fields ?? {}).map(([key, spec]) => ({ key, label: label(spec), value: provider.public_config?.[key] })),
        {
            key: 'secret', label: t('admin.integrations.storedKey'), sentence: true,
            value: provider.secret_last_four ? t('admin.odoo.keyInstalled', { last4: provider.secret_last_four }) : null,
            note: provider.secret_set_at ? `${t('admin.integrations.storedOn')} ${formatDateTime(provider.secret_set_at, locale.value)}` : null,
        },
        { key: 'checked', label: t('admin.integrations.lastChecked'), value: provider.last_checked_at ? formatDateTime(provider.last_checked_at, locale.value) : null },
    ];
});
const isBegun = computed(() => Boolean(props.provider.secret_last_four) || Object.values(props.provider.public_config ?? {}).some(Boolean));
/** What the form will ask for, what it cannot do without first. */
const asks = computed(() => [...Object.values(props.provider.public_fields ?? {}), ...(props.provider.secret_field ? [props.provider.secret_field] : [])].sort((a, b) => Number(b.required) - Number(a.required)));
const groups = computed(() => [true, false].map((wide) => (props.provider.privacy_fields ?? []).filter((field) => props.widens.includes(field) === wide)));
</script>

<template>
  <div class="held">
    <template v-if="!service.isSetUp">
      <!-- Half set up: what is stored already, the last four of the key with it. -->
      <FactList v-if="isBegun" :facts="facts" />
      <ul class="held__asks">
        <li v-for="one in asks" :key="one.label" :class="{ 'is-needed': one.required }"><i aria-hidden="true" /><span>{{ label(one) }} <small v-if="one.required">{{ t('admin.integrations.required') }}</small></span></li>
      </ul>
      <p v-if="note" class="held__quiet">{{ note }}</p>
    </template>
    <template v-else>
      <FactList :facts="facts" />
      <!-- Off by default, each one the owner's own decision, and the six that widen stand apart from the two that narrow. -->
      <FoldedPart v-if="service.takesReports" class="held__leaves" :label="t('admin.integrations.leaving')" :says="leaves">
        <p class="held__quiet">{{ t('admin.integrations.privacyWhy') }}</p>
        <ul v-for="group in groups" :key="group[0]" class="held__switches">
          <li v-for="field in group" :key="field">
            <UiSwitch :model-value="Boolean(provider.privacy_policy?.[field])" :label="t(`admin.integrations.privacy.${field}`)" :disabled="waits === field" @update:model-value="$emit('privacy', field, $event)" />
            <p class="held__quiet">{{ t(`admin.integrations.privacyWhat.${field}`) }}</p>
          </li>
        </ul>
      </FoldedPart>
    </template>
  </div>
</template>

<style scoped>
.held { container-type: inline-size; display: grid; gap: var(--space-3); }
.held__asks { display: grid; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; }
@container (min-width: 460px) { .held__asks { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.held__asks li { display: flex; align-items: baseline; gap: var(--space-2); min-inline-size: 0; line-height: var(--leading-body); color: var(--text-2); }
.held__asks li.is-needed { color: var(--text); font-weight: var(--weight-name); }
.held__asks i { flex: none; inline-size: 9px; block-size: 9px; border: 1.5px solid var(--text-3); border-radius: var(--corner-pill); }
.held__asks .is-needed i { border-color: var(--hue-ink, var(--text)); background: var(--hue-ink, var(--text)); }
.held__asks small { font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.held__quiet { margin: 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.held__leaves { border-block-start: 1px solid var(--line); }
.held__switches { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.held__switches + .held__switches { margin-block-start: var(--space-6); }
@container (min-width: 560px) { .held__switches { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
