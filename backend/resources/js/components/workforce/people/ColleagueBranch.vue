<script setup>
/* One colleague of `ColleagueWall` and, joined to them by a line, whoever works for them. */
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { partOf } from '../../../lib/workforce/colleagues.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ one, team }` of `branchesOf`. */
    branch: { type: Object, required: true },
    past: { type: Boolean, default: false },
    /** Nobody of the office stands over them, so who their manager is has to be written. */
    begins: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.people.${key}`);
const own = (one, key) => inLocale(one, key, locale.value);
</script>

<template>
  <li class="branch" :class="{ 'branch--leads': branch.team.length > 0 }">
    <div class="one">
      <WhoFace class="one__face" :who="branch.one.who" :size="begins ? 96 : 72" />
      <h3><OpenableName :to="branch.one.who.to"><bdi>{{ own(branch.one.who, 'name') }}</bdi></OpenableName></h3>
      <p><bdi>{{ inOneLine([own(branch.one.who, 'title'), own(branch.one.who, 'department')], locale) }}</bdi></p>
      <dl>
        <div><dt>{{ word('part') }}</dt>{{ ' ' }}<dd>{{ partOf(branch.one, t) }}</dd></div>
        <div v-if="begins"><dt>{{ word('manager') }}</dt>{{ ' ' }}<dd><bdi>{{ own(branch.one.manager, 'name') ?? t('workforce.parts.nobody') }}</bdi></dd></div>
        <div v-if="past"><dt>{{ word('until') }}</dt>{{ ' ' }}<dd>{{ formatDate(branch.one.until_on, locale) }}</dd></div>
      </dl>
    </div>
    <ul v-if="branch.team.length > 0" class="team" :aria-label="`${word('manager')}: ${own(branch.one.who, 'name')}`">
      <ColleagueBranch v-for="under in branch.team" :key="under.one.id" :branch="under" />
    </ul>
  </li>
</template>

<style scoped>
.branch { min-width: 0; overflow-wrap: anywhere; }
.branch--leads { grid-column: 1 / -1; display: grid; grid-template-columns: 230px minmax(0, 1fr); column-gap: var(--space-5); }
.one { position: relative; }
.one h3 { margin: var(--space-3) 0 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.one p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.one dl { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.one dl div { display: flex; gap: var(--space-2); }
.one dt { color: var(--text-3); }
.one dd { margin: 0; font-weight: var(--weight-name); }
.team { --half: 36px; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: var(--space-6) var(--space-5); margin: 0; padding: 0; list-style: none; }
@media (min-width: 641px) {
    /* The line leaves the face at half its height, runs over the team and comes down on each of them. */
    .branch--leads > .one::after { content: ''; position: absolute; inset-block-start: 47px; inset-inline: 108px calc(-1 * var(--space-5)); block-size: 2px; background: var(--orchid); }
    .team > .branch { position: relative; padding-block-start: var(--space-8); }
    .team > .branch::before { content: ''; position: absolute; inset-block-start: 47px; inset-inline: 0 calc(-1 * var(--space-5)); block-size: 2px; background: var(--orchid); }
    .team > .branch:last-child::before { inset-inline-end: auto; inline-size: var(--half); }
    .team > .branch::after { content: ''; position: absolute; inset-block-start: 47px; inset-inline-start: calc(var(--half) - 1px); inline-size: 2px; block-size: 17px; background: var(--orchid); }
    .team > .branch--leads > .one::after { inset-block-start: 35px; inset-inline-start: 84px; }
}
@media (max-width: 640px) {
    .branch--leads { grid-template-columns: minmax(0, 1fr); row-gap: var(--space-4); }
    .one { display: grid; grid-template-columns: 72px minmax(0, 1fr); column-gap: var(--space-4); }
    .one > :deep(.face) { grid-row: 1 / 4; inline-size: 72px !important; block-size: 72px !important; }
    .one > :not(:first-child) { grid-column: 2; margin-block-start: 0; }
    .team { gap: var(--space-5); margin-inline-start: var(--space-6); padding-inline-start: var(--space-5); border-inline-start: 2px solid var(--orchid); }
    .team .one { grid-template-columns: 52px minmax(0, 1fr); }
    .team .one > :deep(.face) { inline-size: 52px !important; block-size: 52px !important; }
}
</style>
