<script setup>
/* What one version of the profile says otherwise than another: what was there, and what is there now. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({
    /** `[{ section, what: 'added'|'removed'|'changed', key, before, after }]` */
    changes: { type: Array, required: true },
    /** How many others this reader may not see. */
    hidden: { type: Number, default: 0 },
});
const { t, locale } = useI18n();
const know = useKnow();
const word = (key, more) => t(`strategy.know.changes.${key}`, more);

const rows = computed(() => props.changes.map(({ section, what, key, before, after }) => {
    const said = (one) => { const words = know.wordsOf({ ...one, section }); return formatFacts([words.text ?? t('strategy.parts.notKnown'), ...words.notes].map(asWritten), locale.value); };
    const market = (after ?? before).market;
    // The same words can stand on something else now: a paper instead of somebody's word.
    const isSame = what === 'changed' && said(before) === said(after);

    return {
        key: `${section}|${key}|${market ?? ''}`, name: know.wordsOf({ ...(after ?? before), section }).title, state: word(`what.${what}`),
        what, note: isSame ? word('restsOtherwise', { says: said(after).replace(/[.](?=[\u2066-\u2069]*$)/, ''), before: know.nameOf('standings', before.standing), after: know.nameOf('standings', after.standing) }) : null,
        was: !isSame && before ? said(before) : null, is: !isSame && after ? said(after) : null,
    };
}));
</script>

<template>
  <div class="changes">
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: shown }" :rows="rows" :most="12">
      <ul><li v-for="one in shown" :key="one.key" :class="`is-${one.what}`">
        <span class="mark" aria-hidden="true" />
        <div><p class="head"><b><bdi>{{ one.name }}</bdi></b> <small>{{ one.state }}</small></p>
          <p v-if="one.note">{{ isolateFigures(one.note) }}</p>
          <p v-if="one.was" class="was"><span v-if="one.is" class="sr-only">{{ word('was', { says: '' }) }}</span><bdi>{{ isolateFigures(one.was) }}</bdi></p>
          <p v-if="one.is" class="is"><span v-if="one.was" class="sr-only">{{ word('is', { says: '' }) }}</span><bdi>{{ isolateFigures(one.is) }}</bdi></p>
        </div>
      </li></ul>
    </FirstFew>
    <p v-else-if="hidden === 0" class="note">{{ word('none') }}</p>
    <p v-if="hidden > 0" class="note">{{ word('hidden') }}</p>
  </div>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-2); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.changes ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.changes li { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.changes li p { margin: 0; }
.mark { inline-size: 26px; block-size: 26px; border-radius: var(--corner-inner); background: var(--teal-hue); }
.is-changed .mark { background: linear-gradient(135deg, var(--rest-lit) 50%, var(--azure-hue) 50%); }
.is-removed .mark { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 6px); }
.head b { font-size: var(--type-2); font-weight: var(--weight-name); }
.head small { font-size: var(--type-1); color: var(--text-3); }
.was { color: var(--text-3); text-decoration: line-through; text-decoration-thickness: 1px; }
.is { color: var(--text); }
</style>
