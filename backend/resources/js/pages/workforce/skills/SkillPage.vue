<script setup>
/*
 * One skill: whether it can be used in this office now, what is in the way and the act that takes it out of it, beside what it takes, leaves
 * and gives, then who of the office has it, how it was used, and what was looked at before it was put on.
 *
 * Nobody runs a skill from here. An employee who has it uses it inside work, under the rights of whoever asked.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import Piece from '../../../components/layout/Piece.vue';
import { standingOf } from '../../../lib/workforce/skills.js';
import SkillStands from '../../../components/workforce/skills/SkillStands.vue';
import SkillTerms from '../../../components/workforce/skills/SkillTerms.vue';
import SkillUses from '../../../components/workforce/skills/SkillUses.vue';
import SkillVersions from '../../../components/workforce/skills/SkillVersions.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useSkillActs } from '../../../composables/useSkillActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.${key}`, values);
const key = String(useRoute().params.skill);

const here = useWorkforceResource((ask) => ask(`/skills/${key}`));
const shared = useWorkforceResource((ask) => ask(`/skills/${key}`), { of: 'center' });
const skill = computed(() => here.data.value?.data ?? null);
const known = computed(() => shared.data.value?.data ?? null);

const { dialog, putOn, turnOff } = useSkillActs(() => Promise.all([here.load(), shared.load()]));
const may = (act) => known.value?.may.includes(act) === true;
const mayPutOn = computed(() => may('review') && !known.value.on && known.value.check.passed);
/** One that is off already is not turned off. What waits can be: it then waits for nobody. */
const mayTurnOff = computed(() => may('turn_off') && known.value.why !== 'skill_is_off');

const isReady = computed(() => standingOf(skill.value) === 'ready');
const holders = computed(() => (skill.value?.holders ?? []).map((one) => ({ ...one, who: { id: `d${one.deployment}`, being: 'ai', ...one, to: `/workforce/employees/${one.deployment}` } })));
</script>

<template>
  <WorkforcePage :title="skill ? inLocale(skill, 'name', locale) : word('pages.skill')" :subtitle="skill ? inLocale(skill, 'purpose', locale) : null">
    <template v-if="skill && mayTurnOff" #actions><UiButton @click="turnOff(known)">{{ word('acts.turnOff') }}</UiButton></template>

    <RecordState :resource="here" :title="word('page.notThere')" :body="word('page.notThereBody')">
      <div class="parts">
        <Piece as="section" class="here" :hue="isReady ? 'ink' : 'amber'">
          <h2>{{ word('here.title') }}</h2>
          <SkillStands :skill="skill" />
          <UiButton v-if="mayPutOn" variant="primary" @click="putOn([known])">{{ word('acts.putOn') }}</UiButton>
        </Piece>
        <WorkforceRegion class="does" :title="word('terms.title')" :subtitle="word('terms.note')"><SkillTerms :skill="skill" /></WorkforceRegion>
        <WorkforceRegion class="has" :title="word('holders.title')" :is-empty="() => holders.length === 0" :empty="word('holders.none')" :subtitle="word('holders.how')">
          <ul class="holders">
            <li v-for="one in holders" :key="one.deployment">
              <WhoLine :who="one.who" />
              <StateMark v-if="one.state !== 'active' || one.is_older" of="deployment" :state="one.state" :why="one.is_older ? word('holders.older', { n: one.version, now: skill.version }) : null" />
            </li>
          </ul>
          <OpenableLink class="ask" to="/workforce/work">{{ word('holders.toWork') }}</OpenableLink>
        </WorkforceRegion>
        <WorkforceRegion class="uses" :title="word('uses.title')"><SkillUses :uses="skill.uses" :version="skill.version" /></WorkforceRegion>
        <WorkforceRegion class="versions" :title="word('versions.title')" :subtitle="word('versions.note')" :resource="shared" :rows="2"><SkillVersions v-if="known" :skill="known" /></WorkforceRegion>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); align-items: start; }
.here { display: grid; justify-items: start; gap: var(--space-3); padding: var(--space-5); }
.here h2 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.holders { display: grid; gap: var(--space-4); list-style: none; margin: 0; padding: 0; }
.holders li { display: grid; justify-items: start; gap: var(--space-1); }
.ask { display: inline-flex; align-items: center; min-height: 40px; margin-block-start: var(--space-3); color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; }
/* Whether it can be used here is read first on a handset, and stands beside what it does where there is room. */
@media (min-width: 1100px) {
    /* The two columns run each on their own: what is spare goes to the row that both share, so that no hole stands under the shorter one. */
    .parts { grid-template-columns: minmax(0, 1fr) 372px; grid-template-rows: auto auto 1fr auto; }
    .does { grid-column: 1; grid-row: 1 / span 3; align-self: stretch; }
    .uses { grid-column: 1; grid-row: 4; }
    .here { grid-column: 2; grid-row: 1; }
    .has { grid-column: 2; grid-row: 2; }
    .versions { grid-column: 2; grid-row: 3 / span 2; }
}
</style>
