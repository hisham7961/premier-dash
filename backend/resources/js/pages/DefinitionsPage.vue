<script setup>
/*
 * How every figure is produced.
 *
 * This page exists because an executive dashboard that cannot explain its own numbers is a
 * dashboard nobody should act on. Each entry states the source, the formula, the date basis,
 * the currency treatment, when the figure cannot be produced, and what to read with care.
 * The list is filtered server-side to what the caller may see, so it never describes a
 * figure their role hides.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiInput from '../components/UiInput.vue';
import AlertBanner from '../components/AlertBanner.vue';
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

const meta = computed(() => data.value?.meta ?? null);

const FIELDS = [
    { key: 'source', label: 'source' },
    { key: 'formula', label: 'formula' },
    { key: 'date_basis', label: 'dateBasis', nowrap: true },
    { key: 'currency', label: 'currency' },
    { key: 'unavailable_when', label: 'unavailableWhen' },
];

/*
 * Every field is carried in both languages. Where a translation is missing the English is
 * shown rather than a blank, because a missing explanation is worse than a foreign one.
 */
const say = (entry, key) => (locale.value === 'ar' ? entry[`${key}_ar`] || entry[key] : entry[key]);

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('definitions.title')" :subtitle="t('definitions.intro')" />

        <AlertBanner
            v-if="meta"
            tone="info"
            icon="i"
            :body="locale === 'ar' ? meta.note_ar : meta.note"
        />

        <UiCard padded>
            <UiInput v-model="search" :placeholder="t('app.search')" />
        </UiCard>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !entries.length" state="loading" :rows="6" />
        <StateBlock v-else-if="state === 'ready' && !entries.length" state="empty" :retryable="false" />

        <UiCard v-for="entry in entries" v-else :key="entry.key" :title="locale === 'ar' ? entry.name_ar : entry.name">
            <template #header>
                <p class="t-body-sm key mono">{{ entry.key }}</p>
            </template>

            <dl class="def">
                <template v-for="field in FIELDS" :key="field.key">
                    <dt v-if="say(entry, field.key)">{{ t(`definitions.${field.label}`) }}</dt>
                    <!-- dir="auto" so an English sentence inside the Arabic page keeps its own
                         punctuation at its own end. -->
                    <!-- Where a figure comes from is told with the name Odoo gives its table, for whoever looks it up there. -->
                    <dd v-if="say(entry, field.key)" dir="auto" :data-code="field.key === 'source' ? '' : null">{{ say(entry, field.key) }}</dd>
                </template>
            </dl>

            <p v-if="say(entry, 'caution')" class="caution" dir="auto">
                <strong>{{ t('definitions.caution') }}:</strong> {{ say(entry, 'caution') }}
            </p>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.key { margin: 2px 0 0; color: var(--text-subtle); }
.def {
    display: grid;
    grid-template-columns: 1fr;
    gap: 2px 16px;
    margin: 0;
}
@media (min-width: 720px) {
    .def { grid-template-columns: 160px 1fr; }
}
.def dt {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
    padding-block: 6px;
}
.def dd {
    margin: 0;
    font-size: 14px;
    padding-block: 6px;
}
.caution {
    margin: 12px 0 0;
    padding: 10px 12px;
    background: var(--warning-tint);
    border-radius: var(--radius-sm);
    font-size: 13.5px;
    line-height: 20px;
}
</style>
