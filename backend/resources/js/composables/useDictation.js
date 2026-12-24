/*
 * A question spoken instead of typed: recorded here, put into words by the model the owner approved for it,
 * and written into the box for its reader to check. It is never asked by itself.
 *
 * Whether the microphone is offered at all is the page's to know: `mayListen`.
 */
import { computed, onBeforeUnmount, ref, shallowRef } from 'vue';
import { conversations as api } from '../api/endpoints.js';
import { reasonOf } from '../lib/refusals.js';
import { elapsed, record, recordingName } from '../lib/voice.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const MOST_SECONDS = 120;

/**
 * @param {import('vue').Ref<string>} question the box the words go into
 * @param {object} options
 * @param {import('vue').Ref<boolean>} options.mayListen
 * @param {() => number|null|undefined} [options.maxSeconds] how long one may be, as the server says
 */
export function useDictation(question, { mayListen, maxSeconds = () => null }) {
    const { t, locale } = useI18n();
    const ui = useUiStore();

    const listening = ref(false);
    const transcribing = ref(false);
    const level = ref(0);
    const seconds = ref(0);
    /** Set after any transcript, because the caution to read it applies to every one of them. */
    const transcribed = ref(false);
    const heardAs = ref(null);
    const recorder = shallowRef(null);
    let left = false;

    function forget() {
        transcribed.value = false;
        heardAs.value = null;
    }

    /** Start recording, having asked for the microphone. */
    async function listen() {
        if (!mayListen.value || listening.value || transcribing.value) return;

        forget();
        seconds.value = 0;
        level.value = 0;
        const most = maxSeconds() ?? MOST_SECONDS;

        try {
            const handle = await record({
                maxSeconds: most,
                onLevel: (value) => { level.value = value; },
                onTick: (now) => {
                    seconds.value = now;
                    // The recorder stops itself at the ceiling; this is the screen catching up.
                    if (now >= most) stop();
                },
            });
            // The page was left while the browser still asked. A microphone nobody is looking at is let go.
            if (left) return void handle.cancel();
            recorder.value = handle;
            listening.value = true;
        } catch (error) {
            recorder.value = null;
            ui.toast(t(['NotAllowedError', 'SecurityError'].includes(error?.name) ? 'assistant.speakDenied' : 'assistant.speakNoMicrophone'), 'warning');
        }

        return undefined;
    }

    function release() {
        const handle = recorder.value;
        recorder.value = null;
        listening.value = false;
        level.value = 0;

        return handle;
    }

    /** Stop, upload, and put the words in the box for the reader to check. */
    async function stop() {
        const handle = release();
        if (!handle) return;

        const failed = () => ui.toast(t('assistant.speakFailed'), 'warning');
        const recording = await handle.stop().catch(() => null);
        if (!recording?.blob?.size) return failed();

        transcribing.value = true;

        try {
            const { data } = await api.transcribe(recording.blob, recordingName(recording.extension), { language: locale.value, seconds: recording.seconds });
            const heard = String(data?.text ?? '').trim();
            if (!heard) return failed();

            // Appended rather than replacing: somebody who typed half a question and spoke the rest keeps both.
            question.value = question.value.trim() ? `${question.value.trim()} ${heard}` : heard;

            // Another language than the one asked for is the reader's clue that it misheard the whole thing.
            const reported = String(data?.language ?? '').toLowerCase();
            transcribed.value = true;
            heardAs.value = reported && !reported.startsWith(locale.value === 'ar' ? 'ar' : 'en') ? data.language : null;
        } catch (error) {
            ui.toast(reasonOf(error, t('assistant.speakFailed'), 'recording'), 'warning');
        } finally {
            transcribing.value = false;
        }

        return undefined;
    }

    /** Throw the recording away. Nothing is uploaded and nothing reaches the box. */
    async function cancel() {
        const handle = release();
        seconds.value = 0;
        await handle?.cancel();
    }

    onBeforeUnmount(() => {
        left = true;
        cancel();
    });

    return {
        listening, transcribing, transcribed, level, listen, stop, cancel, forget,
        clock: computed(() => elapsed(seconds.value)),
        /** The other language it was heard in, isolated because it is a foreign word in the sentence. */
        heardOther: computed(() => {
            const said = String(heardAs.value ?? '');

            return said ? `\u2068${said.charAt(0).toUpperCase()}${said.slice(1)}\u2069` : '';
        }),
    };
}
