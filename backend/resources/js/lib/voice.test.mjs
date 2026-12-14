/*
 * Voice: what the browser is asked for, what it is never asked for, and what is spoken.
 *
 * The load-bearing claim of this module is a negative one — the audio does not go to the
 * browser's own recogniser, and therefore not to Google — which is checked here by asserting
 * that nothing in the module ever reaches for `SpeechRecognition`. The rest is the container
 * negotiation, the stream teardown, and which blocks of an answer are read aloud.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const {
    canRecord,
    canSpeak,
    elapsed,
    pickContainer,
    record,
    recordingName,
    speak,
    spokenText,
    stopSpeaking,
} = await import('./voice.js');

/** A fake MediaRecorder whose supported types are declared per test. */
function recorderClass(supported, log = []) {
    class FakeRecorder {
        static isTypeSupported(mime) {
            return supported.includes(mime);
        }

        constructor(stream, options) {
            this.stream = stream;
            this.options = options;
            this.state = 'inactive';
            log.push(['constructed', options?.mimeType ?? null]);
        }

        start(slice) {
            this.state = 'recording';
            log.push(['start', slice]);
        }

        stop() {
            this.state = 'inactive';
            this.ondataavailable?.({ data: { size: 1024 } });
            this.onstop?.();
        }
    }

    return FakeRecorder;
}

function fakeView({ supported = ['audio/webm;codecs=opus'], log = [], tracks } = {}) {
    const stopped = [];
    const made = tracks ?? [{ stop: () => stopped.push('a') }, { stop: () => stopped.push('b') }];
    const timers = new Set();

    return {
        stopped,
        timers,
        log,
        constraints: null,
        MediaRecorder: recorderClass(supported, log),
        Blob: class {
            constructor(parts, options) {
                this.parts = parts;
                this.type = options?.type;
                this.size = parts.reduce((total, part) => total + (part.size ?? 0), 0);
            }
        },
        navigator: {
            mediaDevices: {
                getUserMedia(constraints) {
                    this.asked = constraints;
                    view.constraints = constraints;

                    return Promise.resolve({ getTracks: () => made });
                },
            },
        },
        setInterval(fn, ms) {
            const id = { fn, ms };
            timers.add(id);

            return id;
        },
        clearInterval(id) {
            timers.delete(id);
        },
        requestAnimationFrame() {},
    };
}

let view;

test('the best container this browser supports is the one recorded in', () => {
    assert.equal(pickContainer(recorderClass(['audio/webm;codecs=opus'])).extension, 'webm');
    // Safari: no WebM at all. A hardcoded audio/webm would have recorded silence there.
    assert.equal(pickContainer(recorderClass(['audio/mp4'])).mime, 'audio/mp4');
    assert.equal(pickContainer(recorderClass(['audio/mp4'])).extension, 'mp4');
    // Opus in Ogg is preferred over mp4 when both are available: smaller for speech.
    assert.equal(
        pickContainer(recorderClass(['audio/ogg;codecs=opus', 'audio/mp4'])).mime,
        'audio/ogg;codecs=opus',
    );
});

test('a browser with MediaRecorder but no isTypeSupported still records', () => {
    class Bare {}

    assert.equal(pickContainer(Bare).extension, 'webm');
    assert.equal(pickContainer(Bare).mime, '');
});

test('recording needs a microphone, a recorder and a secure origin', () => {
    assert.equal(canRecord(undefined), false);
    assert.equal(canRecord({ navigator: {}, MediaRecorder: recorderClass([]) }), false);
    // getUserMedia is only exposed on a secure origin, so its absence is how plain HTTP looks.
    assert.equal(
        canRecord({ navigator: { mediaDevices: {} }, MediaRecorder: recorderClass(['audio/webm']) }),
        false,
    );
    assert.equal(canRecord(fakeView()), true);
});

test('a recording is captured, timed and handed back as a blob', async () => {
    view = fakeView();

    const ticks = [];
    const handle = await record({ view, onTick: (n) => ticks.push(n) });

    assert.equal(view.log[0][0], 'constructed');
    assert.equal(view.log[0][1], 'audio/webm;codecs=opus');
    // Timesliced, so a long recording arrives in pieces rather than as one allocation at stop.
    assert.deepEqual(view.log[1], ['start', 250]);

    // Two seconds of the clock, driven by hand.
    for (const timer of view.timers) {
        timer.fn();
        timer.fn();
    }

    assert.deepEqual(ticks, [1, 2]);

    const recording = await handle.stop();

    assert.equal(recording.extension, 'webm');
    assert.equal(recording.seconds, 2);
    assert.ok(recording.blob.size > 0);
});

test('echo cancellation and noise suppression are asked for, and nothing else is', async () => {
    view = fakeView();
    await record({ view });

    assert.deepEqual(view.constraints, {
        audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
    });
    // No video, ever. A spoken question is audio.
    assert.equal('video' in view.constraints, false);
});

test('every microphone track is stopped, so the browser indicator goes out', async () => {
    view = fakeView();

    const handle = await record({ view });
    await handle.stop();

    assert.deepEqual(view.stopped, ['a', 'b']);
    assert.equal(view.timers.size, 0, 'the clock was left running');
});

test('a cancelled recording keeps nothing and still releases the microphone', async () => {
    view = fakeView();

    const handle = await record({ view });
    const recording = await handle.cancel();

    assert.equal(recording.blob.size, 0, 'a discarded recording still had audio in it');
    assert.deepEqual(view.stopped, ['a', 'b']);
});

