<script setup>
/*
 * Users: who gets in, and with what.
 *
 * Everybody leads, heaped by what they may do, and a heap that is pressed is the list below. Beside it stand by name those somebody has
 * to do something about: who is locked out, or who has no company to read. The rows say who somebody is and what they sign in with, and
 * the role only where it is not what nearly all of them have; the account itself opens beside them with everything it says and every act
 * (`PersonRecord`), so that forty rows do not carry five words of acts each.
 *
 * The owner creates every account on this screen and hands it to the person: there is no public registration and no
 * invitation by e-mail. What follows from that:
 *
 * - The form asks for the password that will be handed over, and the server's rules for it are permissive
 *   (`meta.password_policy`).
 * - An e-mail address is optional. A username is a sign-in identifier in its own right, so the list shows what the person
 *   types and the form asks for at least one of the two.
 * - The forced change at first sign-in is a switch, and it is off. Turning it on hands the account to the colleague and
 *   takes it away from the owner in the same breath, which is right for a password dictated over the telephone and wrong
 *   for the ordinary handover.
 * - A second factor is not required of anybody, so it is a statement about the account and not a step it has not finished.
 * - "Set a password" exists, because an account with no address has no reset link.
 *
 * The owner's account is protected by the server; what is not offered for it here would be refused there.
 */
import { computed, nextTick, onMounted, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import CopyButton from '../../components/CopyButton.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import InSheet from '../../components/access/InSheet.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import PersonRecord from '../../components/access/PersonRecord.vue';
import UiIcon from '../../components/UiIcon.vue';
import { theUsual } from '../../lib/sameForAll.js';
import Gripping from '../../components/layout/Gripping.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import Sheet from '../../components/layout/Sheet.vue';
import RowLine from '../../components/layout/RowLine.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import Tile from '../../components/layout/Tile.vue';
import PeopleByRole from '../../components/access/PeopleByRole.vue';
import UiInput from '../../components/UiInput.vue';
import UiModal from '../../components/UiModal.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { admin } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { asWritten, inOneLine } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { glide } from '../../lib/motion.js';
import { linesOf } from '../../lib/refusals.js';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.users({ include_deactivated: 1 }));

const people = computed(() => data.value?.data ?? []);

/* ── Which of them ──────────────────────────────────────────────────────────────────────── */

/** Which row is open, which narrowing is on and what is searched for stand in the address. */
const open = useInAddress('open');
const lens = useInAddress('show');
const words = useInAddress('q');
const role = useInAddress('role');

const isLocked = ({ locked_until: until }) => Boolean(until) && new Date(until) > new Date();
/** Every account is in hand, so each of these is counted and none of them guessed. */
const LENSES = {
    all: () => true,
    never: (one) => !one.last_login_at && !one.is_deactivated,
    given: (one) => Boolean(one.password_given_by) && !one.is_deactivated,
    nowhere: (one) => !one.is_deactivated && !one.implicit_companies && one.companies.length === 0 && !(one.other_companies > 0),
    outside: (one) => one.from_outside === true && !one.is_deactivated,
    paused: (one) => !one.is_active && !one.is_deactivated,
    removed: (one) => one.is_deactivated,
};
const lenses = computed(() => Object.entries(LENSES)
    .map(([key, holds]) => ({ value: key, label: t(`admin.users.lenses.${key}`), held: people.value.filter(holds).length }))
    .filter(({ value, held }) => value === 'all' || held > 0 || value === lens.value)
    .concat(locked.value.length > 0 ? [{ value: 'locked', label: t('admin.users.locked'), held: locked.value.length }] : [])
    .map((one) => ({ ...one, label: one.value === 'all' ? one.label : `${one.label} ${formatNumber(one.held, { locale: locale.value })}` })));
const locked = computed(() => people.value.filter(isLocked));

/** The one narrowing that wants somebody most, and the first of them by name: who is locked out, then who has no company to read, then who comes from outside. */
const wanting = computed(() => {
    const of = (key) => people.value.filter(LENSES[key]).length;
    if (locked.value.length > 0) return { lens: 'locked', label: t('admin.users.locked'), held: locked.value.length, hue: 'lime' };
    if (of('nowhere') > 0) return { lens: 'nowhere', label: t('admin.users.lenses.nowhere'), held: of('nowhere'), hue: 'lime' };
    if (of('outside') > 0) return { lens: 'outside', label: t('admin.users.lenses.outside'), held: of('outside'), hue: 'sky' };

    return { lens: null, label: t('admin.users.lenses.all'), held: people.value.length, hue: 'teal' };
});
const wanted = computed(() => people.value.filter((one) => (wanting.value.lens === 'locked' ? isLocked(one) : LENSES[wanting.value.lens ?? 'all'](one))).slice(0, 4));
const list = ref(null);

