<script setup>
/*
 * Every Odoo account the owner has connected, as a list to choose from.
 *
 * This is the half of the Integration Center that did not exist. The administration screen
 * addressed one connection by a hardcoded id, so an owner who connected a second Odoo
 * account — which the server has always supported, each with its own credentials, its own
 * circuit breaker and its own queue lane — had no way to see it, let alone administer it.
 *
 * Each row answers, for that account alone: what it is called, where it points, whether it
 * is reading live or showing fixtures, how its last health check went, when ITS key expires,
 * how many companies it holds and how many of its synchronisation errors are still
 * outstanding. None of those numbers is combined across accounts anywhere on this screen.
 * Combining figures from two Odoo databases is an accounting decision and not a layout one,
 * and it is the owner's to make.
 *
 * A row is a button, because choosing one changes what the rest of the screen administers.
 * The account's base URL is printed because with several accounts the name is the owner's
 * own label and two of them may read alike; the URL is the thing that cannot be mistaken.
 */
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { HEALTH_TONES, keyTone } from './connections.js';

defineProps({
    accounts: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'add']);

const { t, tn, locale } = useI18n();

/* The account's own key, in the account's own row: with several accounts there is no such
   thing as "the key", and a single date at the top of the screen would be a date about one
   account printed over all of them. */
function keyLabel(account) {
    const key = account.api_key;

    if (!key?.installed) return t('admin.odoo.keyMissing');
    if (!key.expires_at) return t('admin.odoo.keyInstalled', { last4: key.last_four });
    if (key.expired) return t('admin.odoo.keyEndedOn', { date: formatDate(key.expires_at, locale.value) });

    return isolateFigures(tn('admin.odoo.keyExpires', key.days_remaining, {
        date: formatDate(key.expires_at, locale.value),
        days: key.days_remaining,
    }));
}
</script>

<template>
    <ul class="accounts">
        <li v-for="account in accounts" :key="account.id">
            <button
                type="button"
                class="account"
                :class="{ 'account--on': account.id === selectedId }"
                :aria-current="account.id === selectedId ? 'true' : 'false'"
                :disabled="busy"
                @click="emit('select', account.id)"
            >
                <span class="account__lead">
                    <span class="t-h4 account__name"><bdi>{{ account.name }}</bdi></span>
                    <!-- `dir=ltr` so a URL keeps its own direction inside an Arabic page. -->
                    <span class="t-body-sm account__url" dir="ltr">{{ account.base_url }}</span>
                </span>

                <span class="account__chips">
                    <StatusChip
                        :tone="account.is_active ? 'positive' : 'neutral'"
                        :label="account.is_active ? t('admin.odoo.accountActive') : t('admin.odoo.accountDisabled')"
                    />
                    <StatusChip
                        :tone="account.is_demo ? 'warning' : 'info'"
                        :label="account.is_demo ? t('admin.odoo.providerMock') : t('admin.odoo.providerJson2')"
                    />
                    <StatusChip
                        :tone="HEALTH_TONES[account.health?.state] ?? 'neutral'"
                        :label="account.health?.state ? t(`admin.odoo.health.${account.health.state}`, {}, account.health.state) : '—'"
                    />
                    <StatusChip :tone="keyTone(account.api_key)" :label="keyLabel(account)" />
                </span>

                <span class="account__counts">
                    <span class="t-body-sm">{{ tn('admin.odoo.companyCount', account.companies?.length ?? 0) }}</span>
                    <!--
                        Outstanding errors belong to the account that raised them. Shown only
                        when there are some: a zero on every row teaches the reader to stop
                        reading the column.
                    -->
                    <StatusChip
                        v-if="account.unresolved_errors > 0"
                        tone="danger"
                        :label="tn('admin.odoo.errorsOutstanding', account.unresolved_errors)"
                    />
                </span>
            </button>
        </li>
    </ul>

    <div class="add">
        <UiButton variant="primary" size="sm" :disabled="busy" @click="emit('add')">
            {{ t('admin.odoo.addAccount') }}
        </UiButton>
        <p class="t-body-sm hint">{{ t('admin.odoo.addAccountHint') }}</p>
    </div>
</template>

<style scoped>
.accounts {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}
.account {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-4);
    padding: var(--space-3) var(--space-4);
    text-align: start;
    font: inherit;
    color: inherit;
    background: var(--up);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.account:hover:not(:disabled) { background: var(--surface-sunken); }
.account:disabled { cursor: default; }
/* The selected account is marked by a border and an inline-start rule, not by colour alone:
   `aria-current` carries the same fact to a screen reader. `--brand-600` rather than
   `--brand-ink`, because this is a fill and a border and not a letterform — the stylesheet
   keeps the ink token for `color:` and this ramp step for everything drawn. */
.account--on {
    box-shadow: inset 0 0 0 1px var(--bone);
    box-shadow: inset 3px 0 0 0 var(--brand-600);
}
.account__lead { display: flex; flex-direction: column; gap: var(--space-1); min-width: 200px; }
.account__name { margin: 0; }
.account__url { color: var(--text-subtle); word-break: break-all; }
.account__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.account__counts {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin-inline-start: auto;
    color: var(--text-muted);
}
.add { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; margin-top: var(--space-3); }
.hint { margin: 0; color: var(--text-muted); }
</style>
