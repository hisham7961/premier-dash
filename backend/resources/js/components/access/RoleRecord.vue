<script setup>
/*
 * What one role lets people do: how many hold it, what of it is sensitive, and then the rest, one line for each part of
 * the platform. A part of which the role holds everything says so in one word instead of naming every permission.
 */
import { computed } from 'vue';
import FactList from '../legal/FactList.vue';
import RecordHead from '../layout/RecordHead.vue';
import UiButton from '../UiButton.vue';
import { formatList, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    role: { type: Object, required: true },
    /** The catalogue as the server sends it: `[{ group, permissions: [{ key, … }] }]`. */
    groups: { type: Array, required: true },
    nameOf: { type: Function, required: true },
    /** Under the table of roles it has the whole width: who holds it and what is sensitive stand beside the rest. */
    wide: { type: Boolean, default: false },
});
defineEmits(['edit', 'remove']);

const { t, tn, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });
/** The platform's own roles are described in English alone: an Arabic reader has the parts it opens, and not a sentence in another language. */
const isRead = computed(() => Boolean(props.role.description) && (locale.value !== 'ar' || !props.role.is_system || /[\u0600-\u06ff]/.test(props.role.description)));
const holds = ({ key }) => props.role.permissions.includes(key);
const listed = (items) => formatList(items.map(({ key }) => props.nameOf(key)), locale.value);

const sensitive = computed(() => props.groups.flatMap(({ permissions }) => permissions).filter((one) => one.sensitive && holds(one)));
const parts = computed(() => props.groups
    .map(({ group, permissions }) => ({ group, all: permissions, held: permissions.filter(holds) }))
    .filter(({ held }) => held.length > 0)
    .map(({ group, all, held }) => ({
        key: group,
        label: t(`permissions.group.${group}`, {}, group),
        value: listed(held),
        note: held.length === all.length ? t('admin.roles.wholePart') : t('admin.roles.heldOf', { held: n(held.length), total: n(all.length) }),
        sentence: true,
    })));
</script>

<template>
  <div class="role" :class="{ 'role--wide': wide }" role="group" :aria-label="nameOf(role.key, role)">
    <div class="role__who">
      <RecordHead :level="2" :kind="role.is_system ? t('admin.roles.system') : t('admin.roles.own')" :name="nameOf(role.key, role)" :under="role.key" :figure-label="t('admin.roles.members')">
        <template #figure><span class="num">{{ n(role.user_count) }}</span></template>
      </RecordHead>

      <p v-if="role.is_owner_role" class="role__quiet">{{ t('admin.roles.immutable') }}</p>
      <p v-else-if="isRead" class="role__quiet" dir="auto">{{ role.description }}</p>

      <section v-if="sensitive.length > 0" class="role__sensitive">
        <h3>{{ t('admin.roles.sensitive') }}</h3>
        <p>{{ listed(sensitive) }}</p>
      </section>

      <div v-if="!role.is_owner_role || !role.is_system" class="role__acts">
        <UiButton v-if="!role.is_owner_role" @click="$emit('edit')">{{ t('app.edit') }}</UiButton>
        <UiButton v-if="!role.is_system" variant="danger-quiet" @click="$emit('remove')">{{ t('app.delete') }}</UiButton>
      </div>
    </div>

    <!-- An owner is not held to a list, so an empty one is not read as nothing. -->
    <section v-if="role.is_owner_role" class="role__what">
      <h3>{{ t('permissions.ownerTitle') }}</h3>
      <p class="role__quiet">{{ t('permissions.ownerBody') }}</p>
    </section>
    <section v-else class="role__what">
      <h3>{{ tn('admin.roles.holds', role.permissions.length) }}</h3>
      <FactList :facts="parts" />
    </section>
  </div>
</template>

<style scoped>
.role, .role__who { display: grid; gap: var(--space-5); align-content: start; min-width: 0; }
.role--wide { grid-template-columns: minmax(0, 5fr) minmax(0, 8fr); gap: var(--frame-gap); align-items: start; }
.role--wide .role__what { min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
.role--wide .role__who > :not(:first-child) { margin-inline: var(--space-4); }
.role__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.role h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: 500; }
.role__sensitive p { margin: 0; line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.role__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
