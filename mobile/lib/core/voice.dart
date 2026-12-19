/// Recording a spoken question, and reading an answer back.
///
/// The two halves of voice are not symmetrical, and the asymmetry is the whole design.
///
/// **A recording goes to the server.** Android has `SpeechRecognizer` built in and using it
/// would have been three lines. It ships the audio to Google. A spoken question here is "how
/// much does Gulf Medical owe us" — a customer's name and a figure — so the device recogniser
/// would send business speech to a provider the owner never approved, past the outbound data
/// policy, with nothing in Premier able to see it happen. So the handset records to a file,
/// posts it to Premier's own gateway, and deletes the file the moment the upload returns.
///
/// **Speaking happens here.** `flutter_tts` reads text that is already on the reader's screen.
/// Nothing leaves the handset, so there is nothing to approve and nothing to route.
///
/// Both halves sit behind small interfaces so the screen never touches a plugin and the
/// behaviour can be tested without a device.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter_tts/flutter_tts.dart';
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';

import '../models/assistant.dart';

/// How long a recording has run, as mm:ss. Same shape as the web, so the two agree.
String elapsedFor(int seconds) {
  final whole = seconds < 0 ? 0 : seconds;

  return '${whole ~/ 60}:${(whole % 60).toString().padLeft(2, '0')}';
}

/// A name for the multipart part. Not the reader's, not the conversation's: nothing
/// identifying, and sanitised because the extension comes from a plugin.
String recordingName(String extension) {
  final safe = extension.replaceAll(RegExp(r'[^A-Za-z0-9]'), '');

  return 'question.${safe.isEmpty ? 'm4a' : safe.toLowerCase()}';
}

/// The words of an answer, for reading aloud.
///
/// Prose, lists and figures. A figure is read as its own label and value — "receivables,
/// 665,756.004 Kuwaiti dinars" — because the figures are what the owner asked for.
///
/// A table is not read. Twelve rows of numbers with no column names, spoken, is worse than
/// silence, and the table is on the screen the reader is listening to. Sources are not read
/// either, for the same reason. This mirrors `resources/js/lib/voice.js` exactly, so an answer
/// read aloud on a phone and on a laptop says the same thing.
String spokenText(List<AnswerBlock> blocks) {
  final parts = <String>[];

  for (final block in blocks) {
    switch (block.type) {
      case 'paragraph':
      case 'note':
        parts.add(block.text);
      case 'list':
        parts.add(block.items.join('. '));
      case 'figures':
        parts.add(
          block.figures
              .map(
                (figure) =>
                    [figure.label, figure.value].where((part) => part.isNotEmpty).join(': '),
              )
              .join('. '),
        );
    }
  }

  return parts.map((part) => part.trim()).where((part) => part.isNotEmpty).join('. ');
}

/// What a finished recording is: a file on disk, and how long it ran.
class Recording {
  const Recording({required this.path, required this.extension, required this.seconds});

  final String path;
  final String extension;
  final int seconds;
}

/// The microphone, behind an interface, so the screen never imports a plugin.
abstract class Microphone {
  /// Whether recording is possible at all: a permission the reader granted, and a device.
  Future<bool> allowed();

  /// Begin. `onLevel` receives 0–1 while the microphone is live, so the indicator can move —
  /// an indicator that does not move is indistinguishable from a recording that is not
  /// happening, and §33 asks for one that means something.
  Future<void> start({void Function(double level)? onLevel});

  /// Stop and hand back the file.
  Future<Recording?> stop();

  /// Throw it away: the recorder is stopped and the file is deleted unread.
  Future<void> cancel();

  Future<void> dispose();
}

/// Reading an answer aloud, behind an interface, for the same reason.
abstract class Speaker {
  /// Whether this handset has a voice for the language. False means the button is not offered
  /// rather than offered and silent — and Arabic read by an English voice is not
  /// comprehensible, so "some voice exists" is not the question.
  Future<bool> speaks(String language);

  Future<void> say(String text, String language);

  Future<void> hush();
}

