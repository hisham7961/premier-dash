<script setup>
/*
 * Who has room: every AI employee at work, under how many tasks more each of them takes. So the number is said once for all who share it, and a
 * name stands by itself with what lies on its table: a filled place for a task under way, a disc for one that waits. Pressed, what they can do
 * opens under their own, with the way to their page.
 */
import { computed, ref, useId } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { pageOfEmployee } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `employees` of `GET costs/load`. */
    employees: { type: Array, required: true },
});
const { t, locale } = useI18n();
const id = useId();
const say = (key, words) => t(`workforce.cost.load.${key}`, words);
const MOST = 6;
const count = (value) => formatNumber(value, { locale: locale.value });
const chosen = ref(null);
const rows = computed(() => props.employees.map((one) => {
    const name = inLocale(one, 'name', locale.value) ?? '';
    const [, called = name, work = null] = /^([^،,]+)[،,]\s*(.+)$/.exec(name) ?? [];

    return {
        ...one, name, called, work, who: { id: `d${one.deployment}`, being: 'ai', name: one.name, name_ar: one.name_ar },
        says: inOneLine([one.running > 0 ? `${say('running')} ${count(one.running)}` : null, one.waiting > 0 ? `${say('queue')} ${count(one.waiting)}` : null], locale.value),
        can: one.skills.map((skill) => inLocale(skill, 'name', locale.value) ?? t('workforce.cost.unnamed')),
    };
}).sort((one, other) => (other.running + other.waiting) - (one.running + one.waiting)));
/** Whoever has most room comes first, and whoever has none last. */
const groups = computed(() => [...new Set(rows.value.map(({ free }) => Math.max(0, free)))].sort((one, other) => other - one)
    .map((free) => ({ free, ones: rows.value.filter((one) => Math.max(0, one.free) === free) }))
    .map((group) => ({ ...group, open: group.ones.find(({ deployment }) => deployment === chosen.value) ?? null })));
const isMarked = computed(() => ({ queue: rows.value.some(({ waiting }) => waiting > 0), running: rows.value.some(({ running }) => running > 0) }));
</script>

<template>
  <div class="room">
    <section v-for="group in groups" :key="group.free" class="room__group" :class="{ 'room__group--full': group.free === 0 }" :aria-label="group.free > 0 ? `${say('free')} ${count(group.free)}` : say('full')">
      <h3 class="room__head"><template v-if="group.free > 0">{{ say('free') }} <b>{{ count(group.free) }}</b></template><template v-else>{{ say('full') }}</template></h3>
      <ul class="room__ones">
        <li v-for="one in group.ones" :key="one.deployment">
          <button type="button" :aria-expanded="chosen === one.deployment" :aria-controls="chosen === one.deployment ? `${id}${group.free}` : null" :class="{ 'is-on': chosen === one.deployment }" @click="chosen = chosen === one.deployment ? null : one.deployment">
            <WhoFace :who="one.who" :size="36" />
            <span class="room__who"><b><bdi>{{ one.called }}</bdi></b>{{ ' ' }}<small v-if="one.work"><bdi>{{ one.work }}</bdi></small>{{ ' ' }}<StateMark v-if="one.state !== 'active'" of="deployment" :state="one.state" /><span class="sr-only">{{ one.says }}</span></span>
            <span v-if="one.running + one.waiting > 0" class="room__places" aria-hidden="true"><i v-for="n in Math.min(MOST, one.running)" :key="`r${n}`" class="is-full" /><i v-for="n in Math.min(MOST, one.waiting)" :key="`w${n}`" class="is-waiting" /></span>
          </button>
        </li>
      </ul>
      <div v-if="group.open" :id="`${id}${group.free}`" class="room__told">
        <p class="room__name"><b><bdi>{{ group.open.name }}</bdi></b><span v-if="group.open.says">{{ group.open.says }}</span><OpenableLink :to="pageOfEmployee(group.open.deployment)">{{ say('toEmployee') }}</OpenableLink></p>
        <h4>{{ say('skills') }}</h4>
        <ul v-if="group.open.can.length > 0" class="room__skills"><li v-for="(skill, n) in group.open.can" :key="n">{{ skill }}</li></ul>
        <p v-else>{{ say('noSkills') }}</p>
      </div>
    </section>
    <p v-if="isMarked.queue || isMarked.running" class="room__key"><span v-if="isMarked.running"><i class="is-full" />{{ say('running') }}</span><span v-if="isMarked.queue"><i class="is-waiting" />{{ say('queue') }}</span></p>
  </div>
</template>

<style scoped>
.room { container-type: inline-size; display: grid; gap: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.room p { margin: 0; }
.room__group { display: grid; grid-template-columns: 132px minmax(0, 1fr); gap: var(--space-2) var(--space-5); align-items: start; }
.room__head { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.room__head b { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.room__ones { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 216px), 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.room button { display: flex; align-items: center; gap: var(--space-3); inline-size: 100%; block-size: 100%; min-block-size: 56px; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); font: inherit; text-align: start; color: inherit; background: none; cursor: pointer; }
.room button:hover { background: var(--up); }
.room button.is-on { color: var(--on-bone); background: var(--bone); }
.room__who { display: grid; flex: 1 1 auto; min-inline-size: 0; line-height: var(--leading-head); }
.room__who b { font-size: var(--type-2); font-weight: var(--weight-name); }
.room__who small { font-size: var(--type-1); color: var(--text-3); overflow-wrap: break-word; }
.room .is-on small, .room .is-on :deep(.chip) { color: inherit; }
.room__places { display: flex; flex-wrap: wrap; justify-content: end; gap: var(--space-1); max-inline-size: 64px; }
.room i { box-sizing: border-box; flex: none; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); }
.room .is-full { border-radius: var(--corner-mark); background: var(--sky-hue); }
.room .is-waiting { background: var(--amber-hue); }
.room__told { grid-column: 2; display: grid; gap: var(--space-2); padding: var(--space-4); border-radius: var(--corner-inner); background: var(--up); }
.room__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); }
.room__name b { font-size: var(--type-3); font-weight: var(--weight-name); }
.room__told h4 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.room__skills { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.room__key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); color: var(--text-3); }
.room__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
@container (max-width: 660px) {
    .room__group { grid-template-columns: minmax(0, 1fr); }
    .room__told { grid-column: 1; }
    .room__ones { grid-template-columns: repeat(2, minmax(min-content, 1fr)); }
    .room__who { min-inline-size: min-content; }
    .room__who :deep(.chip) { white-space: normal; }
    .room button { gap: var(--space-2); padding-inline: var(--space-1); }
    .room__places { max-inline-size: 16px; }
}
</style>
