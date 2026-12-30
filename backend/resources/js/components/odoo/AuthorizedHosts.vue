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
 * with no controls and says who sets it. The rows are what is on record: hosts somebody authorised
 * by name, each with a revoke, and hosts an account was already read from when only the server's
 * list said yes. Those are read as before, and somebody can authorise them by name, so that they
 * stay when that list changes.
 *
 * Ports the same way. 443 is open for every host because the server says so, and it stands with the
 * server's own list. An Odoo that answers on another one is authorised together with that port, which
 * is then open on this host alone and can be closed on its own.
 */
import { computed, ref } from 'vue';
import AskOnce from '../legal/AskOnce.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import StateBlock from '../StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const { asked, ask, answer } = useAsk();

const { data, state, load, blocked } = useResource(() => admin.odooHosts(), { immediate: true });

const hosts = computed(() => data.value?.data ?? []);
const fromEnvironment = computed(() => data.value?.meta?.from_environment ?? []);
const openForAll = computed(() => (data.value?.meta?.ports ?? []).join(', '));

const empty = () => ({ host: '', port: '', note: '' });
const form = ref(empty());
const busy = ref(false);

/** What lets something through first, and what was taken back after it. */
const rows = computed(() => [...hosts.value].sort((a, b) => Number(b.live || b.on_the_server) - Number(a.live || a.on_the_server)));

