<script setup>
/*
 * How old the figures of a page are, in a word in the command bar, and everything there is to say about it one press away:
 * the hour of each account, how often it is read, and that figures are invented, old, or of an account that is switched off.
 *
 * A figure that must not be trusted is not said here but over the page (`FreshnessBanners`).
 */
import { computed } from 'vue';
import DropMenu from '../ui/DropMenu.vue';
import InBar from './InBar.vue';
import UiIcon from '../UiIcon.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatAge, formatDateTime, formatFacts } from '../../lib/format.js';
import { accountsOf } from '../../lib/freshness.js';
import { useFreshnessNotes } from '../../composables/useFreshnessNotes.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
});

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const age = computed(() => formatAge(props.freshness?.age_seconds ?? null, tn));
const accounts = computed(() => accountsOf(props.freshness));
const several = computed(() => accounts.value.length > 1);
const oldest = computed(() => (several.value ? tn('freshness.oldestOf', accounts.value.length) : null));
const cadence = computed(() => {
    // Each account has its own, and one that is switched off has none.
    if (several.value) return null;
    const seconds = props.freshness?.next_sync_in_seconds;
    if (!seconds || seconds <= 0) return null;
    return tn('freshness.every', Math.max(1, Math.round(seconds / 60)));
});
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : t('freshness.never'));

const notes = useFreshnessNotes(() => props.freshness, () => auth.demoMode);
const quiet = computed(() => notes.value.filter(({ grave }) => !grave));
/** Older than it should be, or of an account that is read no more: the word is marked, and says it. */
const isOld = computed(() => quiet.value.some(({ kind }) => kind !== 'demo'));
</script>

<template>
  <InBar place="state">
    <DropMenu class="state" :class="{ 'state--old': isOld }">
      <template #opener><UiIcon :name="isOld ? 'alert' : 'sync'" :size="16" /><span class="state__words">{{ t('freshness.lastUpdated') }} {{ age }}</span></template>
      <span class="told">
        <span class="told__line">{{ formatFacts([`${t('freshness.lastUpdated')} ${age}`, oldest, cadence], locale) }}</span>
        <span v-if="several" class="told__accounts"><span v-for="account in accounts" :key="account.name" class="told__account"><bdi>{{ asWritten(account.name) }}</bdi><bdi>{{ at(account.data_as_of) }}</bdi></span></span>
        <span v-else class="told__line told__line--quiet">{{ at(freshness?.data_as_of) }}</span>
        <span v-for="note in quiet" :key="note.key" class="told__note"><strong>{{ note.title }}</strong>{{ ' ' }}{{ note.body }}</span>
      </span>
    </DropMenu>
  </InBar>
</template>

<style scoped>
.state :deep(.drop__opener) { min-height: 48px; background: var(--tile); }
.state :deep(.drop__opener:hover) { background: var(--up); }
.state--old :deep(.drop__opener) { color: var(--watch); }
.told { display: grid; gap: var(--space-3); padding: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.told__line { font-weight: var(--weight-word); }
.told__line--quiet { font-weight: 400; color: var(--text-2); }
.told__accounts { display: grid; gap: var(--space-1); }
.told__account { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); color: var(--text-2); }
.told__note { padding-block-start: var(--space-3); border-block-start: 1px solid var(--line); color: var(--text-2); }
.told__note strong { display: block; color: var(--text); }
@media (max-width: 1239px) { .state :deep(.drop__opener) { inline-size: 48px; padding: 0; } .state__words { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
@media (max-width: 899px) { .state :deep(.drop__opener) { inline-size: 40px; min-height: 40px; } }
</style>