async function show(which, person = null) {
    lens.value = which;
    role.value = null;
    words.value = null;
    if (person) open.value = person.id;
    await nextTick();
    list.value?.$el?.scrollIntoView?.({ block: 'start', behavior: glide() });
}

const roleOf = (one) => (locale.value === 'ar' ? one.role?.name_ar : one.role?.name) ?? null;
const matches = (one) => {
    const term = (words.value ?? '').toLowerCase();

    return term === '' || [one.name, one.username, one.email].some((said) => said?.toLowerCase().includes(term));
};
const rows = computed(() => people.value.filter((one) => (lens.value === 'locked' ? isLocked(one) : (LENSES[lens.value] ?? LENSES.all)(one)) && (!role.value || roleOf(one) === role.value) && matches(one)));
const usualRole = computed(() => theUsual(rows.value.map(roleOf)));

/** What is not ordinary about an account, in one word. One that is simply open says nothing. */
function standingOf(one) {
    if (one.is_deactivated) return { tone: 'neutral', label: t('admin.users.removed') };
    // Two things keep somebody out who was closed before they were locked, and letting the lock run out opens nothing for them.
    if (isLocked(one)) return { tone: 'danger', label: one.is_active ? t('admin.users.lockedOne') : inOneLine([t('admin.users.lockedOne'), t('admin.users.paused')], locale.value) };
    if (!one.is_active) return { tone: 'warning', label: t('admin.users.paused') };

    return null;
}
const roles = computed(() => data.value?.meta?.roles ?? []);
const companies = computed(() => data.value?.meta?.companies ?? []);

/*
 * The server's own password rules, so the form can state the minimum rather than let the owner
 * discover it by being refused. The fallback of 4 is the shipped default and is only ever read
 * on the first render, before the list has loaded.
 */
const passwordMinimum = computed(() => Number(data.value?.meta?.password_policy?.min_length ?? 4));
const twoFactorRequired = computed(() => Boolean(data.value?.meta?.two_factor_required_for_admin));

/* ── The form ───────────────────────────────────────────────────────────────────────────── */

const writing = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const created = ref(false);

// A separate, smaller dialogue: resetting a password is not editing an account, and putting the
// field in the edit form would invite an owner to re-type a password they only meant to leave
// alone.
const passwordFor = ref(null);
const newPassword = ref('');
const passwordMustChange = ref(false);

const form = ref({
    name: '',
    username: '',
    email: '',
    password: '',
    must_change_password: false,
    role_id: '',
    company_ids: [],
});

const roleOptions = computed(() =>
    roles.value.map((role) => ({ value: role.id, label: locale.value === 'ar' ? role.name_ar : role.name })),
);

// What somebody has besides is said on the form that cannot show it, because saving leaves it as it is.
const companyHint = computed(() => {
    const others = editing.value?.other_companies ?? 0;

    return others > 0
        ? tn('admin.users.keepsOtherCompanies', others)
        : form.value.company_ids.length > 0 ? null : t('admin.users.noCompanyHint');
});

/** What saving comes to, said beside the button: what they may do, and for which companies. */
const effect = computed(() => {
    const { name, role_id: role, company_ids: ids } = form.value;
    const called = roleOptions.value.find(({ value }) => String(value) === String(role))?.label;
    if (!name.trim() || !called) return null;
    const held = companies.value.filter(({ id }) => ids.includes(id)).map((one) => asWritten(one.display_name_override || one.name));

    return t(held.length > 0 ? 'admin.users.effect' : 'admin.users.effectNowhere', { name: asWritten(name.trim()), role: called, companies: formatList(held, locale.value) });
});

function startCreate() {
    editing.value = null;
    errors.value = {};
    created.value = false;
    form.value = {
        name: '',
        username: '',
        email: '',
        password: '',
        must_change_password: false,
        // Chosen by hand: the first of the roles is the one that may do everything.
        role_id: '',
        company_ids: companies.value.map((c) => c.id),
    };
    writing.value = true;
}

function startEdit(user) {
    editing.value = user;
    errors.value = {};
    created.value = false;
    form.value = {
        name: user.name,
        username: user.username ?? '',
        email: user.email ?? '',
        // Not editable from the edit form: see `passwordFor` above.
        password: '',
        must_change_password: false,
        role_id: user.role?.id ?? '',
        company_ids: user.companies.map((c) => c.id),
    };
    writing.value = true;
}

