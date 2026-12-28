<script setup>
/* The sources that can tell by themselves, each with its address where it has one: how it stands, when a message last came, and what was turned away. */
import { ref } from 'vue';
import EnterThere from './EnterThere.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { DOOR, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ doors: { type: Array, required: true }, days: { type: Number, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
const api = useEnterpriseApi();
const dialog = useDialog(() => emit('changed'));
const at = (given) => formatDateTime(given, locale.value);
/** Shown once and held nowhere: gone as soon as it is closed. */
const made = ref(null);
const show = ({ data }) => { if (data.address || data.secret) made.value = data; emit('changed'); };

const make = ({ source }) => dialog.ask({ title: word('makeTitle', { source: source.name }), action: word('make'), body: word('makeMeans'), said: null, send: () => api.post(`/sources/${source.id}/hook`), after: show }, `make-${source.id}`);
const secret = ({ source, hook, secret_by: by }) => dialog.ask({
    title: word('secretTitle', { source: source.name }), action: word('secret'), body: hook.state.code === 'waits' ? null : word('secretMeans'), said: word('secretDone'), held: { known: false },
    fields: [
        ...(by === 'theirs' ? [{ key: 'secret', type: 'password', autocomplete: 'off', required: true, label: word('secretGiven'), hint: word('secretGivenHint'), wide: true }] : []),
        ...(hook.state.code === 'waits' ? [] : [{ key: 'known', type: 'yes_no', required: true, label: word('known'), hint: word('knownHint') }]),
    ],
    send: (body) => api.put(`/hooks/${hook.id}/secret`, { secret: body.secret ?? null, is_known_to_others: [true, 'true', 'yes', 1, '1'].includes(body.known), lock_version: hook.lock_version }), after: show,
});
const HOW = { pause: 'paused', open: 'open', close: 'closed' };
const DONE = { pause: 'paused', open: 'opened', close: 'closed' };
const move = ({ source, hook }, act) => dialog.ask({
    title: `${word(act)}: ${source.name}`, action: word(act), body: act === 'open' ? null : word(`${act}Means`), danger: act === 'close', said: word(DONE[act]),
    send: () => api.put(`/hooks/${hook.id}/state`, { state: HOW[act], lock_version: hook.lock_version }),
});
const acts = (door) => ['pause', 'open', 'close'].filter((act) => door.hook?.may.includes(act));
const refused = (one) => [`${say(one, locale.value)}: ${formatNumber(one.times, { locale: locale.value })}`, one.off_by ? word('offBy', { n: formatNumber(Math.round(one.off_by / 60), { locale: locale.value }) }) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
</script>

<template>
  <NothingYet v-if="doors.length === 0" :text="word('doorsNone')" />
  <ul v-else class="doors">
    <li v-for="door in doors" :key="door.source.id">
      <div class="doors__head">
        <h3><bdi>{{ door.source.name }}</bdi></h3>
        <StatusChip v-if="door.hook" :tone="DOOR[door.hook.state.code]" :label="say(door.hook.state, locale)" />
        <span v-else class="quiet">{{ word('noDoor') }}</span>
        <span class="doors__acts">
          <UiButton v-if="door.may.includes('make')" size="sm" :aria-label="word('makeTitle', { source: door.source.name })" @click="make(door)">{{ word('make') }}</UiButton>
          <UiButton v-if="door.hook?.may.includes('secret')" size="sm" :variant="door.hook.state.code === 'waits' ? 'primary' : 'ghost'" :aria-label="word('secretTitle', { source: door.source.name })" @click="secret(door)">{{ word('secret') }}</UiButton>
          <UiButton v-for="act in acts(door)" :key="act" size="sm" variant="ghost" :aria-label="`${word(act)}: ${door.source.name}`" @click="move(door, act)">{{ word(act) }}</UiButton>
        </span>
      </div>
      <p class="quiet">{{ word('tells') }}: {{ formatList(door.tells.map((one) => say(one, locale)), locale) }}</p>
      <template v-if="door.hook">
        <p class="quiet">{{ word('last') }}: {{ door.hook.last_at ? at(door.hook.last_at) : word('never') }}{{ locale === 'ar' ? '، ' : ', ' }}{{ word('ends') }} <bdi class="mono">{{ door.hook.ends_with }}</bdi></p>
        <p v-if="door.hook.before_until" class="quiet">{{ isolateFigures(word('until', { at: at(door.hook.before_until) })) }}</p>
        <p v-if="door.hook.why_not" class="warn">{{ say(door.hook.why_not, locale) }}</p>
        <p v-if="door.hook.is_quiet" class="warn">{{ word('quiet') }}</p>
        <div v-if="door.hook.refused.length > 0" class="quiet"><span>{{ isolateFigures(word('refused', { n: days })) }}</span><ul class="refused"><li v-for="one in door.hook.refused" :key="one.code">{{ isolateFigures(refused(one)) }}</li></ul></div>
      </template>
    </li>
  </ul>
  <LegalDialog :dialog="dialog" />
  <EnterThere :made="made" @close="made = null" />
</template>

<style scoped>
.doors { margin: 0; padding: 0 var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.doors > li { padding: var(--space-4) 0; }
.doors > li + li { border-block-start: 1px solid var(--border); }
.doors__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-1); }
.doors__head h3 { margin: 0; font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.doors__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-inline-start: auto; }
.quiet { margin: 0; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.warn { margin: var(--space-1) 0; color: var(--warning-text); font-size: var(--type-1); line-height: var(--leading-body); }
.mono { font-family: var(--font-mono, monospace); font-size: var(--type-1); }
.refused { margin: 0; padding-inline-start: var(--space-4); }
</style>
