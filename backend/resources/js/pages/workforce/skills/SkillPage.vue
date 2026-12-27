<script setup>
/*
 * One skill: whether it can be used in this office now and what is in the way, what it does and under which terms,
 * who of the office has it, how it was used, and what was looked at before it was put on.
 *
 * Nobody runs a skill from here. An employee who has it uses it inside work, under the rights of whoever asked.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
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

const holders = computed(() => (skill.value?.holders ?? []).map((one) => ({ ...one, who: { id: `d${one.deployment}`, being: 'ai', ...one, to: `/workforce/employees/${one.deployment}` } })));
</script>

<template>
  <WorkforcePage :title="skill ? inLocale(skill, 'name', locale) : word('pages.skill')" :subtitle="skill ? inLocale(skill, 'purpose', locale) : null">
    <template v-if="skill && (mayPutOn || mayTurnOff)" #actions>
      <UiButton v-if="mayTurnOff" @click="turnOff(known)">{{ word('acts.turnOff') }}</UiButton>
      <UiButton v-if="mayPutOn" variant="primary" @click="putOn([known])">{{ word('acts.putOn') }}</UiButton>
    </template>

    <RecordState :resource="here" :title="word('page.notThere')" :body="word('page.notThereBody')">
      <div class="parts">
        <WorkforceRegion :title="word('here.title')"><SkillStands :skill="skill" /></WorkforceRegion>
        <WorkforceRegion :title="word('terms.title')" :subtitle="word('terms.note')"><SkillTerms :skill="skill" /></WorkforceRegion>
        <WorkforceRegion :title="word('holders.title')" :is-empty="() => holders.length === 0" :empty="word('holders.none')" :subtitle="word('holders.how')">
          <template #actions><OpenableLink class="ask" to="/workforce/work">{{ word('holders.toWork') }}</OpenableLink></template>
          <ul class="holders">
            <li v-for="one in holders" :key="one.deployment">
              <WhoLine :who="one.who" />
              <StateMark of="deployment" :state="one.state" :why="one.is_older ? word('holders.older', { n: one.version, now: skill.version }) : null" />
            </li>
          </ul>
        </WorkforceRegion>
        <WorkforceRegion :title="word('uses.title')"><SkillUses :uses="skill.uses" /></WorkforceRegion>
        <WorkforceRegion :title="word('versions.title')" :subtitle="word('versions.note')" :resource="shared" :rows="2"><SkillVersions v-if="known" :skill="known" /></WorkforceRegion>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); }
.holders { list-style: none; margin: 0; padding: 0; }
.holders li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.holders li:last-child { border-block-end: 0; }
.ask { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
</style>
