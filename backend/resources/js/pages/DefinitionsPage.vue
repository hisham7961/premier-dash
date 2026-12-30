<script setup>
/*
 * How every figure is produced.
 *
 * This page exists because an executive dashboard that cannot explain its own numbers is a
 * dashboard nobody should act on. Each entry states the source, the formula, the date basis,
 * the currency treatment, when the figure cannot be produced, and what to read with care.
 * The list is filtered server-side to what the caller may see, so it never describes a
 * figure their role hides.
 *
 * Somebody comes here for one figure and not to read them all: the names stand in a list, and beside it
 * the one that is chosen, how it is worked out first and large, then what it is read from, then when it is
 * not given. The address names it, so that a definition can be sent. What holds for all of them stands at the foot.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import PageComing from '../components/layout/PageComing.vue';
import Piece from '../components/layout/Piece.vue';
import UiIcon from '../components/UiIcon.vue';
import { useInAddress } from '../composables/useInAddress.js';
import UiInput from '../components/UiInput.vue';
import StateBlock from '../components/StateBlock.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();

const search = ref('');
const { data, state, load, blocked } = useResource(() => analytics.definitions());

const entries = computed(() => {
    const raw = data.value?.data ?? {};
    const list = Array.isArray(raw) ? raw : Object.entries(raw).map(([key, value]) => ({ key, ...value }));
    const needle = search.value.trim().toLowerCase();
    if (!needle) return list;
    return list.filter((entry) =>
        [entry.name, entry.name_ar, entry.key, entry.source, entry.formula]
            .filter(Boolean)
            .some((text) => String(text).toLowerCase().includes(needle)),
    );
});

const open = useInAddress('open');
const meta = computed(() => data.value?.meta ?? null);

/** What it is read from, in the order it is worked out in. */
const FROM = [
    { key: 'source', label: 'source', icon: 'ledger' },
    { key: 'date_basis', label: 'dateBasis', icon: 'calendar' },
    { key: 'currency', label: 'currency', icon: 'cash' },
];
/** The hue of the matter a figure is of, the same as on the page that shows it. */
const HUES = {
    violet: ['confirmed_orders', 'order_count', 'average_order_value', 'net_invoiced_sales', 'ledger_revenue', 'gross_profit', 'gross_margin_percent', 'operating_profit', 'net_profit'],
    coral: ['credit_notes', 'cost_of_sales', 'operating_expenses', 'unclassified_expenses', 'payables'],
    azure: ['collections', 'receivables', 'receivables_ageing', 'cash_position'],
    orchid: ['active_customers', 'new_vs_returning'],
    amber: ['stock_value', 'estimated_stock_value'],
};
const hueOf = (entry) => Object.keys(HUES).find((hue) => HUES[hue].includes(entry.key)) ?? 'petrol';

/*
 * Every field is carried in both languages. Where a translation is missing the English is
 * shown rather than a blank, because a missing explanation is worse than a foreign one.
 */
const say = (entry, key) => (locale.value === 'ar' ? entry[`${key}_ar`] || entry[key] : entry[key]);

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('definitions.title')" />

        <PageComing v-if="blocked || (state === 'loading' && !data)" :state="state" :wide="5" :rows="[420, 200]" @retry="load" />

        <div v-else class="defs">
            <ListAndReading v-model:chosen="open" :items="entries" :label="t('definitions.title')" :key-of="(entry) => entry.key" :name-of="(entry) => say(entry, 'name')">
                <template #bar><UiInput v-model="search" type="search" :placeholder="t('app.search')" :aria-label="t('app.search')" /></template>
                <template #item="{ item }"><span class="name"><i :class="`hue-${hueOf(item)}`" aria-hidden="true" />{{ say(item, 'name') }}</span></template>
                <template #nothing><StateBlock state="empty" :retryable="false" /></template>

                <template #reading="{ item }">
                    <!-- How it is worked out leads, in the hue of its matter. -->
                    <Piece as="section" class="lead" :hue="hueOf(item)" :aria-label="say(item, 'name')">
                        <h2>{{ say(item, 'name') }}</h2>
                        <p class="lead__label">{{ t('definitions.formula') }}</p>
                        <!-- dir="auto" so an English sentence inside the Arabic page keeps its own punctuation at its own end. -->
                        <p class="lead__formula" dir="auto">{{ say(item, 'formula') }}</p>
                        <p class="lead__key mono" dir="ltr">{{ item.key }}</p>
                    </Piece>
                    <Piece class="read">
                        <dl class="from">
                            <div v-for="field in FROM.filter(({ key }) => say(item, key))" :key="field.key">
                                <dt><UiIcon :name="field.icon" :size="18" />{{ t(`definitions.${field.label}`) }}</dt>
                                <!-- Where a figure comes from is told with the name Odoo gives its table, for whoever looks it up there. -->
                                <dd dir="auto" :data-code="field.key === 'source' ? '' : null">{{ say(item, field.key) }}</dd>
                            </div>
                        </dl>
                    </Piece>
                    <Piece v-if="say(item, 'unavailable_when') || say(item, 'caution')" class="read">
                        <dl class="from from--care">
                            <div v-if="say(item, 'unavailable_when')"><dt><UiIcon name="unseen" :size="18" />{{ t('definitions.unavailableWhen') }}</dt><dd dir="auto">{{ say(item, 'unavailable_when') }}</dd></div>
                            <div v-if="say(item, 'caution')" class="is-care"><dt><UiIcon name="watch" :size="18" />{{ t('definitions.caution') }}</dt><dd dir="auto">{{ say(item, 'caution') }}</dd></div>
                        </dl>
                    </Piece>
                </template>
            </ListAndReading>
            <NoteLine v-if="meta" class="note" :notes="[t('definitions.intro'), locale === 'ar' ? meta.note_ar : meta.note]" marked />
        </div>
    </PageBody>
</template>

<style scoped>
.defs { --both-row: 44px; --both-columns: minmax(0, 4fr) minmax(0, 8fr); display: grid; gap: var(--space-3); }
.name { display: flex; align-items: center; gap: var(--space-3); min-block-size: 28px; font-size: var(--type-2); }
.name i { flex: none; inline-size: 8px; block-size: 20px; border-radius: var(--corner-pill); background: var(--hue); }
.lead { display: grid; gap: var(--space-2); padding: var(--space-6) var(--space-5) var(--space-5); }
.lead h2 { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.lead__label { margin: var(--space-4) 0 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.lead__formula { max-inline-size: 60ch; margin: 0; font-size: var(--type-4); line-height: var(--leading-body); }
.lead__key { margin: var(--space-3) 0 0; font-size: var(--type-0); text-align: start; }
.read { margin-block-start: var(--frame-gap); padding: var(--space-5); }
.from { display: grid; gap: var(--space-5); margin: 0; }
.from dt { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.from dd { max-inline-size: 72ch; margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.is-care dt { color: var(--watch); }
.note { padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
</style>
