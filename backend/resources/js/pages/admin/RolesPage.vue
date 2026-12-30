<script setup>
/*
 * Roles: what each one opens, and how many people that is.
 *
 * What leads is all of them at once, role against part of the platform, and it is the list as well: the head of a column names the role
 * and how many hold it, and the one that is pressed is read under it, first what is sensitive in it and then the rest by the parts of the
 * platform. Until one is pressed it is, of those that open something, the role most people hold. In a narrow window a table of ten columns has no room: there each role
 * is a row with a mark for every part, and opens in the place of the list.
 *
 * Removing a permission from a role signs out everyone holding it, so the change takes effect on the next request. The
 * form says what is given and what is taken away, and to how many people, beside its button and before it is pressed.
 */
import { computed, onMounted, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RoleRecord from '../../components/access/RoleRecord.vue';
import RoleStrip from '../../components/access/RoleStrip.vue';
import RoleMatrix from '../../components/access/RoleMatrix.vue';
import Tile from '../../components/layout/Tile.vue';
import RowLine from '../../components/layout/RowLine.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiModal from '../../components/UiModal.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { admin } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { linesOf } from '../../lib/refusals.js';

const ui = useUiStore();
const { t, tn, locale } = useI18n();
/** Which role is open beside the list stands in the address. */
const chosen = useInAddress('open');
const isNarrow = useNarrow();

const { data, state, load, blocked } = useResource(() => admin.roles());

const roles = computed(() => data.value?.data ?? []);
/** Of those that open something the one most people hold. */
const usual = computed(() => roles.value.filter((one) => one.permissions.length > 0).toSorted((a, b) => b.user_count - a.user_count)[0] ?? roles.value[0] ?? null);
const shown = computed(() => roles.value.find(({ id }) => String(id) === String(chosen.value)) ?? usual.value);
/* The catalogue arrives already grouped: [{ group, permissions: [{ key, name, ... }] }]. */
const groups = computed(() => data.value?.meta?.catalogue ?? []);

/* A flat key → meta map, for naming what a role holds. */
const catalogue = computed(() => {
    const out = {};
    groups.value.forEach((group) => {
        (group.permissions ?? []).forEach((permission) => {
            out[permission.key] = permission;
        });
    });
    return out;
});

/* What this reader may write into a role. What it holds already may stay, and may be taken away. */
const grantable = computed(() => new Set(data.value?.meta?.grantable ?? []));
const mayChoose = (key) => grantable.value.has(key) || (editing.value?.permissions.includes(key) ?? false);

const open = ref(false);
const editing = ref(null);
const busy = ref(false);
const errors = ref({});
const form = ref({ key: '', name: '', name_ar: '', description: '', permissions: [] });

/** The name of a permission, or of a role where one is given. */
const nameOf = (key, role = null) => {
    const known = role ?? catalogue.value[key];

    return (locale.value === 'ar' ? known?.name_ar : known?.name) ?? known?.name ?? key;
};
/** What it opens, for whoever has to decide whether a role gets it. */
const says = (item) => (locale.value === 'ar' ? item.description_ar : item.description) ?? item.description;

const removesPermission = computed(
    () => editing.value && editing.value.permissions.some((key) => !form.value.permissions.includes(key)),
);

const list = (keys) => formatList(keys.map((key) => nameOf(key)), locale.value);
/** What saving comes to, beside the button: what is given, what is taken away, and that taking away signs people out. */
const effect = computed(() => {
    const held = editing.value?.permissions ?? [];
    const given = form.value.permissions.filter((key) => !held.includes(key));
    const taken = held.filter((key) => !form.value.permissions.includes(key));

    return [
        given.length > 0 ? t('admin.roles.gives', { names: list(given) }) : null,
        taken.length > 0 ? t('admin.roles.takes', { names: list(taken) }) : null,
        removesPermission.value ? t('admin.roles.revokeWarning') : null,
    ].filter(Boolean);
});
const chosenOf = (items) => t('admin.roles.heldOf', {
    held: formatNumber(items.filter(({ key }) => form.value.permissions.includes(key)).length, { locale: locale.value }),
    total: formatNumber(items.length, { locale: locale.value }),
});

function startCreate() {
    editing.value = null;
    errors.value = {};
    form.value = { key: '', name: '', name_ar: '', description: '', permissions: [] };
    open.value = true;
}

function startEdit(role) {
    editing.value = role;
    errors.value = {};
    form.value = {
        key: role.key,
        name: role.name,
        name_ar: role.name_ar,
        description: role.description ?? '',
        permissions: [...role.permissions],
    };
    open.value = true;
}

function togglePermission(key) {
    form.value.permissions = form.value.permissions.includes(key)
        ? form.value.permissions.filter((p) => p !== key)
        : [...form.value.permissions, key];
}

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (editing.value) {
            await admin.updateRole(editing.value.id, {
                name: form.value.name,
                name_ar: form.value.name_ar,
                description: form.value.description || null,
                permissions: form.value.permissions,
            });
        } else {
            await admin.createRole(form.value);
        }
        open.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        errors.value = linesOf(cause);
    } finally {
        busy.value = false;
    }
}

