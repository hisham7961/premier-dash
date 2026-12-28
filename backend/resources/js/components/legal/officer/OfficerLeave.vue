<script setup>
/*
 * Whether the legal officer works for this entity, on whose authority and when next, and the way to let
 * it, change that, have it work now, or stop it.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import ActForm from '../ActForm.vue';
import StandingLead from '../StandingLead.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { legalOfficer as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { heldLeave, isAlone, leaveFields, RUN_TONES } from '../../../lib/legalOfficer.js';
import { turnOf } from '../../../lib/legalWork.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    entity: { type: Number, required: true },
    /** `{ leave, last_run }` and its meta, from the server. */
    standing: { type: Object, required: true },
    meta: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();

const leave = computed(() => props.standing.leave);
const stands = computed(() => leave.value?.stands === true);
const last = computed(() => props.standing.last_run);
const day = (at) => formatDate(at, locale.value);

const headline = computed(() => {
    if (stands.value) return turnOf(leave.value, { t, locale: locale.value });

    return t(leave.value === null ? 'legal.officer.leave.none' : 'legal.officer.leave.over');
});

const why = computed(() => {
    if (leave.value === null) return t('legal.officer.leave.noneBody');
    if (stands.value) return null;

    const { ended_by: by, ended_at: at } = leave.value;

    return by === null ? t('legal.officer.leave.overBodyPlain', { date: day(at) }) : t('legal.officer.leave.overBody', { name: asWritten(by.name), date: day(at) });
});

const notes = computed(() => {
    if (!stands.value) return [];

    const { next_at: next, zone, given_by: by, given_at: at, operations } = leave.value;
    const all = props.meta.operations.filter(isAlone).length;

    return [
        next && t('legal.officer.leave.next', { when: formatDateTime(next, locale.value, zone) }),
        by === null ? t('legal.officer.leave.whosePlain', { date: day(at) }) : t('legal.officer.leave.whose', { name: asWritten(by.name), date: day(at) }),
        operations.length >= all
            ? t('legal.officer.leave.all')
            : t('legal.officer.leave.some', { n: formatNumber(operations.length, { locale: locale.value }), all: formatNumber(all, { locale: locale.value }) }),
    ].filter(Boolean);
});

/* ── What may be done about it ─────────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
/** `leave`, `end` or `now`: the one dialog that is open. */
const asking = ref(null);
const ask = (what) => { forget(); asking.value = what; };

const fields = computed(() => leaveFields(props.meta, { t, locale: locale.value }));
const held = computed(() => heldLeave(leave.value, props.meta.operations));
const allow = (body) => api.allow(props.entity, { ...body, hour: Number(body.hour), weekday: body.weekday === undefined || body.weekday === null ? null : Number(body.weekday) });

async function tell(act, words) {
    if (!await run(act)) return;
    useUiStore().toast(t(`legal.officer.leave.${words}`), 'success');
    asking.value = null;
    emit('changed');
}
</script>

<template>
  <StandingLead :label="t('legal.officer.leave.label')" :standing="headline" :tone="leave !== null && !stands ? 'warning' : 'neutral'" :why="why" :notes="notes">
    <template #answer>
      <div v-if="meta.may_give_leave" class="acts">
        <template v-if="stands">
          <UiButton variant="secondary" @click="ask('now')">{{ t('legal.officer.leave.now') }}</UiButton>
          <UiButton variant="ghost" @click="ask('leave')">{{ t('legal.officer.leave.change') }}</UiButton>
          <UiButton variant="ghost" @click="ask('end')">{{ t('legal.officer.leave.end') }}</UiButton>
        </template>
        <UiButton v-else variant="primary" @click="ask('leave')">{{ t('legal.officer.leave.give') }}</UiButton>
      </div>
    </template>

    <template v-if="leave !== null" #default>
      <h3 class="last__name">{{ t('legal.officer.last.label') }}</h3>
      <p v-if="last === null" class="last__none">{{ t('legal.officer.last.none') }}</p>
      <template v-else>
        <p class="last__when"><bdi>{{ formatDateTime(last.started_at, locale) }}</bdi></p>
        <p v-if="last.late_since" class="last__why">{{ isolateFigures(t('legal.officer.runs.late', { date: formatDate(last.late_since, locale) })) }}</p>
        <StatusChip :tone="RUN_TONES[last.state.code]" :label="said(last.state, locale)" />
        <p v-if="last.why" class="last__why">{{ isolateFigures(said(last.why, locale)) }}</p>
        <p><router-link :to="last.to">{{ t('legal.officer.last.open') }}</router-link></p>
      </template>
    </template>
  </StandingLead>

  <ActForm
    :open="asking === 'leave'"
    :title="t(stands ? 'legal.officer.leave.changeTitle' : 'legal.officer.leave.giveTitle')"
    :action="t(stands ? 'app.save' : 'legal.officer.leave.give')"
    :body="t(stands ? 'legal.officer.leave.changeBody' : 'legal.officer.leave.giveBody')"
    size="lg"
    :fields="fields"
    :held="held"
    :send="allow"
    :said="t('legal.officer.leave.given')"
    @close="asking = null"
    @done="emit('changed')"
  />
  <ActDialog
    :open="asking === 'now'"
    :title="t('legal.officer.leave.nowTitle')"
    :action="t('legal.officer.leave.now')"
    :body="t('legal.officer.leave.nowBody')"
    size="sm"
    :busy="busy"
    :refusals="refusals"
    @close="asking = null"
    @done="tell(() => api.workNow(entity), 'begun')"
  />
  <ActDialog
    :open="asking === 'end'"
    :title="t('legal.officer.leave.endTitle')"
    :action="t('legal.officer.leave.end')"
    :body="t('legal.officer.leave.endBody')"
    danger
    size="sm"
    :busy="busy"
    :refusals="refusals"
    @close="asking = null"
    @done="tell(() => api.stop(entity), 'ended')"
  />
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
.last__name { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-muted); }
.last__when { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.last__none, .last__why { margin: var(--space-2) 0 0; line-height: var(--leading-body); color: var(--text-muted); }
p { margin: 0; }
p a { display: inline-block; margin-block-start: var(--space-2); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
