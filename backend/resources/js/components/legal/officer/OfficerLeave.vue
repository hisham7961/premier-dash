<script setup>
/*
 * Whether the legal officer works for this entity, on whose authority and when next, and the way to let
 * it, change that, have it work now, or stop it.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import ActForm from '../ActForm.vue';
import FigureText from '../../ui/FigureText.vue';
import LeadArea from '../../layout/LeadArea.vue';
import Tile from '../../layout/Tile.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import { legalOfficer as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { heldLeave, isAlone, leaveFields } from '../../../lib/legalOfficer.js';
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
/** What that run read, made and moved on, as far as it did. */
const sums = computed(() => ['read', 'made', 'moved'].map((key) => ({ key, label: t(`legal.officer.runs.${key}`), n: last.value[key] })).filter(({ n }) => n > 0));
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
  <!-- It was never let work here: the sentence, what comes before it can, and the one act that begins it. -->
  <StateBlock v-if="leave === null" state="empty" leads :title="headline" :body="why" :retryable="false">
    <UiButton v-if="meta.may_give_leave" variant="primary" @click="ask('leave')">{{ t('legal.officer.leave.give') }}</UiButton>
  </StateBlock>
  <LeadArea v-else :label="t('legal.officer.leave.label')" :statement="headline" :finding="why">
    <template v-if="notes.length > 0" #change><ul class="notes"><li v-for="note in notes" :key="note">{{ isolateFigures(note) }}</li></ul></template>
    <template v-if="meta.may_give_leave" #foot>
      <div class="acts">
        <template v-if="stands">
          <UiButton variant="secondary" @click="ask('now')">{{ t('legal.officer.leave.now') }}</UiButton>
          <UiButton variant="ghost" @click="ask('leave')">{{ t('legal.officer.leave.change') }}</UiButton>
          <UiButton variant="ghost" @click="ask('end')">{{ t('legal.officer.leave.end') }}</UiButton>
        </template>
        <UiButton v-else variant="primary" @click="ask('leave')">{{ t('legal.officer.leave.give') }}</UiButton>
      </div>
    </template>

    <template #beside>
      <Tile :title="t('legal.officer.last.label')" :to="last?.to ?? null" hue="sky">
        <p v-if="last === null" class="last__none">{{ t('legal.officer.last.none') }}</p>
        <div v-else class="last">
          <p class="last__when big"><bdi>{{ formatDateTime(last.started_at, locale) }}</bdi></p>
          <p class="last__state">{{ said(last.state, locale) }}</p>
          <p v-if="last.late_since">{{ isolateFigures(t('legal.officer.runs.late', { date: formatDate(last.late_since, locale) })) }}</p>
          <p v-if="last.why">{{ isolateFigures(said(last.why, locale)) }}</p>
          <dl v-if="sums.length > 0" class="last__sums"><div v-for="one in sums" :key="one.key"><dt>{{ one.label }}</dt><dd class="big"><FigureText :value="one.n" kind="count" /></dd></div></dl>
        </div>
      </Tile>
    </template>
  </LeadArea>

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
.area--plain :deep(> .gripping__beside > .tile) { flex: 1 1 auto; }
.notes { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; line-height: var(--leading-body); }
.last { display: grid; align-content: space-between; gap: var(--space-2); block-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); }
.last p, .last__none { margin: 0; }
.last__when { font-size: var(--type-4); line-height: var(--leading-head); }
.last__state { font-weight: var(--weight-name); }
.last__sums { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; }
.last__sums dd { margin: 0; font-size: var(--figure-middle); }
</style>
