<script setup>
/*
 * A new authenticator, ready to be added: the picture an app reads from another screen, and for the
 * device this is read on the key itself and a link that hands it to the app.
 */
import { computed } from 'vue';
import CopyButton from '../CopyButton.vue';
import QrPicture from './QrPicture.vue';

const props = defineProps({
    /** The server's answer: `secret`, `otpauth_uri` and `qr_svg`. */
    enrolment: { type: Object, required: true },
    /** `(name) => string` for `scan`, `picture`, `key`, `keyHint`, `copyKey`, `copied` and `openApp`. */
    say: { type: Function, required: true },
    heading: { type: String, default: 'h3' },
});

/** In fours, which is how somebody reads it over to another screen. */
const key = computed(() => props.enrolment.secret.match(/.{1,4}/g).join(' '));
</script>

<template>
    <div class="setup">
        <div class="setup__part">
            <component :is="heading" id="scan" class="t-label" tabindex="-1">{{ say('scan') }}</component>
            <QrPicture :svg="enrolment.qr_svg" :alt="say('picture')" />
        </div>
        <div class="setup__part">
            <component :is="heading" class="t-label">{{ say('key') }}</component>
            <p class="mono setup__key" dir="ltr">{{ key }}</p>
            <p class="t-body-sm setup__quiet">{{ say('keyHint') }}</p>
            <div class="setup__acts">
                <CopyButton :text="enrolment.secret" :label="say('copyKey')" :copied="say('copied')" />
                <a class="setup__app" :href="enrolment.otpauth_uri">{{ say('openApp') }}</a>
            </div>
        </div>
    </div>
</template>

<style scoped>
.setup { display: flex; flex-direction: column; gap: var(--space-4); }
.setup__part { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-2); }
.setup :is(h2, h3, p) { margin: 0; }
.setup :is(h2, h3):focus { outline: none; }
.setup__key {
    align-self: stretch;
    padding: var(--space-3) var(--space-3);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    font-size: var(--type-2);
    line-height: var(--leading-body);
    overflow-wrap: anywhere;
}
.setup__quiet { color: var(--text-muted); }
.setup__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.setup__app {
    padding-block: var(--space-2);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--brand-ink);
    text-decoration-line: underline;
}
</style>
