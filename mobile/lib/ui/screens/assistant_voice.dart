/// The recording indicator, and the one line that follows a transcript.
///
/// §33 asks for a recording indicator. The one thing that makes an indicator worth having is
/// that it moves: a static red dot is indistinguishable from a dot drawn by a screen that is
/// not recording, and a reader has to be able to tell at a glance whether they are being
/// listened to. So this carries a pulsing dot, a clock, and a meter driven by the microphone's
/// own amplitude.
///
/// It is tinted with [PremierColors.of(context).negative] rather than the brand colour, because every recorder the
/// reader has ever used is red while it listens. This is the one place in the interface where
/// borrowing a convention beats being consistent with the rest of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/voice.dart';
import '../../l10n/strings.dart';
import '../kit/kit.dart';

class RecordingBar extends StatelessWidget {
  const RecordingBar({
    super.key,
    required this.seconds,
    required this.level,
    required this.onStop,
    required this.onCancel,
  });

  final int seconds;

  /// 0–1, from the microphone. An indicator, not a VU meter.
  final double level;

  final VoidCallback onStop;
  final VoidCallback onCancel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // While somebody is heard nothing else on the page wants the hand: the clock and what moves with the voice lead,
    // and both ways out stand under them.
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
      child: Tile(
        block: (hues) => hues.coral,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Semantics(
                liveRegion: true,
                label: strings('assistant.recording'),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(strings('assistant.recording'), style: context.type.titleSmall),
                    ),
                    _Pulse(level: level),
                    const SizedBox(width: Space.three),
                    Text(
                      elapsedFor(seconds),
                      // A clock is digits and a colon, which read the same way in both languages and
                      // must not be flipped by an Arabic page.
                      textDirection: TextDirection.ltr,
                      style: context.type.headlineMedium?.copyWith(
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ],
                ),
              ),
              Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    child: FilledButton.icon(
                      onPressed: onStop,
                      icon: const Icon(Signs.stop, size: 20),
                      label: Text(strings('assistant.recordingStop')),
                    ),
                  ),
                  TextButton(
                    onPressed: onCancel,
                    child: Text(strings('assistant.recordingCancel')),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The dot and the meter behind it, sized by how loud the microphone is right now.
class _Pulse extends StatelessWidget {
  const _Pulse({required this.level});

  final double level;

  @override
  Widget build(BuildContext context) {
    // Floored, so the columns never disappear entirely during a pause in speech — a reader who
    // stops to think must not be shown an indicator that looks switched off.
    final heard = level.clamp(0.0, 1.0);
    const shape = [0.35, 0.6, 0.85, 1.0, 0.75, 0.9, 0.5, 0.3];

    return ExcludeSemantics(
      child: SizedBox(
        height: 32,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          spacing: 3,
          children: [
            for (final one in shape)
              AnimatedContainer(
                duration: const Duration(milliseconds: 120),
                width: 4,
                height: 6 + 26 * heard * one,
                decoration: BoxDecoration(
                  color: context.shades.text,
                  borderRadius: const BorderRadius.all(Radius.circular(2)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Said once, after a transcript lands in the composer.
///
/// The words in the box were not typed by the reader, and a recogniser that heard "Gulf" as
/// "Gold" would otherwise have them asking about a different customer with full confidence.
/// When the model reports a different language from the one asked for, that is said too: it
/// is the clearest signal available that it misheard the whole thing.
class TranscriptNote extends StatelessWidget {
  const TranscriptNote({super.key, this.heardAs});

  /// The language the model reported, when it differs from the one asked for.
  final String? heardAs;

  /// The language the model reported, made presentable.
  ///
  /// Whisper answers with a full name in English — "arabic", "english" — and "Heard as arabic"
  /// mid-sentence reads as a typo. The first letter is raised and the whole run is isolated,
  /// because it is a foreign token inside a sentence that may run the other way. Nothing about
  /// the value is changed: this is a display, not a claim. The web does the same, so the two
  /// clients say the same thing.
  static String _named(String said) {
    final isolate = String.fromCharCode(0x2068);
    final pop = String.fromCharCode(0x2069);

    return '$isolate${said[0].toUpperCase()}${said.substring(1)}$pop';
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final odd = heardAs != null && heardAs!.isNotEmpty;

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 0, 12, 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: (odd ? PremierColors.of(context).warning : PremierColors.of(context).info)
            .withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(Corner.inner),
      ),
      child: Text(
        [
          if (odd) strings('assistant.transcribedOther', {'language': _named(heardAs!)}),
          strings('assistant.transcribed'),
        ].join(' '),
        style: theme.textTheme.bodySmall?.copyWith(
          color: odd ? PremierColors.of(context).warning : PremierColors.of(context).info,
        ),
      ),
    );
  }
}
