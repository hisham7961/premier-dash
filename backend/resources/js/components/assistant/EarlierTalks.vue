<script setup>
/*
 * The conversations this reader held before, the newest first. They are the reader's own; there is no sharing.
 *
 * A row says what was asked, on what day somebody last wrote in it, and only where it is near when it goes or what keeps it.
 */
import { computed } from 'vue';
import OpenableLink from '../legal/OpenableLink.vue';
import Sheet from '../layout/Sheet.vue';
import StateScene from '../ui/StateScene.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useFirstFew } from '../../composables/useFirstFew.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    talks: { type: Array, required: true },
    failed: { type: Boolean, default: false },
    /** Nobody knows yet whether there is one, which is not the same as there being none. */
    coming: { type: Boolean, default: false },
    /** How long they are kept: `undefined` until it is known, null where there is no end. */
    keptDays: { type: Number, default: undefined },
});
defineEmits(['retry']);

const { t, tn, locale } = useI18n();
const { shown, isLong, all, toggle } = useFirstFew(() => props.talks, 12);

const kept = computed(() => {
    if (props.keptDays === undefined || props.talks.length === 0) return [];

    return [props.keptDays === null ? t('assistant.kept.always') : tn('assistant.kept.days', props.keptDays, { n: props.keptDays })];
});

/**
 * Three names, not two. A conversation whose title covers a company the reader has lost comes back with the title null and
 * `title_withheld` true, which is not the same as never having been named.
 */
const nameOf = (item) => (item.title_withheld ? t('assistant.titleWithheld') : item.title || t('assistant.untitled'));

/** What a row says of its end: the day, when it is near, or what keeps it beyond that. */
const SOON_DAYS = 14;
function endOf(item) {
    if (!item.goes_on || Date.parse(item.goes_on) - Date.now() > SOON_DAYS * 86400000) return null;

    return item.needed_for ? t(`assistant.kept.neededFor.${item.needed_for}`) : t('assistant.kept.goesOn', { day: formatDate(item.goes_on, locale.value) });
}
</script>

<template>
  <Sheet :title="t('assistant.conversations')" :notes="kept">
    <StateBlock v-if="failed" state="error" @retry="$emit('retry')" />
    <StateBlock v-else-if="coming" state="loading" :rows="4" />
    <div v-else-if="talks.length === 0" class="none"><StateScene state="empty" class="none__drawing" /><p>{{ t('assistant.noConversations') }}</p></div>
    <ul v-else class="talks">
      <li v-for="item in shown" :key="item.id">
        <OpenableLink class="talk" :to="{ path: '/assistant', query: { conversation: String(item.id) } }">
          <!-- `dir="auto"`: an English question in an Arabic page is cut at its last word and not at its first. -->
          <span class="talk__name" :class="{ 'talk__name--kept': item.title_withheld }" dir="auto">{{ nameOf(item) }}</span>
          <span class="talk__under facts-line">
            <span v-if="item.last_message_at">{{ isolateFigures(formatDate(item.last_message_at, locale)) }}</span>
            <span>{{ isolateFigures(tn('assistant.turns', item.message_count, { n: formatNumber(item.message_count, { locale }) })) }}</span>
          </span>
          <span v-if="endOf(item)" class="talk__end">{{ isolateFigures(endOf(item)) }}</span>
        </OpenableLink>
      </li>
    </ul>
    <template v-if="isLong" #foot><UiButton variant="ghost" @click="toggle">{{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(talks.length, { locale }) }) }}</UiButton></template>
  </Sheet>
</template>

<style scoped>
.none { margin: 0; padding: 0 var(--table-inset) var(--space-5); color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.none__drawing { max-inline-size: 180px; margin-block-end: var(--space-3); }
.none p { margin: 0; }
.talks { display: grid; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 0 calc(var(--table-inset) - var(--space-3)) var(--space-4); list-style: none; }
.talk { display: grid; gap: var(--space-1); min-height: 56px; align-content: center; padding: var(--space-2) var(--space-3); border-radius: var(--corner-inner); color: inherit; text-decoration: none; }
.talk:hover { background: var(--up); }
.talk__name { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; padding-block-end: var(--space-1); margin-block-end: calc(-1 * var(--space-1)); font-size: var(--type-2); line-height: var(--leading-body); text-align: -webkit-match-parent; text-align: match-parent; overflow-wrap: anywhere; }
.talk__name--kept { color: var(--text-3); }
.talk__under { color: var(--text-3); font-size: var(--type-0); font-variant-numeric: tabular-nums; }
.talk__end { color: var(--watch); font-size: var(--type-0); }
</style>
