<script setup>
/*
 * What the Odoo of one account does not record, and what is read there under another name.
 *
 * It is said before the account goes live, so that nobody learns from a figure that is missing what
 * their release never had. The server decides it: by what the account's own Odoo described of itself,
 * and until then by the release as it is published.
 */
import { computed } from 'vue';
import UiCard from '../UiCard.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `meta.release` of `GET /admin/odoo/{id}/capabilities`. */
    release: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const said = (pair) => (locale.value === 'ar' ? pair?.ar : pair?.en) ?? '';
const unknown = computed(() => props.release.unknown ?? []);
const otherwise = computed(() => props.release.otherwise ?? []);
</script>

<template>
    <UiCard :title="t('admin.odoo.release.title')">
        <p class="says">{{ said(release.says) }}</p>

        <template v-if="unknown.length">
            <h3 class="heading">{{ t('admin.odoo.release.unknown') }}</h3>
            <dl class="rows">
                <div v-for="one in unknown" :key="one.key">
                    <dt>{{ said(one.what) }}</dt>
                    <dd>{{ said(one.says) }}</dd>
                </div>
            </dl>
        </template>

        <details v-if="otherwise.length" class="names">
            <summary>{{ tn('admin.odoo.release.otherwise', otherwise.length) }}</summary>
            <dl class="rows">
                <div v-for="one in otherwise" :key="one.key">
                    <dt>{{ said(one.what) }}</dt>
                    <dd>
                        <bdi v-for="name in one.names" :key="name" dir="ltr" class="name">{{ name }}</bdi>
                        <span v-if="one.says" class="note">{{ said(one.says) }}</span>
                    </dd>
                </div>
            </dl>
        </details>
    </UiCard>
</template>

<style scoped>
.says { margin: 0; color: var(--text-muted); max-inline-size: 72ch; }
.heading { margin: 16px 0 0; font-size: 0.875rem; font-weight: 600; }
.rows { margin: 4px 0 0; }
.rows > div {
    display: grid;
    gap: 2px 24px;
    padding-block: 8px;
    border-block-end: 1px solid var(--border);
    font-size: 0.875rem;
}
@media (min-width: 900px) {
    .rows > div { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
}
.rows dt { font-weight: 600; }
.rows dd { margin: 0; color: var(--text-muted); max-inline-size: 72ch; }
.names { margin-block-start: 16px; }
.names summary { cursor: pointer; font-size: 0.875rem; font-weight: 600; }
.name {
    display: inline-block;
    margin-inline-end: 10px;
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: 0.8125rem;
    overflow-wrap: anywhere;
}
.note { display: block; margin-block-start: 2px; }
</style>
