<script setup>
/*
 * Opening the way back into a colleague's account: whose, how they were checked, and why.
 *
 * What stands against the person, and whether somebody else has to agree, is said as soon as they are
 * chosen and not after the rest was filled in.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../legal/ActForm.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import { ApiError } from '../../api/client.js';
import { recoveries as api } from '../../api/endpoints.js';
import { useI18n } from '../../i18n/index.js';
import { useStrongAct } from '../../composables/useStrongAct.js';
import { word } from '../../lib/recoveries.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** `options` and `words` of the list's answer. */
    meta: { type: Object, required: true },
    /** Whom somebody already chose on another page, as the list of people describes them. */
    person: { type: Object, default: null },
});
const emit = defineEmits(['close', 'opened']);

const { t, locale } = useI18n();
const strongly = useStrongAct();

/** Everybody found while the form is open, by number. */
const found = ref(new Map());
const chosen = ref(null);

watch(() => props.open, (open) => {
    if (!open) return;
    found.value = new Map(props.person ? [[props.person.id, props.person]] : []);
    chosen.value = props.person;
}, { immediate: true });

const LEAST_LETTERS = 2;

async function search(words) {
    if (words.length < LEAST_LETTERS) return null;
    const people = (await api.people({ q: words })).data;
    people.forEach((one) => found.value.set(one.id, one));

    return people.map((one) => ({ value: one.id, label: one.name, note: one.signs_in_as }));
}

const offered = (words) => words.map((one) => ({ value: one.code, label: word(one, locale.value) }));

const fields = computed(() => {
    const { options, words } = props.meta;
    const long = (key) => ({ key, type: 'long', required: true, label: t(`recovery.form.${key}`), hint: t(`recovery.form.${key}Hint`, { n: words.least }) });

    return [
        { key: 'user_id', type: 'pick', required: true, label: t('recovery.form.who'), search, options: props.person ? [{ value: props.person.id, label: props.person.name }] : [] },
        { key: 'identity_method', type: 'choice', required: true, label: t('recovery.form.method'), options: offered(options.methods) },
        {
            key: 'identity_channel',
            type: 'choice',
            required: true,
            wide: true,
            label: t('recovery.form.channel'),
            hint: t('recovery.form.channelHint'),
            // Nobody sees a paper over the telephone.
            options: ({ identity_method: method }) => offered(options.channels.filter(({ code }) => !(method === 'identity_document' && code === 'known_number'))),
        },
        long('identity_checked'),
        long('reason'),
        {
            key: 'password_mode',
            type: 'choice',
            required: true,
            wide: true,
            label: t('recovery.form.password'),
            start: 'confirm',
            hint: chosen.value?.must_confirm_password ? t('recovery.form.ownerPassword') : null,
            options: () => offered(options.password_modes.filter(({ code }) => !(chosen.value?.must_confirm_password && code === 'set'))),
        },
    ];
});

const held = computed(() => (props.person ? { user_id: props.person.id } : {}));

const stands = computed(() => (chosen.value?.problems ?? []).map((one) => word(one, locale.value)));
const because = computed(() => (stands.value.length > 0 ? [] : (chosen.value?.second_person_because ?? []).map((one) => word(one, locale.value))));

const typed = (values) => { chosen.value = found.value.get(values.user_id) ?? null; };

/** What the form already says is not asked of the server again, which would write the attempt down. */
function send(body) {
    if (stands.value.length > 0) throw new ApiError(422, { details: chosen.value.problems });

    return strongly(() => api.open(body));
}
</script>

<template>
  <ActForm
    :open="open"
    :title="t('recovery.open')"
    :body="t('recovery.form.body')"
    :action="t('recovery.form.send')"
    :fields="fields"
    :held="held"
    :send="send"
    @typed="typed"
    @done="emit('opened', $event)"
    @close="emit('close')"
  >
    <RefusalNote :reasons="stands" />
    <div v-if="because.length > 0" class="second" role="status">
      <p class="second__title">{{ t('recovery.form.second') }}</p>
      <ul><li v-for="reason in because" :key="reason">{{ reason }}</li></ul>
    </div>
  </ActForm>
</template>

<style scoped>
.second {
    padding: 10px 14px;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text);
    background: var(--warning-tint);
    border: 1px solid color-mix(in srgb, var(--warning) 28%, transparent);
    border-radius: var(--radius-md);
}
.second p, .second ul { margin: 0; }
.second ul { padding-inline-start: 18px; color: var(--text-muted); }
.second__title { font-weight: 600; }
</style>
