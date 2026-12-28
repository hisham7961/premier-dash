<script setup>
/*
 * The companies that belong to one Odoo account.
 *
 * The owner's complaint was that the Odoo screen said nothing about companies at all: a
 * second account could be connected, its companies would be read into the mirror, and the
 * administration screen would still show a flat list with no parent. A company only means
 * anything alongside the account it came from — two Odoo databases can hold companies with
 * the same name and the same internal id, and `seedTwoConnections` in the test suite exists
 * precisely because that collision is the normal case rather than the odd one.
 *
 * So this is the account's own list, rendered under the account and nowhere else. It reads
 * the `companies` block that `GET /admin/odoo` already returns; no endpoint was added for it,
 * and nothing here can reach a company belonging to another account, because the server
 * filtered on `odoo_connection_id` before the payload was built.
 *
 * The name is drawn with `CompanyChip` — the one component in the client that draws the
 * colour the owner chose for a company — rather than with a span of this component's own, so
 * a company reads the same here as it does on an invoice row. The company object is handed
 * over whole rather than by id on purpose: the chip resolves an id against the reader's own
 * grant, and an account that has just been added holds companies nobody has been granted yet,
 * which would leave the newest account looking empty on the one screen whose job is to show
 * what it holds.
 */
import { computed } from 'vue';
import CompanyChip from '../CompanyChip.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    companies: { type: Array, default: () => [] },
});

const { t } = useI18n();

const rows = computed(() => props.companies ?? []);
</script>

<template>
    <p v-if="rows.length === 0" class="t-body-sm none">{{ t('admin.odoo.companiesNone') }}</p>

    <ul v-else class="companies">
        <li v-for="company in rows" :key="company.id" class="company">
            <!-- `labelled` off: the card this list sits in is already titled "Companies in
                 this account", so the chip's own "Company:" prefix would say it twice. -->
            <CompanyChip :company="company" :labelled="false" />

            <span class="company__money">{{ company.currency_code }}</span>
            <!--
                Two different questions, deliberately both answered. `is_active` is Odoo's own answer and the sync
                rewrites it on every run; `is_selected` is the owner's, and a company they have taken out of Premier is
                still in Odoo. Showing only one of them would make a hidden company look deleted.
            -->
            <span v-if="!company.is_active || company.is_selected === false" class="company__standing">
                <span v-if="!company.is_active">{{ t('admin.odoo.companyInactive') }}</span>
                <span v-if="company.is_selected === false">{{ t('admin.odoo.companyHidden') }}</span>
            </span>
        </li>
    </ul>
</template>

<style scoped>
.none { margin: 0; color: var(--text-3); }
.companies { display: grid; gap: var(--space-3); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.company { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); align-items: baseline; }
.company__money { font-size: var(--type-1); color: var(--text-3); }
.company__standing { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--warning-text); }
</style>
