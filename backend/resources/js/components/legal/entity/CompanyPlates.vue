<script setup>
/*
 * The companies under the places whose law binds them: a column a place, a plate a company. One that is only planned has a hatched
 * edge at its head, because it does not exist yet, and is never counted with the others.
 */
import { computed } from 'vue';
import OpenableLink from '../OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { nameOf, SOURCE_TONES, whereOf } from '../../../lib/entityWords.js';
import { partPath } from '../../../lib/entityParts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ companies: { type: Array, required: true } });
const { t, tn, locale } = useI18n();

/** The place with the most companies first; where only planned ones are, it comes last. */
const places = computed(() => {
    const found = new Map();
    for (const row of props.companies) {
        const where = whereOf(row, locale.value) ?? t('legal.record.notRecorded');
        if (!found.has(where)) found.set(where, { name: where, rows: [] });
        found.get(where).rows.push(row);
    }
    const standing = ({ rows }) => rows.filter(({ kind }) => kind === 'registered').length;

    return [...found.values()].sort((a, b) => standing(b) - standing(a)).map((place) => ({
        ...place, standing: standing(place), planned: place.rows.length - standing(place),
        rows: [...place.rows].sort((a, b) => (a.kind === b.kind ? 0 : a.kind === 'registered' ? -1 : 1)),
    }));
});
/** Beside each other as long as a plate keeps its width, and two or three in a row where there are more. */
const wideOf = (many) => (many <= 3 ? many : many === 4 ? 2 : 3);
const plate = (row) => ({
    name: nameOf(row, locale.value),
    isPlanned: row.kind === 'planned',
    facts: [
        row.kind !== 'planned' && { key: 'number', label: t('legal.entities.number'), value: row.registration_number, none: t('legal.record.notRecorded') },
        { key: 'form', label: t('legal.record.particulars.entity_form'), value: row.entity_form },
        { key: 'money', label: t('legal.record.particulars.functional_currency'), value: row.functional_currency },
        { key: 'since', label: t('legal.record.particulars.formation_date'), value: row.formation_date?.slice(0, 4) },
    ].filter((fact) => fact && (fact.value || fact.none)),
});
</script>

<template>
  <div class="places">
    <section v-for="place in places" :key="place.name" class="place" :style="{ '--many': wideOf(place.rows.length) }">
      <header class="place__head">
        <h3 class="place__name">{{ place.name }}</h3>
        <p class="place__count"><template v-if="place.standing > 0">{{ tn('legal.entities.group.registered', place.standing) }}</template><template v-if="place.standing > 0 && place.planned > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><template v-if="place.planned > 0">{{ tn('legal.entities.group.planned', place.planned) }}</template></p>
      </header>
      <ul class="place__plates">
        <li v-for="row in place.rows" :key="row.id" class="plate" :class="{ 'plate--planned': row.kind === 'planned' }">
          <Stretch class="plate__edge" :look="row.kind === 'planned' ? 'open' : 'full'" :hue="row.kind === 'planned' ? 'graphite' : 'sky'" :round="4" />
          <OpenableLink :to="partPath(row.id, 'standing')" class="plate__name"><bdi>{{ plate(row).name }}</bdi></OpenableLink>
          <div class="plate__state">
            <StatusChip :tone="SOURCE_TONES[row.source] ?? 'neutral'" :label="t(`legal.entities.source.${row.source}`)" />
            <StatusChip v-if="row.kind !== 'planned' && row.status !== 'active'" tone="warning" :label="t(`legal.governance.entityStatus.${row.status}`)" />
          </div>
          <dl class="plate__facts">
            <div v-for="fact in plate(row).facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd :class="{ none: !fact.value }"><bdi>{{ fact.value ?? fact.none }}</bdi></dd></div>
          </dl>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.places { display: flex; flex-wrap: wrap; gap: var(--space-5) var(--space-4); }
.place { flex: var(--many) 1 calc(var(--many) * 16rem); min-width: min(100%, 16rem); }
.place__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin-block-end: var(--space-3); padding-inline: var(--space-3); }
.place__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.place__count { margin: 0; font-size: var(--type-1); color: var(--text-2); line-height: var(--leading-body); }
.place__plates { display: grid; grid-template-columns: repeat(var(--many), minmax(0, 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.plate { position: relative; display: flex; flex-direction: column; gap: var(--space-3); min-block-size: 212px; padding: var(--space-5); border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
.plate__edge { inline-size: 44px; block-size: 8px; }
.plate__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
/* The whole plate is pressed; the ring of the keyboard goes round it. */
.plate__name::after { position: absolute; inset: 0; border-radius: var(--corner-tile); content: ''; }
.plate__name:focus-visible { outline: none; }
.plate__name:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.plate:hover .plate__name { text-decoration: underline; text-underline-offset: 0.25em; }
.plate__state { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.plate__facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-head); }
.plate__facts dt { font-size: var(--type-0); color: var(--text-3); }
.plate__facts dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.plate__facts .none { font-weight: var(--weight-text); color: var(--text-2); }
.plate--planned { min-block-size: 0; }
@media (max-width: 900px) { .place__plates { grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); } }
</style>
