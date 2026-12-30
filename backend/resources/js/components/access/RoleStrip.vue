<script setup>
/*
 * One role on a line of its own: a mark for each part of the platform in the order the parts always have. Full where it opens the
 * whole part, a ring as far as it goes where it opens some of it, a point where it opens nothing, and a coral bead over what is
 * sensitive. For a narrow window, where the table of roles against parts has no room (`RoleMatrix`).
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    role: { type: Object, required: true },
    /** The catalogue as the server sends it: `[{ group, permissions: [{ key, sensitive, … }] }]`. */
    groups: { type: Array, required: true },
});
const { t, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });

const parts = computed(() => props.groups.map(({ group, permissions }) => {
    // An owner is not held to a list, so an empty one is not read as nothing.
    const held = props.role.is_owner_role ? permissions : permissions.filter(({ key }) => props.role.permissions.includes(key));

    return { group, held: held.length, of: permissions.length, grave: held.some((one) => one.sensitive) };
}));
const total = (key) => parts.value.reduce((sum, one) => sum + one[key], 0);
</script>

<template>
  <span class="strip">
    <span class="sr-only">{{ t('admin.roles.heldOf', { held: n(total('held')), total: n(total('of')) }) }}</span>
    <i v-for="one in parts" :key="one.group" aria-hidden="true" :class="{ 'is-whole': one.held === one.of, 'is-none': one.held === 0, 'is-grave': one.grave }" :style="{ '--part': `${(one.held / Math.max(1, one.of)) * 100}%` }" />
  </span>
</template>

<style scoped>
.strip { display: grid; grid-auto-columns: minmax(0, 1fr); grid-auto-flow: column; align-items: center; justify-items: center; padding-block: var(--space-2) var(--space-1); }
.strip i { position: relative; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); background: conic-gradient(var(--teal-hue) var(--part), var(--ring-rest) 0); }
.strip i:not(.is-whole, .is-none)::before { content: ''; position: absolute; inset: 3px; border-radius: inherit; background: var(--tile); }
.strip .is-whole { background: var(--teal-hue); }
.strip .is-none { inline-size: 4px; block-size: 4px; background: var(--body); }
.strip .is-grave::after { content: ''; position: absolute; inset-block-start: -4px; inset-inline-end: -3px; inline-size: 7px; block-size: 7px; border-radius: var(--corner-pill); background: var(--coral-hue); }
</style>