function toggleCompany(id) {
    form.value.company_ids = form.value.company_ids.includes(id)
        ? form.value.company_ids.filter((c) => c !== id)
        : [...form.value.company_ids, id];
}

/*
 * Both identifiers are sent as null rather than as an empty string when the owner has left
 * them blank.
 *
 * The server reads a blank as "not given", but an empty string would meet the `email` rule
 * before it ever reached that leniency, so an account created with a username and no address
 * would be refused for an address nobody asked for. Sending null is what makes optional mean
 * optional.
 */
function payload() {
    const body = {
        name: form.value.name,
        username: form.value.username.trim() === '' ? null : form.value.username.trim(),
        email: form.value.email.trim() === '' ? null : form.value.email.trim(),
        role_id: form.value.role_id,
        company_ids: form.value.company_ids,
    };

    if (!editing.value) {
        body.password = form.value.password;
        body.must_change_password = form.value.must_change_password;
    }

    return body;
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await admin.updateUser(editing.value.id, payload());
            writing.value = false;
            ui.toast(t('app.saved'), 'success');
        } else {
            await admin.createUser(payload());
            created.value = true;
        }
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
    } finally {
        busy.value = false;
    }
}

function startSetPassword(user) {
    passwordFor.value = user;
    newPassword.value = '';
    passwordMustChange.value = false;
    errors.value = {};
}

async function submitPassword() {
    busy.value = true;
    errors.value = {};
    try {
        await admin.setUserPassword(passwordFor.value.id, {
            password: newPassword.value,
            must_change_password: passwordMustChange.value,
        });
        passwordFor.value = null;
        // Not the password itself in the toast: the owner typed it and knows it, and a toast
        // lives on screen long enough for somebody standing behind them to read.
        ui.toast(t('admin.users.passwordSet'), 'success');
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
    } finally {
        busy.value = false;
    }
}

