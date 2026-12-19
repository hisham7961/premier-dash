/**
 * Recording a spoken question, and reading an answer back.
 *
 * The two halves of voice are not symmetrical, and the asymmetry is the design.
 *
 * **Recording goes to the server.** The browser has `SpeechRecognition` built in and using it
 * would have been three lines. In Chrome that recogniser ships the audio to Google. A spoken
 * question here is "how much does Gulf Medical owe us" — a customer's name and a figure — so
 * the built-in recogniser would send business speech to a provider the owner never approved,
 * past the outbound data policy, with nothing in Premier able to see it happen. So this
 * records to a `Blob` and posts it to Premier's own gateway, and the audio is kept nowhere.
 *
 * **Speaking happens here.** `speechSynthesis` reads text that is already on the reader's
 * screen. Nothing leaves the device, so there is nothing to approve and nothing to route.
 *
 * Everything in this file is a plain function over injected browser objects, so the behaviour
 * can be tested without a browser. The page does not touch `navigator` or `window` directly.
 */

/** Containers to try, best first. Safari produces mp4; Chromium and Firefox produce webm. */
const CONTAINERS = [
    { mime: 'audio/webm;codecs=opus', extension: 'webm' },
    { mime: 'audio/webm', extension: 'webm' },
    { mime: 'audio/ogg;codecs=opus', extension: 'ogg' },
    { mime: 'audio/mp4', extension: 'mp4' },
    { mime: 'audio/mpeg', extension: 'mp3' },
];

/**
 * The container this browser can actually record in, or null when it cannot record at all.
 *
 * Asked rather than assumed: `MediaRecorder` exists in Safari but supports a different set,
 * and a hardcoded `audio/webm` would record silence there.
 */
export function pickContainer(Recorder) {
    if (!Recorder) return null;

    const supported = typeof Recorder.isTypeSupported === 'function'
        ? (mime) => Recorder.isTypeSupported(mime)
        : () => false;

    return CONTAINERS.find((candidate) => supported(candidate.mime))
        // A browser with MediaRecorder but no `isTypeSupported` still records in its own
        // default, which it names on the blob. WebM is the right guess for that case.
        ?? { mime: '', extension: 'webm' };
}

/**
 * Can this page record at all?
 *
 * Three things have to be true, and the third is the one people forget: `getUserMedia` is
 * only exposed on a secure origin, so a dashboard served over plain HTTP has no microphone
 * however modern the browser is.
 */
export function canRecord(view = typeof window === 'undefined' ? undefined : window) {
    if (!view) return false;

    return Boolean(
        view.navigator?.mediaDevices?.getUserMedia
        && view.MediaRecorder
        && pickContainer(view.MediaRecorder),
    );
}

/**
 * Start recording. Resolves with a handle that stops it.
 *
 * `onLevel` is called with a number from 0 to 1 while recording, so the indicator can show
 * that the microphone is live — a recording indicator that does not move is indistinguishable
 * from a recording that is not happening, and §33 asks for an indicator that means something.
 *
 * `onTick` is called with whole seconds, so the ceiling can be enforced in the page and shown
 * to the reader rather than discovered as a 422.
 */
export async function record({ view = window, onLevel, onTick, maxSeconds = 120 } = {}) {
    const container = pickContainer(view.MediaRecorder);

    if (!container) throw new Error('unsupported');

    const stream = await view.navigator.mediaDevices.getUserMedia({
        audio: {
            // A spoken question in an office, over a laptop microphone. All three help, and
            // all three are hints the browser is free to ignore.
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true,
        },
    });

    const recorder = new view.MediaRecorder(stream, container.mime ? { mimeType: container.mime } : undefined);
    const chunks = [];
    let meter = null;
    let timer = null;
    let seconds = 0;
    let discarded = false;

    recorder.ondataavailable = (event) => {
        // Checked on arrival, not on cancel. `stop()` delivers one last chunk after it is
        // called, so clearing the array and then stopping would put that chunk back and hand
        // back a blob of audio the reader had just thrown away.
        if (discarded) return;
        if (event.data?.size) chunks.push(event.data);
    };

    // Idempotent: `cancel()` releases at once so the microphone light goes out immediately,
    // and `onstop` arrives afterwards and releases again.
    let released = false;

    const release = () => {
        if (released) return;
        released = true;

        if (meter) meter.stop();
        if (timer) view.clearInterval(timer);
        // Every track, explicitly. A stream left open leaves the browser's own recording
        // indicator lit, which tells the reader they are still being listened to.
        stream.getTracks().forEach((track) => track.stop());
    };

    if (onLevel) meter = levels(view, stream, onLevel);

    const finished = new Promise((resolve, reject) => {
        recorder.onstop = () => {
            release();
            resolve({
                blob: new view.Blob(chunks, { type: container.mime || 'audio/webm' }),
                extension: container.extension,
                seconds,
            });
        };
        recorder.onerror = (event) => {
            release();
            reject(event?.error ?? new Error('recording_failed'));
        };
    });

    recorder.start(250);

    timer = view.setInterval(() => {
        seconds += 1;
        onTick?.(seconds);
        // Stopped here rather than refused later: a reader who has spoken for two minutes
        // should get the first two minutes, not an error.
        if (seconds >= maxSeconds && recorder.state === 'recording') recorder.stop();
    }, 1000);

    return {
        stop() {
            if (recorder.state === 'recording') recorder.stop();

            return finished;
        },
        cancel() {
            // Abandoned on purpose: nothing is uploaded and nothing is kept.
            discarded = true;
            chunks.length = 0;
            if (recorder.state === 'recording') recorder.stop();
            release();

            return finished;
        },
        get seconds() {
            return seconds;
        },
    };
}