/// The real microphone: `record`, writing to the app's own temporary directory.
class DeviceMicrophone implements Microphone {
  DeviceMicrophone();

  final AudioRecorder _recorder = AudioRecorder();

  StreamSubscription<Amplitude>? _levels;
  String? _path;
  DateTime? _began;

  @override
  Future<bool> allowed() => _recorder.hasPermission();

  @override
  Future<void> start({void Function(double level)? onLevel}) async {
    final directory = await getTemporaryDirectory();
    // One name, reused. A question is recorded, uploaded and deleted inside a few seconds, and
    // a directory of `question-1731…m4a` files is exactly the retention §33 asks us not to keep.
    final path = '${directory.path}/premier-question.m4a';

    await _recorder.start(
      const RecordConfig(
        // AAC in an MPEG-4 container: what both platforms encode in hardware, what every
        // transcription provider accepts, and about 32 kB a second at this bitrate — a
        // two-minute question is under 4 MB.
        encoder: AudioEncoder.aacLc,
        bitRate: 64000,
        // 16 kHz mono is what speech models are trained on. Recording at 44.1 kHz stereo would
        // be four times the upload for audio the model downsamples anyway.
        sampleRate: 16000,
        numChannels: 1,
        echoCancel: true,
        noiseSuppress: true,
        autoGain: true,
      ),
      path: path,
    );

    _path = path;
    _began = DateTime.now();

    if (onLevel != null) {
      _levels = _recorder.onAmplitudeChanged(const Duration(milliseconds: 120)).listen((amplitude) {
        // dBFS, where 0 is as loud as the device can hear and −60 is effectively silence.
        // Mapped onto 0–1 for a bar; this is an indicator, not a VU meter.
        final db = amplitude.current.isFinite ? amplitude.current : -60.0;
        final scaled = (db + 50) / 50;

        onLevel(scaled.clamp(0.0, 1.0));
      });
    }
  }

  @override
  Future<Recording?> stop() async {
    await _levels?.cancel();
    _levels = null;

    final path = await _recorder.stop() ?? _path;
    final seconds = _began == null ? 0 : DateTime.now().difference(_began!).inSeconds;

    _path = null;
    _began = null;

    if (path == null) return null;

    return Recording(path: path, extension: 'm4a', seconds: seconds);
  }

  @override
  Future<void> cancel() async {
    await _levels?.cancel();
    _levels = null;

    await _recorder.cancel();

    // Deleted here as well, because `cancel()` does not promise to remove the file on every
    // platform and a discarded recording must not survive on the handset.
    final path = _path;
    _path = null;
    _began = null;

    if (path != null) {
      try {
        final file = File(path);
        if (file.existsSync()) await file.delete();
      } on FileSystemException {
        // Nothing to do and nothing to say: the upload never happened either.
      }
    }
  }

  @override
  Future<void> dispose() async {
    await _levels?.cancel();
    await _recorder.dispose();
  }
}

/// The real speaker: `flutter_tts`, on the device.
class DeviceSpeaker implements Speaker {
  DeviceSpeaker();

  final FlutterTts _tts = FlutterTts();

  @override
  Future<bool> speaks(String language) async {
    try {
      final tag = language == 'ar' ? 'ar' : 'en';
      final available = await _tts.getLanguages;

      if (available is! List || available.isEmpty) {
        // An empty list is not evidence that the language is missing — some engines report
        // nothing until they have been spoken through once. Assume a voice rather than hiding
        // the control on every first launch.
        return true;
      }

      return available.any((line) => '$line'.toLowerCase().startsWith(tag));
    } on Exception {
      return false;
    }
  }

  @override
  Future<void> say(String text, String language) async {
    if (text.trim().isEmpty) return;

    await _tts.stop();
    await _tts.setLanguage(language == 'ar' ? 'ar-SA' : 'en-GB');
    // Under default. Figures read at full speed are hard to catch, and catching the figures is
    // the entire reason to have an answer read aloud.
    await _tts.setSpeechRate(0.45);
    await _tts.speak(text);
  }

  @override
  Future<void> hush() async {
    await _tts.stop();
  }
}
