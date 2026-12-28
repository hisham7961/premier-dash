<script setup>
/*
 * One person as the register of users opens them: who they are, what they get into with it, since when, and the acts.
 *
 * The acts were five words on every row of a list of forty. Here they stand with the person they are done to. The way to
 * what the person may do, permission by permission, is one of them.
 */
import { computed } from 'vue';
import FactList from '../legal/FactList.vue';
import RecordHead from '../layout/RecordHead.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { companiesHeld } from '../../lib/companiesHeld.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    person: { type: Object, required: true },
    /** What is not ordinary about the account: `{ label, tone }`, or null. */
    standing: { type: Object, default: null },
    /** Whether the reader may let them back in. */
    mayRecover: { type: Boolean, default: false },
});
defineEmits(['edit', 'pause', 'password', 'remove', 'restore']);

const { t, tn, locale } = useI18n();
const openable = useOpenable();
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);

const role = computed(() => (locale.value === 'ar' ? props.person.role?.name_ar : props.person.role?.name) ?? null);
const rights = computed(() => openable({ path: '/admin/permissions', query: { person: props.person.id } }));

/** The owner's reach is every company and no list anybody granted, so it is named and not counted out. */
const reach = computed(() => (props.person.implicit_companies ? t('admin.users.allCompanies') : companiesHeld(props.person, tn, locale.value) || t('admin.users.noCompany')));

const facts = computed(() => {
    const { person } = props;
    const made = person.made_by ? t('admin.users.madeBy', { name: asWritten(person.made_by) }) : null;

    return [
        { key: 'companies', label: t('admin.users.companies'), value: reach.value, note: person.implicit_companies ? t('admin.users.allCompaniesHint') : null },
        { key: 'signin', label: t('admin.users.signInName'), value: person.sign_in_identifier, mono: true },
        // The address only where it is not the line above: somebody with both signs in with the username.
        { key: 'email', label: t('admin.users.email'), value: person.email !== person.sign_in_identifier ? person.email : null },
        { key: 'second', label: t('admin.users.twoFactor'), value: t(person.two_factor_enabled ? 'settings.twoFactorOn' : 'settings.twoFactorOff'), sentence: true },
        // Whoever gave somebody their password is no second person beside them until they have chosen another.
        { key: 'password', label: t('admin.users.password'), value: person.password_given_by ? t('admin.users.passwordGivenBy', { name: asWritten(person.password_given_by) }) : null, sentence: true },
        { key: 'last', label: t('admin.users.lastLogin'), value: at(person.last_login_at) ?? t('admin.users.never'), sentence: true },
        { key: 'since', label: t('admin.users.since'), value: at(person.created_at) ?? made, note: person.created_at ? made : null, sentence: true },
    ];
});
</script>

<template>
  <div class="person">
    <RecordHead :level="2" :kind="role" :name="person.name">
      <template v-if="standing" #standing><StatusChip :tone="standing.tone" :label="standing.label" /></template>
    </RecordHead>

    <FactList :facts="facts" />

    <p v-if="person.is_owner" class="person__quiet">{{ t('admin.users.ownerProtected') }}</p>

    <div class="person__acts">
      <UiButton v-if="person.is_deactivated && !person.is_owner" variant="primary" @click="$emit('restore')">{{ t('admin.users.restore') }}</UiButton>
      <template v-else>
        <UiButton v-if="!person.is_owner" @click="$emit('edit')">{{ t('app.edit') }}</UiButton>
        <!-- The owner sets their own here too. The server refuses it to anybody else. -->
        <UiButton @click="$emit('password')">{{ t('admin.users.setPassword') }}</UiButton>
        <router-link v-if="mayRecover" class="person__way" :to="{ path: '/admin/recoveries', query: { person: person.id } }">{{ t('admin.users.recover') }}</router-link>
        <router-link v-if="rights" class="person__way" :to="rights">{{ t('admin.users.rights') }}</router-link>
      </template>
    </div>

    <!-- What closes the account stands apart from what changes it. -->
    <div v-if="!person.is_owner && !person.is_deactivated" class="person__ends">
      <UiButton size="sm" variant="ghost" @click="$emit('pause')">{{ person.is_active ? t('admin.users.deactivate') : t('admin.users.activate') }}</UiButton>
      <UiButton size="sm" variant="danger-quiet" @click="$emit('remove')">{{ t('admin.users.remove') }}</UiButton>
    </div>
  </div>
</template>

<style scoped>
.person { display: grid; gap: var(--space-5); }
.person__quiet { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.person__acts, .person__ends { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.person__ends { margin-inline-start: calc(-1 * var(--space-3)); }
.person__way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
