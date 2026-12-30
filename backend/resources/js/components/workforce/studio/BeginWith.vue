<script setup>
/*
 * The first question of taking somebody in: out of a role of the catalogue, a template of the office, like somebody here, a shared one, or
 * nothing. The five ways stand beside whom each of them offers, and the chosen one says what comes along with it.
 */
import { computed, ref } from 'vue';
import Colleague from './Colleague.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RoleChoice from './RoleChoice.vue';
import Piece from '../../layout/Piece.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoIs } from '../../../lib/workforce/studio.js';

/** Of the query of the page: `{ from: 'role:cfo', for }`. */
const emit = defineEmits(['choose']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.new.${key}`, values);
const api = useWorkforceApi();
const way = ref('role');
const WAYS = ['role', 'template', 'copy', 'shared', 'own'];
const ways = computed(() => WAYS.map((value) => ({ value, label: word(`ways.${value}`) })));
const own = (row, what = 'name') => inLocale(row, what, locale.value);

const roles = useWorkforceResource((ask) => ask('/studio/roles'));
const templates = useWorkforceResource((ask) => ask('/studio/templates'), { ready: () => way.value === 'template' });
const employees = useWorkforceResource((ask) => ask('/employees', { per_page: 100 }), { ready: () => way.value === 'copy' });
const shared = useWorkforceResource((ask) => ask('/employees/pool'), { ready: () => way.value === 'shared' });
/** An assistant belongs to one person, and is no pattern for another. */
const copied = computed(() => (employees.data.value?.data ?? []).filter(({ kind }) => kind !== 'personal'));

const dialog = useDialog((sent) => emit('choose', sent));
function role(one) {
    if (!one.for_one_person) return emit('choose', { from: `role:${one.key}` });

    return dialog.ask(async () => {
        const { data } = await api.get('/people/candidates');

        return {
            title: word('whose'), body: word('whoseBody'), action: word('goOn'),
            fields: [{ key: 'who', type: 'choice', label: word('whom'), options: data.map(({ id, name }) => ({ value: String(id), label: name })), required: true, wide: true }],
            send: ({ who }) => Promise.resolve({ from: `role:${one.key}`, for: who }),
        };
    });
}
/** What somebody has who is begun from nothing. */
const NOTHING = { skills: [], permissions: [], schedules: [] };
</script>

<template>
  <section class="with">
    <Piece class="with__ask ink" hue="ink">
      <p class="with__count">{{ word('of', { n: 1 }) }}</p>
      <h2>{{ word('whomToBegin') }}</h2>
      <div class="with__ways" role="group" :aria-label="word('whomToBegin')">
        <div v-for="one in ways" :key="one.value" class="with__way" :class="{ 'with__way--on on-signal': one.value === way }">
          <button type="button" :aria-pressed="one.value === way ? 'true' : 'false'" @click="way = one.value">{{ one.label }}</button><span v-if="one.value === way">{{ word(`why.${way}`) }}</span>
        </div>
      </div>
    </Piece>
    <WorkforceRegion v-if="way === 'role'" quiet :title="word('ways.role')" :resource="roles" :rows="8"><RoleChoice :roles="roles.data.value.data.roles" @choose="role" /></WorkforceRegion>
    <WorkforceRegion v-else-if="way === 'template'" quiet :title="word('ways.template')" :resource="templates" :is-empty="(answer) => answer.data.length === 0" :empty="word('noTemplates')">
      <ul class="with__all">
        <li v-for="one in templates.data.value.data" :key="one.id"><button type="button" @click="$emit('choose', { from: `template:${one.id}` })"><strong>{{ own(one, 'title') }}</strong><span>{{ own(one, 'about') ?? own(one.role) }}</span></button></li>
      </ul>
    </WorkforceRegion>
    <WorkforceRegion v-else-if="way === 'copy'" quiet :title="word('ways.copy')" :resource="employees" :is-empty="() => copied.length === 0" :empty="word('nobodyYet')">
      <ul class="with__all"><li v-for="one in copied" :key="one.id"><button type="button" @click="$emit('choose', { from: `copy:${one.id}` })"><WhoLine :who="whoIs(one)" plain /></button></li></ul>
    </WorkforceRegion>
    <WorkforceRegion v-else-if="way === 'shared'" quiet :title="word('ways.shared')" :resource="shared" :is-empty="(answer) => answer.data.length === 0" :empty="word('nobodyShared')">
      <ul class="with__all"><li v-for="one in shared.data.value.data" :key="one.id"><button type="button" @click="$emit('choose', { from: `shared:${one.id}` })"><WhoLine :who="whoIs(one)" plain /></button></li></ul>
    </WorkforceRegion>
    <Colleague v-else class="with__nobody" :who="{ being: 'ai' }" :terms="NOTHING"><UiButton variant="primary" @click="$emit('choose', { from: 'own' })">{{ word('beginBlank') }}</UiButton></Colleague>
    <LegalDialog :dialog="dialog" />
  </section>
</template>

<style scoped>
.with { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); align-items: start; }
.with__ask { padding: var(--space-5); }
.with :is(p, h2) { margin: 0; line-height: var(--leading-body); }
.with__count { font-size: var(--type-1); color: var(--text-2); }
.with h2 { margin-block-end: var(--space-5); font-weight: var(--weight-lead); font-size: var(--figure-large); line-height: var(--leading-head); }
.with__ways { display: grid; gap: var(--space-1); min-width: 0; margin: 0 calc(var(--space-3) * -1); padding: 0; border: 0; }
.with__way { position: relative; display: grid; gap: var(--space-1); align-content: center; min-height: 48px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); line-height: var(--leading-body); cursor: pointer; }
.with__way button { padding: 0; border: 0; background: none; color: inherit; font: inherit; font-weight: var(--weight-name); text-align: start; cursor: pointer; outline: 0; }
.with__way button { position: static; }
.with__way button::after { content: ''; position: absolute; inset: 0; border-radius: var(--corner-inner); }
.with__way span { font-size: var(--type-1); color: var(--text-2); }
.with__way:hover { background: var(--up); }
.with__way--on, .with__way--on:hover { background: var(--lime); }
.with__way:has(:focus-visible) { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
.with__nobody { max-inline-size: 30rem; } .with__nobody :deep(.btn) { justify-self: start; }
.with__all { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: var(--space-1) var(--space-3); list-style: none; margin: 0; padding: 0; }
.with__all button { display: grid; gap: var(--space-1); width: 100%; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; line-height: var(--leading-body); text-align: start; cursor: pointer; }
.with__all button:hover { background: var(--up); }
.with__all button > span:not(.who) { font-size: var(--type-1); color: var(--text-2); }
@media (min-width: 1000px) { .with { grid-template-columns: 320px minmax(0, 1fr); } .with__ask { position: sticky; inset-block-start: calc(var(--frame-bar) + var(--space-6)); } }
</style>
