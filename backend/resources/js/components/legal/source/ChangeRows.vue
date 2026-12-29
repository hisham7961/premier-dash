<script setup>
/*
 * Changed texts, one under the other: the text, what moved in it in large, and under it from which day, whom it concerns and who has it.
 * In a wide place these three stand beside it in a line.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { howItDiffers, placeName } from '../../../lib/legalSources.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    changes: { type: Array, required: true },
    /** They are all of one source, so a row is named by the day it was found on. */
    ofOne: { type: Boolean, default: false },
    most: { type: Number, default: 10 },
});

const { t, tn, locale } = useI18n();

const addressOf = (row) => ({ name: 'legal.change', params: { change: row.id } });
const day = (value) => formatDate(value, locale.value);
const found = (row) => t('legal.change.foundOn', { date: day(row.detected_at) });

/** Who has it now, or who settled it and how. */
function heldBy(row) {
    if (row.state.code !== 'open') {
        return t(`legal.change.${row.state.code}By`, { name: asWritten(row.decided_by), date: day(row.decided_at) });
    }
    const { assignee, target_on: by } = row.task ?? {};
    if (!assignee) return t('legal.source.nobody');

    return by ? t('legal.change.byDay', { name: asWritten(assignee.name), date: day(by) }) : asWritten(assignee.name);
}
</script>

<template>
  <FirstFew v-slot="{ rows }" :rows="changes" :most="most">
    <ul class="changes">
      <li v-for="row in rows" :key="row.id" class="change">
        <div class="change__is">
          <p class="change__name"><OpenableName :to="addressOf(row)">{{ ofOne ? isolateFigures(found(row)) : inLocale(row.source, 'name', locale) }}</OpenableName></p>
          <StatusChip v-if="!ofOne && row.source.review_state?.code === 'observed'" tone="info" :label="t('legal.lawSearch.found.states.observed')" />
          <p v-if="!ofOne" class="change__under">{{ isolateFigures(inOneLine([placeName(row.source, locale), found(row)], locale)) }}</p>
        </div>
        <div class="change__what">
          <p>{{ isolateFigures(howItDiffers(row.size, { t, tn, locale })) }}</p>
          <p class="change__under">{{ said(row.kind, locale) }}</p>
        </div>
        <dl class="change__told">
          <div><dt>{{ t('legal.change.from') }}</dt><dd>{{ row.takes_effect_on ? day(row.takes_effect_on) : t('legal.change.noDay') }}</dd></div>
          <div><dt>{{ t('legal.change.whom') }}</dt><dd>{{ row.entities_concerned === 0 ? t('legal.change.noEntity') : isolateFigures(tn('legal.change.entities', row.entities_concerned)) }}</dd></div>
          <div><dt>{{ t('legal.change.with') }}</dt><dd>{{ isolateFigures(heldBy(row)) }}</dd></div>
        </dl>
      </li>
    </ul>
  </FirstFew>
</template>

<style scoped>
.changes { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
.change { display: grid; gap: var(--space-3); padding-block: var(--space-4); }
.change:first-child { padding-block-start: 0; }
.change + .change { border-block-start: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.change p, .change__told, .change__told dd { margin: 0; }
.change__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.change__name :deep(a) { color: inherit; }
.change__what { font-size: var(--type-2); font-weight: var(--weight-name); }
.change__under { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); opacity: .78; }
.change__told { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-3); font-size: var(--type-1); }
.change__told dt { opacity: .78; }
.change__told dd { font-weight: var(--weight-name); }
@container (min-width: 780px) { .change { grid-template-columns: minmax(0, 4fr) minmax(0, 3fr) minmax(0, 5fr); align-items: start; gap: var(--space-5); } }
</style>
