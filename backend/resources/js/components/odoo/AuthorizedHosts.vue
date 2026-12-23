<script setup>
/*
 * Which hosts this installation may reach at all — the question that had no interface.
 *
 * There are two host questions in this product and they are easy to confuse. *May this account
 * reach it* is the per-account approval, which has had a screen and tests since V3. *May this
 * installation reach it at all* is this one, and until now its only answer was
 * `ODOO_ALLOWED_HOSTS`, an environment variable on the server. An owner adding a second Odoo
 * account was told to "add it to ODOO_ALLOWED_HOSTS before connecting", on a machine they have
 * no shell on.
 *
 * So the panel sits above the accounts rather than inside one: it is a precondition for adding
 * an account, not a property of an account that exists.
 *
 * Two lists, kept apart, because a reader who cannot tell which one a host is on cannot tell
 * whether the button beside it will do anything. The server's own list is drawn as plain text
 * with no controls and says who sets it. The table is what is on record: hosts somebody authorised
 * by name, each with a revoke, and hosts an account was already read from when only the server's
 * list said yes. Those are read as before, and somebody can authorise them by name, so that they
 * stay when that list changes.
 */
import { computed, ref } from 'vue';
import UiCard from '../UiCard.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import StatusChip from '../StatusChip.vue';
import StateBlock from '../StateBlock.vue';
import DataTable from '../DataTable.vue';
import AlertBanner from '../AlertBanner.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';

const { t, locale } = useI18n();
const ui = useUiStore();

const { data, state, load, blocked } = useResource(() => admin.odooHosts(), { immediate: true });

const hosts = computed(() => data.value?.data ?? []);
const fromEnvironment = computed(() => data.value?.meta?.from_environment ?? []);

const form = ref({ host: '', note: '' });
const busy = ref(false);

const columns = computed(() => [
    { key: 'host', label: t('admin.odoo.hosts.host'), mono: true, primary: true },
    { key: 'accounts', label: t('admin.odoo.hosts.usedBy') },
    { key: 'note', label: t('admin.odoo.hosts.note'), prose: true },
    { key: 'who', label: t('admin.odoo.hosts.authorizedBy') },
    { key: 'state', label: t('admin.odoo.hosts.state') },
]);

