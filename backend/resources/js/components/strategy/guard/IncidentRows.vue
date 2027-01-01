<script setup>
/*
 * Incidents one under the other, set off by how grave they are, which is said once over them. A row says what was found, by whom and since when. Who has
 * it, how it stands and when it was found last are said only where they are not what holds for most; that stands once under the rows.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { byGravity } from '../../../lib/strategy/incidents.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incidents: { type: Array, required: true } });
const emit = defineEmits(['near']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incidents.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const urgency = computed(() => theUsual(props.incidents.map((one) => said(one.urgency_said))));
const standing = (one) => (one.state === 'taken' && one.holder ? one.holder.name : one.state === 'open' ? word('nobody') : one.holder && one.state !== 'taken' ? inOneLine([said(one.state_said), asWritten(one.holder.name)], locale.value) : said(one.state_said));
const usual = computed(() => theUsual(props.incidents.map(standing)));
const groups = computed(() => byGravity(props.incidents).map(({ severity, rows }) => ({
    severity, count: formatNumber(rows.length, { locale: locale.value }),
    rows: rows.map((one) => ({
        id: one.id, title: said(one.title), said: said(one.said), guardian: said(one.guardian_name), since: day(one.opened_at),
        standing: standing(one) === usual.value ? null : standing(one), urgency: said(one.urgency_said) === urgency.value ? null : said(one.urgency_said),
    })),
})));
const about = computed(() => [usual.value ? word('usualHolder', { said: usual.value }) : null, urgency.value ? word('usualUrgency', { said: urgency.value }) : null].filter(Boolean));
</script>

<template>
  <div class="rows">
    <section v-for="group in groups" :key="group.severity" :class="`is-${group.severity}`">
      <h3><i aria-hidden="true" />{{ t(`strategy.parts.severity.${group.severity}`) }}<span>{{ group.count }}</span></h3>
      <ul>
        <li v-for="row in group.rows" :key="row.id" @pointerenter="emit('near', row.id)" @pointerleave="emit('near', null)" @focusin="emit('near', row.id)" @focusout="emit('near', null)">
          <div class="row__what"><OpenableName class="row__name" :to="incidentAt(row.id)">{{ isolateFigures(row.title) }}</OpenableName><p>{{ isolateFigures(row.said) }}</p></div>
          <p class="row__about"><strong v-if="row.standing">{{ isolateFigures(row.standing) }}</strong><span v-if="row.urgency">{{ row.urgency }}</span><span>{{ row.guardian }}</span><span>{{ isolateFigures(word('sinceDay', { day: row.since })) }}</span></p>
        </li>
      </ul>
    </section>
    <p v-for="line in about" :key="line" class="rows__usual">{{ isolateFigures(line) }}</p>
  </div>
</template>

<style scoped>
.rows { container-type: inline-size; display: grid; gap: var(--space-5); }
.rows p, .rows ul { margin: 0; padding: 0; list-style: none; }
.rows h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.rows h3 i { inline-size: 18px; block-size: 6px; border-radius: var(--corner-pill); background: var(--hue); }
.rows h3 span { color: var(--text-3); }
.is-critical { --hue: var(--coral-hue); }
.is-high { --hue: var(--amber-hue); }
.is-medium { --hue: var(--sky-hue); }
.is-low { --hue: var(--text-3); }
.rows li { position: relative; display: grid; gap: var(--space-1) var(--space-6); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.row__what { min-width: 0; }
.row__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.row__name { position: static; }
.row__name::after { content: ''; position: absolute; inset: 0; }
.rows li:hover { background: var(--control); }
.row__what p { margin-block-start: var(--space-1); max-inline-size: 90ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.row__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.row__about strong { font-weight: var(--weight-name); color: var(--text); }
.rows .rows__usual { font-size: var(--type-1); color: var(--text-3); }
@container (min-width: 46rem) {
    .rows li { grid-template-columns: minmax(0, 1fr) minmax(0, 24rem); align-items: baseline; }
    .row__about { display: grid; grid-template-columns: minmax(0, 1fr) auto; }
    .row__about > :nth-last-child(n + 3) { grid-column: 1 / -1; }
}
</style>
