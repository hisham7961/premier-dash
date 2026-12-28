<script setup>
/*
 * Who is signed in as this person: the browser this is read on first, then the others from the one used last.
 *
 * A browser that signed in a hundred times under one name is one line that says how often and when last, and opens into
 * the hundred, each of which can be ended by itself. A list of a hundred equal names would hide the one that is strange.
 */
import { computed } from 'vue';
import FirstFew from '../FirstFew.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** As the server gives them: `{ id, name, current, created_at, last_used_at }`. */
    sessions: { type: Array, required: true },
});
defineEmits(['end']);

const { t, tn, locale } = useI18n();
const day = (value) => formatDateTime(value, locale.value);
/** The last thing known of it: when it was used, and before that when it began. */
const seen = (one) => one.last_used_at ?? one.created_at ?? '';

/** Of one name the latest first. The one in use stands alone, whatever else is called the same. */
const devices = computed(() => {
    const sorted = [...props.sessions].sort((a, b) => b.current - a.current || (b.last_used_at ?? '').localeCompare(a.last_used_at ?? '') || seen(b).localeCompare(seen(a)));
    const byName = Map.groupBy(sorted, (one) => (one.current ? one : one.name));

    return [...byName.values()].map((all) => ({ key: all[0].id, name: all[0].name, current: all[0].current, latest: seen(all.toSorted((a, b) => seen(b).localeCompare(seen(a)))[0]), all }));
});
</script>

<template>
  <ul class="devices">
    <li v-for="device in devices" :key="device.key" class="devices__one">
      <div v-if="device.all.length === 1" class="devices__row">
        <div class="devices__what">
          <p class="devices__name"><bdi>{{ device.name }}</bdi><StatusChip v-if="device.current" tone="brand" dot :label="t('settings.current')" /></p>
          <p :id="`device-${device.key}`" class="devices__when datetime">
            <span>{{ t('settings.created') }}: {{ day(device.all[0].created_at) }}</span>
            <span v-if="device.all[0].last_used_at">{{ t('settings.lastUsed') }}: {{ day(device.all[0].last_used_at) }}</span>
          </p>
        </div>
        <UiButton size="sm" :aria-label="t('settings.revokeOf', { device: device.name })" :aria-describedby="`device-${device.key}`" @click="$emit('end', device.all[0])">{{ t('settings.revoke') }}</UiButton>
      </div>

      <details v-else class="devices__many">
        <summary>
          <span class="devices__what">
            <span class="devices__name"><bdi>{{ device.name }}</bdi></span>
            <span class="devices__when datetime"><span>{{ tn('settings.signIns', device.all.length) }}</span><span>{{ t('settings.latest') }}: {{ day(device.latest) }}</span></span>
          </span>
        </summary>
        <FirstFew v-slot="{ rows }" :rows="device.all" :most="5">
          <ul class="devices__each">
            <li v-for="one in rows" :key="one.id" class="devices__row">
              <p :id="`device-${one.id}`" class="devices__when datetime">
                <span>{{ t('settings.created') }}: {{ day(one.created_at) }}</span>
                <span v-if="one.last_used_at">{{ t('settings.lastUsed') }}: {{ day(one.last_used_at) }}</span>
              </p>
              <UiButton size="sm" variant="ghost" :aria-label="t('settings.revokeOf', { device: one.name })" :aria-describedby="`device-${one.id}`" @click="$emit('end', one)">{{ t('settings.revoke') }}</UiButton>
            </li>
          </ul>
        </FirstFew>
      </details>
    </li>
  </ul>
</template>

<style scoped>
.devices, .devices__each { margin: 0; padding: 0; list-style: none; }
.devices { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 440px), 1fr)); gap: var(--space-2); }
.devices__one { align-self: start; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 5%, transparent); }
.devices__one:has(> .devices__many[open]) { grid-column: 1 / -1; }
.devices__row :deep(.btn) { flex: none; }
.devices__row { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-height: 44px; }
.devices__what { display: grid; gap: var(--space-1); min-width: 0; }
.devices__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.devices__when { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-3); }
.devices__many summary { display: flex; align-items: center; min-height: 44px; }
.devices__many .devices__each, .devices__many > :deep(.more-rows) { padding-inline-start: calc(14px + var(--space-2)); }
</style>
