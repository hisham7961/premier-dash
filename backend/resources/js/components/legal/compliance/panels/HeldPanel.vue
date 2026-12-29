<script setup>
/*
 * What the approved rules ask the business to hold, against what it holds: a mark for each thing asked, so that what is missing is seen
 * before a word is read. What is missing or has run out leads by name; what is held is one line under it.
 *
 * A thing that cannot be told is drawn hatched and is a row of its own kind. It is not counted as held because nobody found it
 * missing, nor as missing because nobody could look.
 */
import { computed } from 'vue';
import DateDue from '../DateDue.vue';
import HoldsLine from '../HoldsLine.vue';
import NoteLine from '../../../ui/NoteLine.vue';
import StatusChip from '../../../StatusChip.vue';
import Stretch from '../../../marks/Stretch.vue';
import Tile from '../../../layout/Tile.vue';
import { useI18n } from '../../../../i18n/index.js';
import { recordPlace, requirementPlace, said, toneOf, wordFor } from '../../../../lib/compliance.js';

const props = defineProps({
    module: { type: Object, required: true },
    states: { type: Array, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
});

const { t, locale } = useI18n();

const LOOKS = { danger: { look: 'full', hue: 'coral' }, warning: { look: 'full', hue: 'amber' }, positive: { look: 'full', hue: 'teal' }, info: { look: 'unknown', hue: 'graphite' }, neutral: { look: 'empty', hue: 'graphite' } };
const WEIGHT = ['danger', 'warning', 'info', 'neutral', 'positive'];
const rows = computed(() => props.module.required_and_held.map((row, index) => {
    const tone = row.state === 'unknown' ? 'info' : toneOf(row.state);

    return { ...row, id: index, tone, ...LOOKS[tone], to: row.requirement_id ? requirementPlace(props.workspace, props.module.key, row.requirement_id, props.entity) : null };
}).sort((a, b) => WEIGHT.indexOf(a.tone) - WEIGHT.indexOf(b.tone)));
const lacking = computed(() => rows.value.filter((row) => row.tone !== 'positive'));
const held = computed(() => rows.value.filter((row) => row.tone === 'positive'));
/** The one place all of it is asked in is said once. */
const places = computed(() => new Set(rows.value.map((row) => said(row.jurisdiction, locale.value, 'name'))));
const isOnePlace = computed(() => places.value.size === 1);
</script>

<template>
  <Tile :title="t('legal.compliance.held.title')" :period="isOnePlace ? [...places][0] : null" :wide="7">
    <p v-if="rows.length === 0" class="where">{{ t('legal.compliance.held.none') }}</p>
    <template v-else>
      <div class="asked" aria-hidden="true"><Stretch v-for="row in rows" :key="row.id" :look="row.look" :hue="row.hue" :round="8" /></div>
      <ul class="held">
        <li v-for="row in lacking" :key="row.id">
          <div class="held__what">
            <router-link v-if="row.to" :to="row.to" class="what">{{ said(row, locale) }}</router-link>
            <span v-else class="what">{{ said(row, locale) }}</span>
            <span v-if="!isOnePlace" class="where">{{ said(row.jurisdiction, locale, 'name') }}</span>
            <span v-if="said(row, locale, 'because_label')" class="where">{{ said(row, locale, 'because_label') }}</span>
            <span v-for="record in row.records" :key="record.id" class="record">
              <span v-if="row.lacking.includes(record.id)" class="where">{{ t('legal.compliance.held.notIn') }}</span>
              <router-link :to="recordPlace(workspace, record.module, record.id, entity)" class="record__name"><bdi>{{ said(record, locale) }}</bdi></router-link>
              <DateDue v-if="record.ends_on && !row.lacking.includes(record.id)" :on="record.ends_on" />
            </span>
          </div>
          <StatusChip :tone="row.tone" :label="wordFor(states, row.state, locale)" />
        </li>
      </ul>
      <HoldsLine :word="wordFor(states, 'held', locale)" :items="held.map((row) => ({ key: row.id, name: said(row, locale), to: row.to }))">
        <ul class="held held--calm">
          <li v-for="row in held" :key="row.id">
            <div class="held__what">
              <router-link v-if="row.to" :to="row.to" class="what">{{ said(row, locale) }}</router-link>
              <span v-else class="what">{{ said(row, locale) }}</span>
              <span v-if="!isOnePlace" class="where">{{ said(row.jurisdiction, locale, 'name') }}</span>
              <span v-for="record in row.records" :key="record.id" class="record">
                <router-link :to="recordPlace(workspace, record.module, record.id, entity)" class="record__name"><bdi>{{ said(record, locale) }}</bdi></router-link>
                <DateDue v-if="record.ends_on" :on="record.ends_on" />
              </span>
            </div>
          </li>
        </ul>
      </HoldsLine>
      <NoteLine class="held__basis" :notes="[t('legal.compliance.held.about')]" />
    </template>
  </Tile>
</template>

<style scoped>
.asked { display: flex; gap: var(--space-2); block-size: var(--space-7); margin-block: var(--space-2) var(--space-4); }
.asked > * { flex: 1 1 0; block-size: 100%; }
.held { display: grid; gap: var(--space-3); margin: 0 0 var(--space-2); padding: 0; list-style: none; }
.held li { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.held--calm { margin: var(--space-2) 0 0; }
.held__what { flex: 1 1 14rem; display: grid; min-inline-size: 0; }
.what { justify-self: start; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
a.what:hover, .record__name:hover { text-decoration: underline; }
.where { margin: 0; max-inline-size: 34rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.record { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); }
.record__name { color: var(--text); text-decoration: none; }
.held__basis { margin-block-start: auto; }
</style>
