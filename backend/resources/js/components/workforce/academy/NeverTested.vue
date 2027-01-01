<script setup>
/*
 * Everybody nobody has tested yet, as faces and names. What holds of all of them is said once over them; of each only how many skills
 * wait to be shown, as frames, and in words where more wait than are drawn or none is in its terms.
 */
import OpenableLink from '../../legal/OpenableLink.vue';
import WhoFace from '../shared/WhoFace.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

defineProps({ rows: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const MOST = 12;
</script>

<template>
  <ul class="never">
    <li v-for="row in rows" :key="row.employee.id">
      <WhoFace :who="whoOf(row.employee)" :size="40" />
      <span class="never__is">
        <OpenableLink class="never__name" :to="`/workforce/academy/employees/${row.employee.id}`"><bdi>{{ inLocale(row.employee, 'name', locale) }}</bdi></OpenableLink>
        <span class="never__role"><bdi>{{ inOneLine([inLocale(row.employee, 'title', locale) ?? row.role?.name[locale], inLocale(row.department, 'name', locale)], locale) }}</bdi></span>
        <span v-if="row.skills === 0">{{ t('workforce.academy.overview.noSkills') }}</span>
        <span v-else class="never__skills" role="img" :aria-label="tn('workforce.academy.overview.towerSays', row.skills, { shown: 0 })"><i v-for="n in Math.min(row.skills, MOST)" :key="n" /></span>
        <span v-if="row.skills > MOST">{{ isolateFigures(tn('workforce.academy.overview.missing', row.skills)) }}</span>
      </span>
    </li>
  </ul>
</template>

<style scoped>
.never { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4); margin: 0; padding: var(--space-3) var(--table-inset, var(--space-4)); list-style: none; }
.never li { position: relative; display: flex; align-items: flex-start; gap: var(--space-3); min-width: 0; }
.never__is { display: grid; flex: 1; grid-template-columns: minmax(0, 1fr); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.never__name { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-word); text-decoration: none; }
.never__name { position: static; }
.never__name::after { content: ''; position: absolute; inset: -6px; border-radius: var(--corner-small); }
.never__name:hover { text-decoration: underline; }
.never__role { color: var(--text-3); overflow-wrap: break-word; }
.never__skills { display: flex; flex-wrap: wrap; gap: var(--space-1); padding-block-start: var(--space-1); }
.never__skills i { inline-size: 12px; block-size: 7px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
@media (max-width: 640px) { .never { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-3); } .never li { gap: var(--space-2); } }
</style>
