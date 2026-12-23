<script setup>
/*
 * What people have decided about one source: whether it may be quoted, whether this platform may
 * read it, and who is told when it changes. Three separate permissions, and three separate acts.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api, legalWork } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, calledApart } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    source: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();

/** What may be decided next, by how it stands. */
const NEXT = { proposed: ['accepted', 'rejected'], accepted: ['retired'], rejected: ['accepted'], retired: ['accepted'] };

const rows = computed(() => {
    const { source } = props;
    const { fetch_allowed: allowed, fetch_host: host, access } = source;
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
            // What would be refused is not offered: a source nobody accepted, a service without credentials.
            acts: auth.can('legal.manage_settings') && !locked && (allowed || source.is_citable) ? [{ key: allowed ? 'stop' : 'allow', label: t(`legal.source.${allowed ? 'stop' : 'allow'}`) }] : [],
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
function start(act) {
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
          <span v-if="row.note" class="care__note"><bdi>{{ row.note }}</bdi></span>
        </dd>
        <dd v-if="row.acts.length > 0" class="care__acts">
          <UiButton v-for="act in row.acts" :key="act.key" size="sm" @click="start(act.key)">{{ act.label }}</UiButton>
        </dd>
      </div>
    </dl>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.care { margin: 0; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); font-size: 14px; line-height: 1.7; }
.care__row { display: grid; gap: 4px 20px; padding: 12px 16px; }
.care__row + .care__row { border-block-start: 1px solid var(--border); }
.care dt { color: var(--text-muted); }
.care dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.care__note { display: block; font-size: 13px; color: var(--text-muted); }
.care__acts { display: flex; flex-wrap: wrap; gap: 8px; }
@media (min-width: 720px) {
    .care__row { grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) auto; align-items: center; min-height: 58px; }
}
</style>