async function authorize() {
    const host = form.value.host.trim();
    if (host === '' || busy.value) return;

    busy.value = true;

    try {
        // A pasted address may carry its port. The server reads it out, so that one rule decides.
        const { data: said } = await admin.authorizeOdooHost({
            host, port: String(form.value.port).trim() || null, note: form.value.note.trim() || null,
        });
        form.value = empty();
        await load();
        ui.toast(said?.port ? t('admin.odoo.hosts.portAllowed', { host: said.host, port: said.port }) : t('admin.odoo.hosts.authorized'), 'success');
    } catch (cause) {
        // The server's own sentence, which names the reason this host was refused — a pattern,
        // an address, a name that resolves inside the network, a port of another service. A
        // wording of our own here would be a second sentence free to drift from the rule it describes.
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

const usedBy = (row) => formatList((row.accounts ?? []).map(asWritten), locale.value);
/** How it stands, where it is not simply authorised, which the heading above the rows already says. */
function standingOf(row) {
    if (fromTheServer(row)) return t(`admin.odoo.hosts.${row.on_the_server ? 'liveOnServer' : 'goneFromServer'}`);
    if (row.live) return null;

    return row.on_the_server ? t('admin.odoo.hosts.liveOnServer') : t('admin.odoo.hosts.revokedLabel');
}
const fromTheServer = (row) => row.origin === 'server';

/** What it means for the accounts, which nobody should learn from a synchronisation that stopped. */
function afterRevoking(row) {
    if (row.on_the_server) return t('admin.odoo.hosts.revokeStillServer', { host: row.host });

    return row.accounts?.length ? t('admin.odoo.hosts.standsStill', { accounts: usedBy(row) }) : '';
}

function revoke(row) {
    return takeBack({ host: row.host }, t('admin.odoo.hosts.revokeHost', { host: row.host }), `${t('admin.odoo.hosts.revokeConfirm', { host: row.host })} ${afterRevoking(row)}`, t('admin.odoo.hosts.revoked'));
}

function closePort(row, port) {
    const stops = port.accounts?.length ? t('admin.odoo.hosts.standsStill', { accounts: usedBy(port) }) : '';

    return takeBack(
        { host: row.host, port: port.port },
        t('admin.odoo.hosts.portCloseOne', { host: row.host, port: port.port }),
        `${t('admin.odoo.hosts.portCloseConfirm', { host: row.host, port: port.port })} ${stops}`,
        t('admin.odoo.hosts.portClosed', { host: row.host, port: port.port }),
    );
}

async function takeBack(what, title, question, done) {
    if (busy.value || !await ask({ title, body: question.trim(), action: t(what.port ? 'admin.odoo.hosts.portCloseNow' : 'admin.odoo.hosts.revokeNow'), danger: true })) return;

    busy.value = true;

    try {
        const { meta } = await admin.revokeOdooHost(what);
        await load();
        const still = locale.value === 'ar' ? meta?.note_ar : meta?.note;
        ui.toast(still ?? done, still ? 'warning' : 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/** Somebody answers by name for a host that only the server's list allowed. */
async function takeOver(row) {
    if (busy.value || !await ask({ title: t('admin.odoo.hosts.takeOver'), body: t('admin.odoo.hosts.takeOverConfirm', { host: row.host }), action: t('admin.odoo.hosts.authorize') })) return;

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
    <Sheet :title="t('admin.odoo.hosts.title')" :notes="[t('admin.odoo.hosts.hint'), t('admin.odoo.hosts.note_body')]">
        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!data" state="loading" :rows="2" />

        <template v-else>
            <SheetPart>
                <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="t('admin.odoo.hosts.noneBody')" :retryable="false" />
                <ul v-else class="hosts">
                    <li v-for="row in rows" :key="row.host" class="host" :class="{ 'host--shut': !row.live && !row.on_the_server }">
                        <div class="host__is">
                            <p class="host__name"><bdi dir="ltr">{{ row.host }}</bdi></p>
                            <p v-if="standingOf(row)" class="host__standing">{{ standingOf(row) }}</p>
                            <p v-if="row.accounts?.length">{{ t('admin.odoo.hosts.usedBy') }}: {{ usedBy(row) }}</p>
                            <p v-if="row.note"><bdi>{{ row.note }}</bdi></p>
                            <!-- The authoriser, always. Whoever took it back stands on a line of their own, under their own word. -->
                            <p>{{ fromTheServer(row)
                                ? t('admin.odoo.hosts.recordedOn', { when: formatDate(row.authorized_at, locale) })
                                : t('admin.odoo.hosts.byOn', { who: row.authorized_by ? asWritten(row.authorized_by) : '\u2014', when: formatDate(row.authorized_at, locale) }) }}</p>
                            <p v-if="!row.live && !fromTheServer(row)">{{ t('admin.odoo.hosts.revokedBy', { who: row.revoked_by ? asWritten(row.revoked_by) : '\u2014', when: formatDate(row.revoked_at, locale) }) }}</p>
                            <!-- Another port is open on this host alone, and is closed on its own. -->
                            <p v-for="port in row.ports ?? []" :key="port.port" class="host__port">
                                <span>{{ t('admin.odoo.hosts.port') }} <bdi class="num" dir="ltr">{{ port.port }}</bdi>. <span>{{ port.live || !port.revoked_at
                                    ? t('admin.odoo.hosts.portAllowedBy', { who: port.authorized_by ? asWritten(port.authorized_by) : '\u2014', when: formatDate(port.authorized_at, locale) })
                                    : t('admin.odoo.hosts.portClosedBy', { who: port.revoked_by ? asWritten(port.revoked_by) : '\u2014', when: formatDate(port.revoked_at, locale) }) }}</span></span>
                                <UiButton v-if="port.live" variant="ghost" size="sm" :disabled="busy" :aria-label="t('admin.odoo.hosts.portCloseOne', { host: row.host, port: port.port })" @click="closePort(row, port)">{{ t('admin.odoo.hosts.portClose') }}</UiButton>
                            </p>
                        </div>
                        <UiButton v-if="fromTheServer(row)" size="sm" :disabled="busy" @click="takeOver(row)">{{ t('admin.odoo.hosts.takeOver') }}</UiButton>
                        <UiButton v-else-if="row.live" size="sm" variant="danger-quiet" :disabled="busy" :aria-label="t('admin.odoo.hosts.revokeHost', { host: row.host })" @click="revoke(row)">{{ t('admin.odoo.hosts.revoke') }}</UiButton>
                    </li>
                </ul>

                <FoldedPart class="more" :label="t('admin.odoo.hosts.another')" :open="rows.length === 0 && fromEnvironment.length === 0">
                    <form class="add" @submit.prevent="authorize">
                        <UiField class="add__wide" :label="t('admin.odoo.hosts.host')" :hint="t('admin.odoo.hosts.hostHint')" for-id="odoo-host-name">
                            <UiInput id="odoo-host-name" v-model="form.host" dir="ltr" placeholder="example.odoo.com" autocomplete="off" />
                        </UiField>
                        <UiField :label="t('admin.odoo.hosts.port')" :hint="t('admin.odoo.hosts.portHint', { ports: openForAll })" for-id="odoo-host-port">
                            <UiInput id="odoo-host-port" v-model="form.port" dir="ltr" inputmode="numeric" numeric autocomplete="off" />
                        </UiField>
                        <UiField :label="t('admin.odoo.hosts.note')" for-id="odoo-host-note">
                            <UiInput id="odoo-host-note" v-model="form.note" :placeholder="t('admin.odoo.hosts.notePlaceholder')" autocomplete="off" />
                        </UiField>
                        <div class="add__wide"><UiButton type="submit" :loading="busy" :disabled="form.host.trim() === ''">{{ t('admin.odoo.hosts.authorize') }}</UiButton></div>
                    </form>
                </FoldedPart>

                <!--
                    The server's own list, with no controls, because nothing on this page can change it. An owner who wonders
                    why a host already works sees that it is set on the server.
                -->
                <FoldedPart v-if="fromEnvironment.length || openForAll" :label="t('admin.odoo.hosts.fromServer')">
                    <dl class="server">
                        <div v-if="fromEnvironment.length">
                            <dt>{{ t('admin.odoo.hosts.host') }}</dt>
                            <dd><bdi dir="ltr">{{ fromEnvironment.join(', ') }}</bdi><span data-code>{{ locale === 'ar' ? data?.meta?.from_environment_note_ar : data?.meta?.from_environment_note }}</span></dd>
                        </div>
                        <div v-if="openForAll">
                            <dt>{{ t('admin.odoo.hosts.portsForAll') }}</dt>
                            <dd><bdi dir="ltr">{{ openForAll }}</bdi><span data-code>{{ t('admin.odoo.hosts.portsForAllNote') }}</span></dd>
                        </div>
                    </dl>
                </FoldedPart>
            </SheetPart>
        </template>
        <AskOnce :asked="asked" @answer="answer" />
    </Sheet>
</template>

<style scoped>
.hosts { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.host { display: flex; align-items: start; justify-content: space-between; gap: var(--space-3) var(--space-5); }
.host__is { min-width: 0; }
.host p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.host .host__name { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.host--shut .host__name { font-weight: 400; color: var(--text-3); }
.host .host__standing { color: var(--warning-text); }
.host--shut .host__standing { color: var(--text-3); }
.host .host__port { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); }
.more { margin-block-start: var(--space-4); }
.add { display: grid; gap: var(--space-4); align-items: start; max-width: 46rem; padding-block-end: var(--space-3); }
@media (min-width: 640px) { .add { grid-template-columns: repeat(2, minmax(0, 1fr)); } .add__wide { grid-column: 1 / -1; } }
.server { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.server dt { color: var(--text-3); }
.server dd { margin: 0; overflow-wrap: anywhere; }
.server dd span { display: block; color: var(--text-3); }
</style>
