<script setup>
/* What one version of the profile says otherwise than another: what was there, and what is there now. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({
    /** `[{ section, what: 'added'|'removed'|'changed', key, before, after }]` */
    changes: { type: Array, required: true },
    /** How many others this reader may not see. */
    hidden: { type: Number, default: 0 },
});
const { t } = useI18n();
const know = useKnow();
const word = (key, more) => t(`strategy.know.changes.${key}`, more);
const TONES = { added: 'positive', removed: 'neutral', changed: 'info' };

const rows = computed(() => props.changes.map(({ section, what, key, before, after }) => {
    const said = (one) => { const words = know.wordsOf({ ...one, section }); return [words.text ?? t('strategy.parts.notKnown'), ...words.notes].map(asWritten).join(', '); };
    const market = (after ?? before).market;
    // The same words can stand on something else now: a paper instead of somebody's word.
    const isSame = what === 'changed' && said(before) === said(after);

    return {
        key: `${section}|${key}|${market ?? ''}`, name: know.wordsOf({ ...(after ?? before), section }).title, state: word(`what.${what}`), tone: TONES[what],
        about: isSame ? [word('restsOtherwise', { says: said(after), before: know.nameOf('standings', before.standing), after: know.nameOf('standings', after.standing) })]
            : what === 'changed' ? [word('was', { says: said(before) }), word('is', { says: said(after) })] : [said(after ?? before)],
    };
}));
</script>

<template>
  <div class="changes">
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: shown }" :rows="rows" :most="12"><RowList :rows="shown" /></FirstFew>
    <p v-else-if="hidden === 0" class="note">{{ word('none') }}</p>
    <p v-if="hidden > 0" class="note">{{ word('hidden') }}</p>
  </div>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-2); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