test('recording stops itself at the ceiling rather than being refused later', async () => {
    view = fakeView();

    const handle = await record({ view, maxSeconds: 3 });

    for (const timer of view.timers) {
        timer.fn();
        timer.fn();
        timer.fn();
    }

    const recording = await handle.stop();

    assert.equal(recording.seconds, 3);
    assert.deepEqual(view.stopped, ['a', 'b']);
});

test('the uploaded filename says nothing about the reader', () => {
    assert.equal(recordingName('webm'), 'question.webm');
    assert.equal(recordingName('mp4'), 'question.mp4');
    // A container name from the browser is still sanitised before it becomes a filename.
    assert.equal(recordingName('../../etc/passwd'), 'question.etcpasswd');
    assert.equal(recordingName(''), 'question.webm');
    assert.equal(recordingName(undefined), 'question.webm');
});

test('the clock reads as a clock', () => {
    assert.equal(elapsed(0), '0:00');
    assert.equal(elapsed(7), '0:07');
    assert.equal(elapsed(61), '1:01');
    assert.equal(elapsed(120), '2:00');
    assert.equal(elapsed(-4), '0:00');
});

test('the browser speech recogniser is never reached for', async () => {
    /*
     * The one assertion this file exists for. Chrome's `SpeechRecognition` ships the audio to
     * Google; a spoken question here names a customer and a figure, so using it would send
     * business speech to a provider the owner never approved, past the outbound policy, with
     * nothing in Premier able to see it. The recording goes to Premier's own gateway instead,
     * and this checks that no later edit quietly reintroduces the shortcut.
     */
    const { readFileSync } = await import('node:fs');
    const source = readFileSync(new URL('./voice.js', import.meta.url), 'utf8');

    for (const forbidden of ['SpeechRecognition', 'webkitSpeechRecognition', 'speechRecognition']) {
        assert.equal(
            source.includes(`view.${forbidden}`) || source.includes(`window.${forbidden}`),
            false,
            `voice.js reaches for ${forbidden}`,
        );
    }
});

/*
 * ---------------------------------------------------------------- reading aloud
 */

function speaker({ voices = [{ lang: 'en-GB' }, { lang: 'ar-SA' }] } = {}) {
    const spoken = [];

    return {
        spoken,
        speechSynthesis: {
            getVoices: () => voices,
            cancel: () => spoken.push(['cancel']),
            speak: (utterance) => spoken.push(['speak', utterance]),
        },
        SpeechSynthesisUtterance: class {
            constructor(text) {
                this.text = text;
            }
        },
    };
}

test('an answer is read in the reader own language, by a voice for it', () => {
    const view = speaker();

    assert.equal(speak('Receivables are 12,000 KWD', 'ar', view), true);

    const [, utterance] = view.spoken.find(([kind]) => kind === 'speak');

    assert.equal(utterance.lang, 'ar-SA');
    assert.equal(utterance.voice.lang, 'ar-SA');
    // Under default: figures read at full speed are hard to catch, and the figures are the point.
    assert.ok(utterance.rate < 1);
});

test('nothing is spoken badly when no voice for the language is installed', () => {
    const view = speaker({ voices: [{ lang: 'en-US' }] });

    // Arabic read by an English voice is not comprehensible, so the page is told no rather
    // than being given something useless.
    assert.equal(speak('كم علينا؟', 'ar', view), false);
    assert.equal(view.spoken.length, 0);
});

test('a voice list that has not loaded yet is not treated as a missing language', () => {
    // Chrome populates getVoices asynchronously. Refusing on an empty list would silence the
    // first press of the button on every page load.
    const view = speaker({ voices: [] });

    assert.equal(speak('Revenue is up', 'en', view), true);
});

test('speaking replaces whatever was being read, rather than overlapping it', () => {
    const view = speaker();

    speak('first', 'en', view);
    speak('second', 'en', view);

    assert.equal(view.spoken.filter(([kind]) => kind === 'cancel').length, 2);
});

test('empty text is not spoken and a browser with no voice says so', () => {
    assert.equal(speak('   ', 'en', speaker()), false);
    assert.equal(canSpeak({}), false);
    assert.equal(canSpeak(speaker()), true);
    // Stopping a browser that cannot speak is a no-op, not a crash.
    assert.doesNotThrow(() => stopSpeaking({}));
    assert.doesNotThrow(() => stopSpeaking(undefined));
});

test('prose and figures are read aloud; a table is not', () => {
    const words = spokenText([
        { type: 'paragraph', text: 'Receivables rose this month.' },
        { type: 'figures', items: [{ label: 'Outstanding', value: '665,756.004 KWD' }] },
        { type: 'list', items: ['Gulf Trading', 'Nour Est'] },
        {
            type: 'table',
            columns: [{ key: 'customer', label: 'Customer' }],
            rows: [{ customer: 'Gulf Trading' }, { customer: 'Nour Est' }],
        },
        { type: 'note', tone: 'warning', text: 'Figures are two days old.' },
    ]);

    assert.equal(
        words,
        'Receivables rose this month.. Outstanding: 665,756.004 KWD. Gulf Trading. Nour Est. Figures are two days old.',
    );
    // The table's own rows are on the screen the reader is listening to; spoken, twelve rows
    // of numbers with no column names is worse than silence.
    assert.equal(words.includes('Customer'), false);
});

test('an answer with nothing sayable in it is not spoken', () => {
    assert.equal(spokenText([]), '');
    assert.equal(spokenText(undefined), '');
    assert.equal(spokenText([{ type: 'table', columns: [], rows: [] }]), '');
    assert.equal(spokenText([{ type: 'paragraph', text: '  ' }]), '');
});