async function authorize() {
    const host = form.value.host.trim();
    if (host === '' || busy.value) return;

    busy.value = true;

    try {
        await admin.authorizeOdooHost({ host, note: form.value.note.trim() || null });
        form.value = { host: '', note: '' };
        await load();
        ui.toast(t('admin.odoo.hosts.authorized'), 'success');
    } catch (cause) {
        // The server's own sentence, which names the reason this host was refused — a pattern,
        // an address, a name that resolves inside the network. A wording of our own here would
        // be a second sentence free to drift from the rule it describes.
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

const usedBy = (row) => formatList((row.accounts ?? []).map(asWritten), locale.value);
const fromTheServer = (row) => row.origin === 'server';

/** What it means for the accounts, which nobody should learn from a synchronisation that stopped. */
function afterRevoking(row) {
    if (row.on_the_server) return t('admin.odoo.hosts.revokeStillServer', { host: row.host });

    return row.accounts?.length ? t('admin.odoo.hosts.standsStill', { accounts: usedBy(row) }) : '';
}

async function revoke(row) {
    if (busy.value) return;
    if (!window.confirm(`${t('admin.odoo.hosts.revokeConfirm', { host: row.host })} ${afterRevoking(row)}`.trim())) return;

    busy.value = true;

    try {
        const { meta } = await admin.revokeOdooHost({ host: row.host });
        await load();
        const still = locale.value === 'ar' ? meta?.note_ar : meta?.note;
        ui.toast(still ?? t('admin.odoo.hosts.revoked'), still ? 'warning' : 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/** Somebody answers by name for a host that only the server's list allowed. */
async function takeOver(row) {
    if (busy.value || !window.confirm(t('admin.odoo.hosts.takeOverConfirm', { host: row.host }))) return;

    busy.value = true;

    try {
        await admin.authorizeOdooHost({ host: row.host, note: row.note });
        await load();
        ui.toast(t('admin.odoo.hosts.authorized'), 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiCard :title="t('admin.odoo.hosts.title')" :subtitle="t('admin.odoo.hosts.hint')">
        <StateBlock v-if="blocked" :state="state" @retry="load" />

        <template v-else>
            <AlertBanner tone="info" icon="i" :title="t('admin.odoo.hosts.title')" :body="t('admin.odoo.hosts.note_body')" />

            <form class="add" @submit.prevent="authorize">
                <UiField :label="t('admin.odoo.hosts.host')" :hint="t('admin.odoo.hosts.hostHint')">
                    <UiInput v-model="form.host" dir="ltr" placeholder="example.odoo.com" autocomplete="off" />
                </UiField>
                <UiField :label="t('admin.odoo.hosts.note')">
                    <UiInput v-model="form.note" :placeholder="t('admin.odoo.hosts.notePlaceholder')" autocomplete="off" />
                </UiField>
                <UiButton type="submit" :loading="busy" :disabled="form.host.trim() === ''">
                    {{ t('admin.odoo.hosts.authorize') }}
                </UiButton>
            </form>

            <DataTable v-if="hosts.length" :columns="columns" :rows="hosts" :empty-text="t('table.noResults')">
                <template #cell-accounts="{ row }">{{ usedBy(row) || '\u2014' }}</template>
                <template #cell-note="{ row }"><bdi>{{ row.note || '\u2014' }}</bdi></template>
                <!--
                    The authoriser, always, under a column headed "Authorised by". Drawing the
                    revoker here on a revoked row put one person's name under the other person's
                    heading — which on a list whose whole purpose is who opened a destination and
                    who closed it is the one thing it must not do.
                -->
                <template #cell-who="{ row }">
                    <template v-if="fromTheServer(row)">
                        {{ t('admin.odoo.hosts.byTheServer') }}
                        <span class="when">{{ t('admin.odoo.hosts.recordedOn', { when: formatDate(row.authorized_at, locale) }) }}</span>
                    </template>
                    <template v-else>
                        <bdi>{{ row.authorized_by ?? '\u2014' }}</bdi>
                        <span class="when">{{ formatDate(row.authorized_at, locale) }}</span>
                    </template>
                </template>
                <template #cell-state="{ row }">
                    <div v-if="fromTheServer(row)" class="state">
                        <StatusChip
                            :tone="row.on_the_server ? 'info' : 'warning'"
                            :label="t(`admin.odoo.hosts.${row.on_the_server ? 'liveOnServer' : 'goneFromServer'}`)"
                        />
                        <UiButton variant="ghost" :disabled="busy" @click="takeOver(row)">
                            {{ t('admin.odoo.hosts.takeOver') }}
                        </UiButton>
                    </div>
                    <div v-else class="state">
                        <StatusChip
                            :tone="row.live ? 'positive' : row.on_the_server ? 'info' : 'neutral'"
                            :label="t(`admin.odoo.hosts.${row.live ? 'live' : row.on_the_server ? 'liveOnServer' : 'revokedLabel'}`)"
                        />
                        <UiButton v-if="row.live" variant="ghost" :disabled="busy" @click="revoke(row)">
                            {{ t('admin.odoo.hosts.revoke') }}
                        </UiButton>
                    </div>
                    <span v-if="!row.live && !fromTheServer(row)" class="when">
                        {{ t('admin.odoo.hosts.revokedBy', { who: row.revoked_by ?? '\u2014', when: formatDate(row.revoked_at, locale) }) }}
                    </span>
                </template>
            </DataTable>
            <StateBlock
                v-else
                state="empty"
                :title="t('admin.odoo.hosts.noneTitle')"
                :body="t('admin.odoo.hosts.noneBody')"
                :retryable="false"
            />

            <!--
                The server's list, with no controls, because nothing on this screen can change it.
                Drawn all the same: an owner wondering why a host already works deserves to see
                that it is set on the server rather than concluding the list below is wrong.
            -->
            <div v-if="fromEnvironment.length" class="env">
                <p class="env__label">{{ t('admin.odoo.hosts.fromServer') }}</p>
                <p class="env__hosts" dir="ltr">{{ fromEnvironment.join(', ') }}</p>
                <p class="env__note">
                    {{ locale === 'ar' ? data?.meta?.from_environment_note_ar : data?.meta?.from_environment_note }}
                </p>
            </div>
        </template>
    </UiCard>
</template>

<style scoped>
.add {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) minmax(160px, 1fr) auto;
    gap: 10px;
    align-items: end;
    margin-bottom: 14px;
}
@media (max-width: 640px) {
    .add { grid-template-columns: 1fr; }
}
.when {
    display: block;
    font-size: 11.5px;
    color: var(--text-muted);
}
.state {
    display: flex;
    gap: 8px;
    align-items: center;
}
.env {
    margin-top: 14px;
    padding-top: 12px;
    border-block-start: 1px solid var(--border);
}
.env__label {
    margin: 0 0 4px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
}
.env__hosts {
    margin: 0 0 4px;
    font-family: var(--font-mono);
    font-size: 12.5px;
}
.env__note {
    margin: 0;
    font-size: 12px;
    color: var(--text-subtle);
}
</style>