/**
 * A live loudness reading, for the indicator.
 *
 * Deliberately crude — a mean of the time-domain samples' distance from the midpoint. It is
 * not a VU meter and does not claim to be; it only has to move when somebody speaks.
 */
function levels(view, stream, onLevel) {
    const Context = view.AudioContext ?? view.webkitAudioContext;

    if (!Context) return null;

    const context = new Context();
    const analyser = context.createAnalyser();
    analyser.fftSize = 512;
    context.createMediaStreamSource(stream).connect(analyser);

    const samples = new Uint8Array(analyser.frequencyBinCount);
    let running = true;

    const read = () => {
        if (!running) return;

        analyser.getByteTimeDomainData(samples);

        let sum = 0;
        for (const sample of samples) sum += Math.abs(sample - 128);

        onLevel(Math.min(1, (sum / samples.length) / 48));
        view.requestAnimationFrame(read);
    };

    view.requestAnimationFrame(read);

    return {
        stop() {
            running = false;
            context.close?.();
        },
    };
}

/** A filename for the upload. Not the reader's, not the conversation's: nothing identifying. */
export function recordingName(extension) {
    return `question.${String(extension || 'webm').replace(/[^a-z0-9]/gi, '')}`;
}

/** How long a recording has run, as mm:ss, for the indicator. */
export function elapsed(seconds) {
    const whole = Math.max(0, Math.floor(seconds));

    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`;
}

/*
 * ---------------------------------------------------------------- reading an answer aloud
 */

/** Can this browser speak? No model, no network, no approval: it either has a voice or not. */
export function canSpeak(view = typeof window === 'undefined' ? undefined : window) {
    return Boolean(view?.speechSynthesis && view.SpeechSynthesisUtterance);
}

/**
 * Read text aloud in the reader's own language.
 *
 * The voice is chosen by language tag rather than left to the default, because a browser
 * default is usually English and Arabic read by an English voice is not comprehensible. When
 * no voice for the language is installed this returns false rather than speaking it badly —
 * the page then leaves the speaker button off instead of offering something useless.
 */
export function speak(text, locale, view = window) {
    if (!canSpeak(view) || !String(text || '').trim()) return false;

    const tag = locale === 'ar' ? 'ar' : 'en';
    const voices = view.speechSynthesis.getVoices?.() ?? [];
    const voice = voices.find((candidate) => String(candidate.lang || '').toLowerCase().startsWith(tag));

    // A list that has not loaded yet is not evidence that the language is missing: Chrome
    // populates it asynchronously, and refusing on an empty list would silence the first use.
    if (voices.length && !voice) return false;

    view.speechSynthesis.cancel();

    const utterance = new view.SpeechSynthesisUtterance(text);
    utterance.lang = tag === 'ar' ? 'ar-SA' : 'en-GB';
    if (voice) utterance.voice = voice;
    // Slightly under default. Figures read at full speed are hard to catch, and the whole
    // reason to read an answer aloud is to catch the figures.
    utterance.rate = 0.95;

    view.speechSynthesis.speak(utterance);

    return true;
}

export function stopSpeaking(view = typeof window === 'undefined' ? undefined : window) {
    view?.speechSynthesis?.cancel();
}

/**
 * The words of an answer, for reading aloud.
 *
 * Prose, lists and figures. A figure is read as its own label and value — "receivables,
 * 665,756.004 Kuwaiti dinars" — because the figures are what the owner asked for and a
 * paragraph that says "here are the totals" followed by silence is not an answer.
 *
 * A table is not read. Twelve rows of numbers with no column names, spoken, is worse than
 * silence; the table is on the screen the reader is listening to. Sources are not read
 * either, for the same reason.
 */
export function spokenText(blocks) {
    return (blocks ?? [])
        .map((block) => {
            if (block.type === 'paragraph' || block.type === 'note') return block.text ?? '';
            if (block.type === 'list') return (block.items ?? []).join('. ');
            if (block.type === 'figures') {
                return (block.items ?? [])
                    .map((figure) => [figure.label, figure.value].filter(Boolean).join(': '))
                    .join('. ');
            }

            return '';
        })
        .filter((part) => String(part).trim() !== '')
        .join('. ');
}
