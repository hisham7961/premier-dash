<script setup>
/* What was done about an advice, the latest first: what came of it with the way there, for whom, by whom and when, and what spoke for it then. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The lines of `GET quality/advice/carried-out`. */
    rows: { type: Array, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.advice.${key}`, values);
/** So many stand open, and the older ones behind a line that counts them. */
const MOST = 3;
const nameOf = (who) => asWritten(inLocale(who, 'name', locale.value));
const told = computed(() => props.rows.map((one) => ({
    one, id: one.id,
    about: inOneLine([saidIn(one.kind, locale.value), one.with ? `${nameOf(one.who)} ${word(one.kind.code === 'move_work' ? 'to' : 'with')} ${nameOf(one.with)}` : nameOf(one.who)], locale.value),
    done: word('doneBy', { when: formatDateTime(one.at, locale.value), who: nameOf(one.by) }),
    why: one.because.map((each) => saidIn(each, locale.value)),
})));
const parts = computed(() => [{ key: 'now', rows: told.value.slice(0, MOST) }, { key: 'older', rows: told.value.slice(MOST) }].filter(({ rows }) => rows.length > 0));
</script>

<template>
  <component :is="part.key === 'older' ? FoldedPart : 'div'" v-for="part in parts" :key="part.key" :label="part.key === 'older' ? tn('workforce.quality.advice.older', part.rows.length) : undefined">
    <ul class="followed" :class="{ 'is-one': told.length === 1 }">
      <li v-for="{ one, id, about, done, why } in part.rows" :key="id">
        <WhoFace v-if="one.who" :who="one.who" :size="told.length === 1 ? 72 : 40" />
        <div>
          <OpenableName :to="one.to">{{ isolateFigures(saidIn(one.did, locale)) }}</OpenableName>
          <p>{{ isolateFigures(about) }}</p>
          <p v-for="line in why" :key="line">{{ isolateFigures(line) }}</p>
          <small>{{ isolateFigures(done) }}</small>
        </div>
      </li>
    </ul>
  </component>
</template>

<style scoped>
.followed { display: grid; margin: 0; padding: 0; list-style: none; }
.followed li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); padding-block: var(--space-3); }
.followed li + li { border-block-start: 1px solid var(--line); }
.followed li > div { display: grid; min-inline-size: 0; line-height: var(--leading-body); font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.followed p, .followed small { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
/* One alone has the block: what was done is as large as what is advised beside it. */
.followed.is-one li { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.followed.is-one li > div { gap: var(--space-1); font-size: var(--type-5); line-height: var(--leading-head); }
.followed.is-one p { font-size: var(--type-2); line-height: var(--leading-body); }
.followed.is-one small { margin-block-start: var(--space-3); }
</style>
