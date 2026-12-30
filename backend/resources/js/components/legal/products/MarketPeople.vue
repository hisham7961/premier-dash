<script setup>
/* Who holds its registration in one market, who makes it, brings it in and represents it there, and at which site. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { holdsFor } from '../../../lib/legalProducts.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    wide: { type: Number, default: 5 },
});
const { t, locale } = useI18n();

const status = computed(() => props.file.status);
const holder = computed(() => (props.file.parties_withheld && status.value.holder_is_recorded ? t('legal.shared.withheld') : status.value.holder_name));
const where = (code) => (code ? countryName(code, locale.value) : null);

/** A name this reader may not see gives its place to where it is: that much is open to them. */
const rows = computed(() => props.file.parties.map((row) => {
    const { party, site } = row;

    return {
        row, key: row.id, role: t(`legal.products.role.${row.role}`), name: party.withheld ? where(party.country_code) ?? t('legal.shared.withheld') : party.name,
        under: inOneLine([party.withheld ? null : where(party.country_code), site ? (site.withheld ? t('legal.shared.withheld') : site.name) : row.role === 'manufacturer' && `${t('legal.products.file.site')}: ${t('legal.shared.notRecorded')}`].filter(Boolean), locale.value),
        since: holdsFor(row, { t, locale: locale.value }), isOver: !row.in_force, mayEnd: props.acts.mayWrite && row.in_force && !row.effective_to,
    };
}));
</script>

<template>
  <Tile :title="t('legal.products.file.people')" :wide="wide">
    <template v-if="acts.mayWrite" #acts><UiButton size="sm" @click="acts.addParty()">{{ t('legal.products.file.addParty') }}</UiButton></template>
    <ul class="people">
      <li v-if="holder">
        <span class="people__role">{{ t('legal.products.file.holder') }}</span>
        <b class="people__name"><bdi>{{ holder }}</bdi></b>
      </li>
      <li v-for="one in rows" :key="one.key" :class="{ 'is-over': one.isOver }">
        <span class="people__role">{{ one.role }}</span>
        <b class="people__name"><bdi>{{ one.name }}</bdi></b>
        <span class="people__role people__under"><span v-if="one.under">{{ one.under }}</span> <span class="people__since">{{ isolateFigures(one.since) }}</span></span>
        <UiButton v-if="one.mayEnd" size="sm" variant="ghost" class="people__act" :aria-label="calledBy(t('legal.products.file.endRole'), one.role)" @click="acts.endRole(one.row)">{{ t('legal.products.file.endRole') }}</UiButton>
      </li>
    </ul>
    <p v-if="rows.length === 0" class="people__role people__none">{{ t('legal.products.file.peopleNone') }}</p>
    <template v-if="file.parties_withheld" #foot><p class="people__role people__none">{{ t('legal.shared.namesWithheld') }}</p></template>
  </Tile>
</template>

<style scoped>
.people { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.people li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-4); }
.people li.is-over { color: var(--text-2); }
.people__role { grid-column: 1; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.people__under { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.people__since { white-space: nowrap; }
.people__name { grid-column: 1; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.people__act { grid-area: 1 / 2 / span 3; }
.people__none { margin: 0; }
.people + .people__none { margin-block-start: var(--space-4); }
</style>