const { busy: removingNow, refusals, run, forget } = useAct();
const removing = ref(null);

function askToRemove(role) {
    forget();
    removing.value = role;
}

async function remove() {
    if (!await run(() => admin.removeRole(removing.value.id))) return;
    removing.value = null;
    await load();
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.roles.title')">
            <template #actions><UiButton size="sm" icon="plus" @click="startCreate">{{ t('admin.roles.create') }}</UiButton></template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <PageComing v-else-if="!data" :state="state" form="whole" @retry="load" />
        <StateBlock v-else-if="roles.length === 0" state="empty" page :retryable="false" />

        <template v-else-if="isNarrow">
            <p v-if="!chosen" class="keys"><span class="key"><i class="key__whole" />{{ t('admin.roles.wholePart') }}</span><span class="key"><i class="key__some" />{{ t('admin.roles.somePart') }}</span><span class="key"><i class="key__grave" />{{ t('admin.roles.sensitive') }}</span></p>
            <ListAndReading v-model:chosen="chosen" :items="roles" :label="t('admin.roles.title')" :name-of="(one) => nameOf(one.key, one)">
                <template #item="{ item }">
                    <RowLine :name="nameOf(item.key, item)" :figure-label="t('admin.roles.members')">
                        <span class="people">{{ tn('admin.roles.people', item.user_count) }}</span>
                    </RowLine>
                    <RoleStrip :role="item" :groups="groups" />
                </template>
                <template #reading="{ item }">
                    <RoleRecord :role="item" :groups="groups" :name-of="nameOf" @edit="startEdit(item)" @remove="askToRemove(item)" />
                </template>
            </ListAndReading>
        </template>

        <template v-else>
            <Tile rank="lead" :title="t('admin.roles.matrix')" :wide="12">
                <template #acts><span class="key"><i class="key__whole" />{{ t('admin.roles.wholePart') }}</span><span class="key"><i class="key__some" />{{ t('admin.roles.somePart') }}</span><span class="key"><i class="key__grave" />{{ t('admin.roles.sensitive') }}</span></template>
                <RoleMatrix :chosen="String(shown.id)" :roles="roles" :groups="groups" :name-of="nameOf" :caption="t('admin.roles.matrix')" @update:chosen="chosen = $event" />
            </Tile>
            <RoleRecord :role="shown" :groups="groups" :name-of="nameOf" wide @edit="startEdit(shown)" @remove="askToRemove(shown)" />
        </template>

        <UiModal :open="open" :title="editing ? `${t('app.edit')}: ${nameOf(editing.key, editing)}` : t('admin.roles.create')" size="lg" @close="open = false">
            <form id="role-form" class="form" @submit.prevent="submit">
                <div class="form__row">
                    <UiField :label="t('admin.roles.name') + ' (AR)'" :error="errors.name_ar" required>
                        <UiInput v-model="form.name_ar" />
                    </UiField>
                    <UiField :label="t('admin.roles.name') + ' (EN)'" :error="errors.name" required>
                        <UiInput v-model="form.name" />
                    </UiField>
                    <UiField v-if="!editing" :label="t('admin.roles.key')" :error="errors.key" :hint="t('admin.roles.keyHint')" required>
                        <UiInput v-model="form.key" placeholder="finance_manager" />
                    </UiField>
                </div>

                <div>
                    <h3 class="form__title">{{ t('admin.roles.permissions') }}</h3>
                    <p v-if="errors.permissions" class="error" role="alert">{{ errors.permissions }}</p>
                    <div class="form__groups">
                    <FoldedPart v-for="group in groups" :key="group.group" :label="t(`permissions.group.${group.group}`, {}, group.group)" :says="chosenOf(group.permissions)">
                        <ul class="perms">
                            <li v-for="item in group.permissions" :key="item.key">
                                <UiSwitch
                                    :model-value="form.permissions.includes(item.key)"
                                    :label="nameOf(item.key)"
                                    :disabled="!mayChoose(item.key)"
                                    @update:model-value="togglePermission(item.key)"
                                />
                                <p v-if="says(item)" class="perms__what" dir="auto">{{ says(item) }}</p>
                                <p v-if="item.sensitive" class="perms__what perms__what--strong">{{ t('admin.roles.sensitive') }}</p>
                                <p v-if="item.by_an_owner_only && !grantable.has(item.key)" class="perms__what perms__what--strong">{{ t('permissions.byAnOwner') }}</p>
                            </li>
                        </ul>
                    </FoldedPart>
                    </div>
                </div>

                <p v-if="errors._" class="error" role="alert">{{ errors._ }}</p>
            </form>

            <template #footer="{ goAway }">
                <div v-if="effect.length > 0" class="effect" role="status"><p v-for="line in effect" :key="line">{{ line }}</p></div>
                <UiButton variant="ghost" @click="goAway">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" type="submit" form="role-form" :loading="busy" @click.prevent="submit">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <ActDialog
            :open="removing !== null"
            size="sm"
            danger
            :title="`${t('app.delete')}: ${removing ? nameOf(removing.key, removing) : ''}`"
            :body="t('admin.roles.removeBody')"
            :action="t('app.delete')"
            :busy="removingNow"
            :refusals="refusals"
            @close="removing = null"
            @done="remove"
        />
    </PageBody>
</template>

<style scoped>
/* A table of ten roles has no room here, and its key stands over the rows. */
.keys { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding-inline: var(--space-3); }
.people { font-size: var(--type-1); color: var(--text-2); }
.key { display: inline-flex; align-items: center; gap: var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.key + .key:not(.keys *) { margin-inline-start: var(--space-3); }
.key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.key .key__some { box-sizing: border-box; border: 3px solid color-mix(in srgb, currentColor 24%, transparent); border-block-start-color: var(--teal-hue); border-inline-start-color: var(--teal-hue); background: none; }
.key .key__grave { background: var(--coral-hue); }
.form { display: grid; gap: var(--space-5); }
.form__row { display: grid; gap: var(--space-4); align-items: start; }
@media (min-width: 640px) { .form__row { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); } }
.form__title { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; }
/* Two beside each other, and the one that is open has the whole width. */
.form__groups { display: grid; grid-auto-flow: dense; align-items: start; }
@media (min-width: 640px) { .form__groups { grid-template-columns: repeat(2, minmax(0, 1fr)); } .form__groups > [open] { grid-column: 1 / -1; } }
.perms { display: grid; gap: var(--space-4) var(--space-5); margin: 0; padding: 0 0 var(--space-4); list-style: none; }
@media (min-width: 640px) { .perms { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.perms__what { margin: var(--space-1) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.perms__what--strong { color: var(--text-2); }
.effect { flex: 1 1 100%; display: grid; gap: var(--space-1); max-block-size: 8rem; overflow-y: auto; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.effect p { margin: 0; }
.error { margin: 0; color: var(--critical); }
</style>
