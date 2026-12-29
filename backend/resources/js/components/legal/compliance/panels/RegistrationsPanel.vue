<script setup>
/*
 * Registrations and licences on the entity's own file that belong to this duty: what each is, its number, who gave it, and at the end of
 * the line how long it still runs. One that has lapsed stands first.
 */
import { computed } from 'vue';
import DateDue from '../DateDue.vue';
import StatusChip from '../../../StatusChip.vue';
import Tile from '../../../layout/Tile.vue';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';
import { saidIn } from '../../../../lib/bilingual.js';
import { formatDate } from '../../../../lib/format.js';

const props = defineProps({ module: { type: Object, required: true } });

const { t, locale } = useI18n();

const rows = computed(() => [...props.module.on_file.registrations].sort((a, b) => Number(b.lapsed) - Number(a.lapsed)));
/** Where a registration for a tax is withheld from this reader, nobody is said to have left anything out. */
const unsaid = (row) => t(row.withheld_because ? 'legal.compliance.withheld' : 'legal.compliance.notRecorded');
const facts = (row) => [
    [t('legal.compliance.registration.number'), row.withheld_because ? t('legal.compliance.withheld') : row.number || t('legal.compliance.notRecorded')],
    [t('legal.compliance.registration.authority'), said(row, locale.value, 'authority') || unsaid(row)],
    [t('legal.compliance.registration.from'), row.registered_on ? formatDate(row.registered_on, locale.value) : unsaid(row)],
];
</script>

<template>
  <Tile :title="t('legal.compliance.registration.title')" :wide="5">
    <p v-if="rows.length === 0" class="none">{{ t('legal.compliance.registration.none') }}</p>
    <ul v-else class="given">
      <li v-for="row in rows" :key="row.id">
        <p class="given__name">{{ said(row, locale) }} <span class="given__where">{{ saidIn(row.withheld_because, locale) ?? said(row.jurisdiction, locale, 'name') }}</span></p>
        <p class="given__until">
          <StatusChip v-if="row.lapsed" tone="danger" :label="t('legal.compliance.registration.lapsed')" />
          <span v-if="row.withheld_because">{{ unsaid(row) }}</span>
          <template v-else-if="row.ends_on">{{ t('legal.compliance.registration.until') }} <DateDue :on="row.ends_on" /></template>
          <span v-else>{{ t('legal.compliance.registration.noEnd') }}</span>
        </p>
        <dl><div v-for="[name, value] in facts(row)" :key="name"><dt>{{ name }}</dt><dd><bdi>{{ value }}</bdi></dd></div></dl>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.given { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.given p { margin: 0; }
.given__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.given__where { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.given__until { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.given dl { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.given dt { color: var(--text-2); }
.given dd { margin: 0; color: var(--text); overflow-wrap: anywhere; }
</style>
