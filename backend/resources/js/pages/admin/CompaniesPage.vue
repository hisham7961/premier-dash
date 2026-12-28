<script setup>
/*
 * Companies.
 *
 * These records come from Odoo and are never written back. What is editable here is a display
 * name, an accent colour, the order they appear in, and whether a company appears at all. The
 * card says so, because an administrator looking at an editable form reasonably assumes it saves
 * to the system of record.
 *
 * They are grouped by the Odoo account they were read from, and that grouping is not a
 * nicety. A company is only identifiable alongside its account: two Odoo databases can hold
 * companies with the same name and the same internal id — the test suite seeds exactly that
 * collision, because it is the normal case rather than the odd one — so a flat list drawn
 * from several accounts is a list in which no row can be placed. That was the owner's
 * complaint about this screen in as many words: the accounts are separate, and the companies
 * under them have to look it.
 *
 * The grouping is computed here from the `connection` block the companies endpoint already
 * returns. No endpoint was added, and nothing is combined across accounts.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime } from '../../lib/format.js';

const ui = useUiStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.companies());
const companies = computed(() => data.value?.data ?? []);

/*
 * The companies of each account, in the order the server sent them.
 *
 * Keyed on the account's id and never on its name: the name is the owner's own label, two
 * accounts can carry the same one until one is renamed, and collapsing two accounts under one
 * heading is precisely the confusion this grouping exists to remove. A company whose account
 * the server did not name gets its own group rather than being filed under whichever account
 * came first — a missing account is not evidence of belonging to any particular one.
 */
const groups = computed(() => {
    const byKey = new Map();
    const ordered = [];

    for (const company of companies.value) {
        const id = typeof company.connection?.id === 'number' ? company.connection.id : null;
        const key = id === null ? 'unassigned' : `connection:${id}`;

        let group = byKey.get(key);

        if (group === undefined) {
            group = { key, id, name: company.connection?.name ?? null, companies: [] };
            byKey.set(key, group);
            ordered.push(group);
        }

        group.companies.push(company);
    }

    return ordered;
});

/* Only worth drawing a heading when there is more than one account to tell apart. */
const several = computed(() => groups.value.length > 1);

const drafts = ref({});
const saving = ref(null);

function draftFor(company) {
    if (!drafts.value[company.id]) {
        drafts.value[company.id] = {
            display_name_override: company.display_name_override ?? '',
            accent_color: company.accent_color ?? '#4f46e5',
            sequence: company.sequence ?? 0,
            is_selected: company.is_selected !== false,
        };
    }
    return drafts.value[company.id];
}

async function save(company) {
    const draft = draftFor(company);
    const wasShown = company.is_selected !== false;

    // Asked first, because it takes the company away from everybody and not only from this page.
    if (wasShown && !draft.is_selected
        && !window.confirm(t('admin.companies.takeOutConfirm', { name: company.display_name }))) {
        draft.is_selected = true;
        return;
    }

    saving.value = company.id;
    try {
        await admin.updateCompany(company.id, {
            display_name_override: draft.display_name_override || null,
            accent_color: draft.accent_color || null,
            sequence: Number(draft.sequence) || 0,
            is_selected: draft.is_selected,
        });
        ui.toast(t('app.saved'), 'success');
        // The companies at the top of every page are the session's own list of them.
        await Promise.all([load(), auth.refresh().catch(() => null)]);
    } catch (cause) {
        // The last company cannot be taken out: the switch goes back to what the server holds.
        draft.is_selected = wasShown;
        ui.toast(cause.message, 'danger');
    } finally {
        saving.value = null;
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.companies.title')" />

        <AlertBanner tone="info" :title="t('admin.companies.title')" :body="t('admin.companies.readOnlyNote')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !companies.length" state="loading" :rows="3" />

        <template v-else>
            <section v-for="group in groups" :key="group.key" class="group">
                <!--
                    The account's heading, drawn only when there is more than one account.
                    It is a heading rather than a column on each row so that a company can
                    never appear above its account — and the row carries the account's name
                    again in a chip, for the long list where a row has scrolled away from the
                    heading it belongs under.
                -->
                <header v-if="several" class="group__head">
                    <h2 class="t-h4 group__title">
                        <bdi>{{ group.name ?? t('admin.companies.accountUnknown') }}</bdi>
                    </h2>
                    <p class="t-body-sm group__count">{{ tn('admin.companies.inAccount', group.companies.length) }}</p>
                </header>

                <UiCard v-for="company in group.companies" :key="company.id" :title="company.display_name">
                    <template #header>
                        <p class="t-body-sm sub facts-line">
                            <span>{{ t('admin.companies.name') }}: {{ company.name }}</span>
                            <span v-if="company.legal_name">{{ company.legal_name }}</span>
                        </p>
                    </template>
                    <template #actions>
                        <StatusChip
                            v-if="several"
                            tone="info"
                            :label="group.name ?? t('admin.companies.accountUnknown')"
                        />
                        <StatusChip tone="neutral" :label="company.currency_code" />
                        <!-- Two answers of two people: whether Odoo still uses it, and whether it is wanted here. -->
                        <StatusChip v-if="!company.is_active" tone="neutral" :label="t('admin.odoo.companyInactive')" />
                        <StatusChip v-if="company.is_selected === false" tone="warning" :label="t('admin.odoo.companyHidden')" />
                    </template>

                    <div class="form">
                        <UiField :label="t('admin.companies.displayName')">
                            <UiInput v-model="draftFor(company).display_name_override" :placeholder="company.name" />
                        </UiField>
                        <UiField :label="t('admin.companies.accent')">
                            <UiInput v-model="draftFor(company).accent_color" type="color" />
                        </UiField>
                        <UiField :label="t('admin.companies.sequence')">
                            <UiInput v-model="draftFor(company).sequence" inputmode="numeric" numeric />
                        </UiField>
                        <div class="form__shown">
                            <UiSwitch v-model="draftFor(company).is_selected" :label="t('admin.companies.shown')" />
                            <p class="t-body-sm form__hint">{{ t('admin.companies.shownHint') }}</p>
                        </div>
                        <div class="form__submit">
                            <UiButton variant="primary" :loading="saving === company.id" @click="save(company)">
                                {{ t('app.save') }}
                            </UiButton>
                        </div>
                    </div>

                    <p class="t-body-sm meta facts-line">
                        <span v-if="company.vat" class="num">{{ company.vat }}</span>
                        <span v-if="company.country_code">{{ company.country_code }}</span>
                        <span class="datetime">{{ t('freshness.lastUpdated') }}: {{ formatDateTime(company.synced_at, locale) }}</span>
                    </p>
                </UiCard>
            </section>
        </template>
    </PageBody>
</template>

<style scoped>
.group { display: grid; gap: var(--space-3); }
.group__head {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    flex-wrap: wrap;
    /* Set apart from the cards below, so the heading reads as their parent rather than as a
       caption on the first one. */
    margin-top: var(--space-2);
    padding-bottom: var(--space-2);
    border-bottom: 1px solid var(--border);
}
.group__title { margin: 0; }
.group__count { margin: 0; color: var(--text-muted); }
.sub { margin: var(--space-1) 0 0; color: var(--text-subtle); }
.form {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr; }
    .form__shown { grid-column: span 2; }
    .form__submit { justify-content: flex-end; }
}
.form__submit { display: flex; }
.form__hint { margin: var(--space-1) 0 0; max-inline-size: 80ch; color: var(--text-muted); }
.meta { margin: var(--space-3) 0 0; color: var(--text-subtle); }
</style>
