<script setup>
/*
 * What people have decided about one source: whether it may be quoted, whether this platform may
 * read it, and who is told when it changes. Three separate permissions, and three separate acts.
 *
 * One that may be read is read at its hour, or now where somebody asks.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api, legalWork } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, calledApart } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    source: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();

/** A reading somebody asked for that is still to come, or never came. */
const asked = computed(() => {
    const { asked: one } = props.source.reading;

    return one && [said(one, locale.value), one.by && t('legal.source.readAskedBy', { name: asWritten(one.by), when: formatDateTime(one.at, locale.value) })].filter(Boolean).join(' ');
});

/** What may be decided next, by how it stands. */
const NEXT = { proposed: ['accepted', 'rejected'], accepted: ['retired'], rejected: ['accepted'], retired: ['accepted'] };

const rows = computed(() => {
    const { source } = props;
    const { fetch_allowed: allowed, fetch_host: host, access, reading } = source;
    const locked = access.code === 'credentials';

    return [
        {
            key: 'standing',
            label: t('legal.source.standing'),
            value: said(source.worded.review_state, locale.value),
            note: source.review_note,
            acts: auth.can('legal.approve_rules') ? NEXT[source.review_state].map((state) => ({ key: state, label: t(`legal.source.review.${state}`) })) : [],
        },
        host && {
            key: 'network',
            label: t('legal.source.network'),
            value: locked ? said(access, locale.value) : allowed ? t('legal.source.networkAllowed', { host: asWritten(host) }) : t('legal.source.networkClosed'),
            // That nobody allowed it is the line above. What the server itself still lacks is not.
            note: allowed && reading.why_not ? said(reading.why_not, locale.value) : asked.value,
            // What would be refused is not offered: a source nobody accepted, a service without credentials.
            acts: [
                auth.can('legal.manage_jurisdictions') && !reading.why_not && !reading.is_under_way && { key: 'read', label: t('legal.source.readNow') },
                auth.can('legal.manage_settings') && !locked && (allowed || source.is_citable) && { key: allowed ? 'stop' : 'allow', label: t(`legal.source.${allowed ? 'stop' : 'allow'}`) },
            ].filter(Boolean),
        },
        {
            key: 'reader',
            label: t('legal.source.reader'),
            value: source.reader ? asWritten(source.reader.name) : t('legal.source.nobody'),
            acts: auth.can('legal.manage_jurisdictions') ? [{ key: 'reader', label: t('legal.source.nameReader') }] : [],
        },
    ].filter(Boolean);
});

/** Whoever is told of a change decides what becomes of it, so only they can be named. */
const people = useResource((signal) => legalWork.holders({ kind: 'source_review' }, signal));

const doing = ref(null);
const { busy, refusals, run } = useAct();
/** Reading changes nothing and asks nothing, so it is done where it is pressed. */
async function readNow() {
    if (await run(() => api.readNow(props.source.id))) emit('changed');
}
function start(act) {
    if (act === 'read') return readNow();
    if (act === 'reader') people.load();
    doing.value = act;
}

const form = computed(() => {
    const { source } = props;
    const act = doing.value;
    if (!act) return null;

    if (act === 'reader') {
        return {
            title: t('legal.source.nameReader'),
            action: t('app.save'),
            body: t('legal.source.nameReaderBody'),
            fields: [{ key: 'user_id', type: 'choice', wide: true, label: t('legal.source.person'), placeholder: t('legal.source.nobody'), options: (people.data.value?.data ?? []).map((person) => ({ value: String(person.id), label: calledApart(person) })) }],
            held: { user_id: source.reader ? String(source.reader.id) : '' },
            send: ({ user_id: person }) => api.nameReader(source.id, person ? Number(person) : null),
        };
    }

    if (act === 'allow' || act === 'stop') {
        return {
            title: t(`legal.source.${act}`),
            action: t(`legal.source.${act}`),
            body: t(`legal.source.${act}Body`, { host: asWritten(source.fetch_host) }),
            send: () => api.allowReading(source.id, act === 'allow'),
        };
    }

    return {
        title: t(`legal.source.review.${act}`),
        action: t(`legal.source.review.${act}`),
        fields: [{ key: 'note', type: 'long', label: t('legal.source.note') }],
        send: (body) => api.review(source.id, { review_state: act, ...body }),
    };
});
</script>

<template>
  <PageSection :title="t('legal.source.care')">
    <dl class="care">
      <div v-for="row in rows" :key="row.key" class="care__row">
        <dt>{{ row.label }}</dt>
        <dd>
          {{ isolateFigures(row.value) }}
          <span v-if="row.note" class="care__note"><bdi>{{ isolateFigures(row.note) }}</bdi></span>
        </dd>
        <dd v-if="row.acts.length > 0" class="care__acts">
          <UiButton v-for="act in row.acts" :key="act.key" size="sm" :disabled="busy && act.key === 'read'" @click="start(act.key)">{{ act.label }}</UiButton>
        </dd>
      </div>
    </dl>
    <RefusalNote :reasons="refusals" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.care { margin: 0; background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.care__row { display: grid; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); }
.care__row + .care__row { border-block-start: 1px solid var(--border); }
.care dt { color: var(--text-muted); }
.care dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.care__note { display: block; font-size: var(--type-1); color: var(--text-muted); }
.care__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (min-width: 720px) {
    .care__row { grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) auto; align-items: center; min-height: 58px; }
}
</style>
