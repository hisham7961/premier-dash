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
 * The names stand in one list and each opens on its own explanation, because somebody comes here for
 * one figure and not to read them all. A search that leaves a few opens them.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import OpeningRows from '../components/legal/OpeningRows.vue';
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

const FEW = 3;
const rows = computed(() => entries.value.map((entry) => ({ key: entry.key, name: say(entry, 'name'), open: entries.value.length <= FEW, entry })));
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
            :body="locale === 'ar' ? meta.note_ar : meta.note"
        />

        <div class="find"><UiInput v-model="search" :placeholder="t('app.search')" :aria-label="t('app.search')" /></div>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !entries.length" state="loading" :rows="6" />
        <StateBlock v-else-if="state === 'ready' && !entries.length" state="empty" :retryable="false" />

        <OpeningRows v-else v-slot="{ row: { entry } }" :rows="rows">
            <p class="t-body-sm key mono">{{ entry.key }}</p>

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
        </OpeningRows>
    </PageBody>
</template>

<style scoped>
.find { max-width: 32rem; }
.key { margin: 0 0 var(--space-1); color: var(--text-muted); }
.def {
    display: grid;
    grid-template-columns: 1fr;
    gap: var(--space-1) var(--space-4);
    margin: 0;
}
@media (min-width: 720px) {
    .def { grid-template-columns: 160px 1fr; }
}
.def dt {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    padding-block: var(--space-2);
}
.def dd {
    margin: 0;
    font-size: var(--type-1);
    padding-block: var(--space-2);
}
.caution {
    margin: var(--space-3) 0 0;
    padding: var(--space-3) var(--space-3);
    background: var(--warning-tint);
    border-radius: var(--radius-sm);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
</style>