async function setActive(user, isActive) {
    try {
        await admin.updateUser(user.id, { is_active: isActive });
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/* Taking an account away is asked about, with what follows from it. It can be brought back, and then with another password. */
const { busy: removingNow, refusals, run, forget } = useAct();
const removing = ref(null);

function askToRemove(user) {
    forget();
    removing.value = user;
}

async function remove() {
    if (!await run(() => admin.removeUser(removing.value.id))) return;
    removing.value = null;
    await load();
}

/** An account that came back, and the password it came back with, which the server says this once. */
const restored = ref(null);

async function restore(user) {
    try {
        const { meta } = await admin.restoreUser(user.id);
        restored.value = { name: user.name, password: meta.temporary_password };
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/** Whoever lost the phone their second factor is on is let back in by somebody else, and nobody does it for themselves. */
const mayRecover = (row) => auth.can('admin.recover_accounts') && row.two_factor_enabled && !row.is_deactivated && row.id !== auth.user?.id;

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.users.title')">
            <template #actions><UiButton size="sm" icon="plus" @click="startCreate">{{ t('admin.users.invite') }}</UiButton></template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <PageComing v-else-if="!data" state="loading" :wide="8" :rows="[190, 110]" />

        <Gripping v-if="people.length > 0" form="step" :wide="8" :rows="[300]">
            <template #lead="{ grips }">
                <Tile rank="lead" :title="t('admin.users.byRole')" :wide="12" :grips="grips"><PeopleByRole :people="people.filter((one) => !one.is_deactivated)" :role-of="roleOf" :stands="(one) => (isLocked(one) ? 'locked' : one.is_active ? 'open' : 'closed')" :chosen="role" @choose="role = $event" /></Tile>
            </template>
            <template #beside="{ grips }">
                <Tile :hue="wanting.hue" :title="wanting.label" :wide="12" :grips="grips">
                    <p class="wants"><bdi>{{ formatNumber(wanting.held, { locale }) }}</bdi></p>
                    <ul class="wanted" :aria-label="wanting.label">
                        <li v-for="one in wanted" :key="one.id"><button type="button" class="wanted__one" @click="show(wanting.lens, one)"><bdi>{{ one.name }}</bdi><UiIcon name="chevron" class="wanted__mark" :size="16" /></button></li>
                    </ul>
                    <UiButton v-if="wanting.held > wanted.length" class="at-foot" variant="primary" @click="show(wanting.lens)">{{ t('admin.users.showThem') }}</UiButton>
                </Tile>
            </template>
        </Gripping>

        <Sheet v-if="data && !blocked" ref="list" :title="t('admin.users.title')">
            <template #acts><SegmentedTabs :model-value="lens ?? 'all'" :options="lenses" :aria-label="t('admin.users.title')" @update:model-value="lens = $event === 'all' ? null : $event" /></template>

            <InSheet>
            <ListAndReading v-model:chosen="open" :items="rows" :most="12" :label="t('admin.users.title')" :name-of="(one) => one.name">
                <template #bar><FilterBar><SearchField id="users-search" :model-value="words ?? ''" :label="t('app.search')" @update:model-value="words = $event || null" /></FilterBar></template>
                <template #nothing>
                    <StateBlock state="empty" :body="t('admin.users.nobody')" :retryable="false">
                        <UiButton size="sm" @click="lens = null; words = null; role = null">{{ t('app.letAllIn') }}</UiButton>
                    </StateBlock>
                </template>
                <template #item="{ item }">
                    <RowLine :name="item.name" :mark="item.sign_in_identifier" :standing="[standingOf(item)?.label ?? (item.from_outside ? t('admin.users.fromOutside') : null)]">
                        <span class="role" :class="{ 'sr-only': roleOf(item) === usualRole }">{{ roleOf(item) }}</span>
                    </RowLine>
                </template>
                <template v-if="usualRole && !role" #foot><p class="quiet">{{ t('admin.users.usualRole', { role: usualRole }) }}</p></template>
                <template #reading="{ item }">
                    <PersonRecord
                        :person="item"
                        :standing="standingOf(item)"
                        :may-recover="mayRecover(item)"
                        @edit="startEdit(item)"
                        @pause="setActive(item, !item.is_active)"
                        @password="startSetPassword(item)"
                        @remove="askToRemove(item)"
                        @restore="restore(item)"
                    />
                </template>
            </ListAndReading>
            </InSheet>
        </Sheet>

        <UiModal
            :open="writing"
            :title="editing ? `${t('app.edit')}: ${editing.name}` : t('admin.users.invite')"
            @close="writing = false"
        >
            <div v-if="created" class="form">
                <AlertBanner
                    tone="info"
                    :title="t('admin.users.created')"
                    :body="`${t('admin.users.createdHint')} ${t('admin.users.notSecondYet')}`"
                />
            </div>

            <form v-else id="user-form" class="form" @submit.prevent="submit">
                <UiField :label="t('admin.users.name')" :error="errors.name" required>
                    <UiInput v-model="form.name" />
                </UiField>

                <!-- What they may do and where, before how they sign in: that is what the account is made for. -->
                <UiField :label="t('admin.users.role')" :error="errors.role_id" required>
                    <UiSelect v-model="form.role_id" :options="roleOptions" :placeholder="editing ? null : t('admin.users.chooseRole')" />
                </UiField>

                <UiField :label="t('admin.users.companies')" :error="errors.company_ids" :hint="companyHint">
                    <div class="companies">
                        <UiSwitch
                            v-for="company in companies"
                            :key="company.id"
                            :model-value="form.company_ids.includes(company.id)"
                            :label="company.display_name_override || company.name"
                            @update:model-value="toggleCompany(company.id)"
                        />
                    </div>
                </UiField>

                <fieldset class="signin">
                    <legend>{{ t('admin.users.signsIn') }}</legend>
                    <p class="quiet">{{ t('admin.users.identifierHint') }}</p>
                    <div class="signin__two">
                        <UiField :label="t('admin.users.username')" :error="errors.username" :hint="t('admin.users.usernameHint')">
                            <!-- Not `type="email"`: a browser refuses to send a username with no @ in it. -->
                            <UiInput v-model="form.username" type="text" autocomplete="off" />
                        </UiField>
                        <UiField :label="t('admin.users.emailOptional')" :error="errors.email">
                            <UiInput v-model="form.email" type="email" autocomplete="off" />
                        </UiField>
                    </div>
                    <UiField
                        v-if="!editing"
                        :label="t('admin.users.password')"
                        :error="errors.password"
                        :hint="`${t('admin.users.passwordHint')} ${t('admin.users.passwordMin', { n: passwordMinimum })}`"
                        required
                    >
                        <UiInput v-model="form.password" type="password" autocomplete="new-password" />
                    </UiField>
                </fieldset>

                <!-- Off for nearly everybody, so it is folded and says that it is off. -->
                <FoldedPart v-if="!editing" :label="`${t('admin.users.mustChange')}: ${t(form.must_change_password ? 'app.yes' : 'app.no')}`">
                    <UiSwitch v-model="form.must_change_password" :label="t('admin.users.mustChange')" />
                    <p class="quiet">{{ t('admin.users.mustChangeHint') }}</p>
                </FoldedPart>

                <p class="quiet">{{ twoFactorRequired ? t('admin.users.twoFactorRequired') : t('admin.users.twoFactorOptional') }}</p>
                <p v-if="errors._" class="error" role="alert">{{ errors._ }}</p>
            </form>

            <template #footer="{ goAway }">
                <UiButton v-if="created" variant="primary" @click="writing = false">{{ t('app.close') }}</UiButton>
                <template v-else>
                    <p v-if="effect" class="effect" role="status">{{ effect }}</p>
                    <UiButton variant="ghost" @click="goAway">{{ t('app.cancel') }}</UiButton>
                    <UiButton variant="primary" type="submit" form="user-form" :loading="busy" @click.prevent="submit">{{ t('app.save') }}</UiButton>
                </template>
            </template>
        </UiModal>

        <UiModal
            :open="Boolean(passwordFor)"
            size="sm"
            :title="t('admin.users.setPasswordTitle', { name: passwordFor?.name ?? '' })"
            @close="passwordFor = null"
        >
            <form id="password-form" class="form" @submit.prevent="submitPassword">
                <!-- What follows is read before anything is typed: every session of the account ends. -->
                <p class="follows">{{ t('admin.users.setPasswordHint') }}</p>
                <p v-if="passwordFor?.id !== auth.user?.id" class="quiet">{{ t('admin.users.notSecondYet') }}</p>

                <UiField :label="t('admin.users.password')" :error="errors.password" :hint="t('admin.users.passwordMin', { n: passwordMinimum })" required>
                    <UiInput v-model="newPassword" type="password" autocomplete="new-password" />
                </UiField>

                <div>
                    <UiSwitch v-model="passwordMustChange" :label="t('admin.users.mustChange')" />
                    <p class="quiet">{{ t('admin.users.mustChangeHint') }}</p>
                </div>

                <p v-if="errors._" class="error" role="alert">{{ errors._ }}</p>
            </form>

            <template #footer="{ goAway }">
                <UiButton variant="ghost" @click="goAway">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" type="submit" form="password-form" :loading="busy" @click.prevent="submitPassword">{{ t('admin.users.setPassword') }}</UiButton>
            </template>
        </UiModal>

        <ActDialog
            :open="removing !== null"
            size="sm"
            danger
            :title="`${t('admin.users.remove')}: ${removing?.name ?? ''}`"
            :body="t('admin.users.removeBody')"
            :action="t('admin.users.remove')"
            :busy="removingNow"
            :refusals="refusals"
            @close="removing = null"
            @done="remove"
        />

        <UiModal
            :open="Boolean(restored)"
            :title="t('admin.users.restoredTitle', { name: asWritten(restored?.name) })"
            @close="restored = null"
        >
            <div v-if="restored" class="form">
                <UiField :label="t('admin.users.oneTimePassword')" for-id="one-time-password" :hint="t('admin.users.oneTimePasswordHint')">
                    <div class="once">
                        <output id="one-time-password" class="once__password mono" dir="ltr">{{ restored.password }}</output>
                        <CopyButton :text="restored.password" :label="t('admin.users.copyPassword')" :copied="t('app.copied')" />
                    </div>
                </UiField>
            </div>

            <template #footer>
                <UiButton variant="primary" @click="restored = null">{{ t('app.close') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.wants { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.wanted { display: grid; gap: var(--space-1); margin: var(--space-2) 0 var(--space-4); padding: 0; list-style: none; }
.wanted__one { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); inline-size: 100%; min-block-size: 36px; padding: 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--on) 8%, transparent); color: inherit; font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); text-align: start; cursor: pointer; }
.wanted__one:hover { background: color-mix(in srgb, var(--on) 16%, transparent); }
.wanted__one bdi { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
html[dir='rtl'] .wanted__mark { transform: scaleX(-1); }
.role { font-size: var(--type-1); color: var(--text-2); }
.form { display: grid; gap: var(--space-5); }
.companies { display: grid; gap: var(--space-1); }
.signin { display: grid; gap: var(--space-4); min-width: 0; margin: 0; padding: 0; border: 0; }
.signin legend { padding: 0; font-weight: 500; }
.signin__two { display: grid; gap: var(--space-4); align-items: start; }
@media (min-width: 640px) { .signin__two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.follows { margin: 0; color: var(--text-2); }
.effect { flex: 1 1 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.error { margin: 0; color: var(--critical); }
.once { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; }
.once__password {
    padding: var(--space-2) var(--space-3);
    border-radius: var(--corner-inner);
    background: var(--up);
    font-size: var(--type-2);
    user-select: all;
    overflow-wrap: anywhere;
}
</style>
