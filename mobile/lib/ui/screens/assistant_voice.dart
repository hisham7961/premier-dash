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
import '../../theme/app_theme.dart';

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
    final theme = Theme.of(context);

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 0, 12, 8),
      padding: const EdgeInsetsDirectional.fromSTEB(12, 8, 6, 8),
      decoration: BoxDecoration(
        color: PremierColors.of(context).negative.withValues(alpha: 0.12),
        border: Border.all(color: PremierColors.of(context).negative),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Semantics(
        liveRegion: true,
        label: strings('assistant.recording'),
        child: Row(
          children: [
            _Pulse(level: level),
            const SizedBox(width: 10),
            Text(
              strings('assistant.recording'),
              style: theme.textTheme.bodyMedium?.copyWith(
                color: PremierColors.of(context).negative,
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(width: 8),
            Text(
              elapsedFor(seconds),
              // A clock is digits and a colon, which read the same way in both languages and
              // must not be flipped by an Arabic page.
              textDirection: TextDirection.ltr,
              style: theme.textTheme.bodyMedium?.copyWith(
                color: PremierColors.of(context).negative,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
            const Spacer(),
            TextButton(onPressed: onCancel, child: Text(strings('assistant.recordingCancel'))),
            IconButton(
              tooltip: strings('assistant.recordingStop'),
              onPressed: onStop,
              icon: Icon(
                Icons.stop_circle_rounded,
                size: 26,
                color: PremierColors.of(context).negative,
              ),
            ),
          ],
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
    // Floored, so the dot never disappears entirely during a pause in speech — a reader who
    // stops to think must not be shown an indicator that looks switched off.
    final scale = 0.7 + (level.clamp(0.0, 1.0) * 0.6);

    return SizedBox(
      width: 18,
      height: 18,
      child: Center(
        child: AnimatedScale(
          scale: scale,
          duration: const Duration(milliseconds: 120),
          child: Container(
            width: 11,
            height: 11,
            decoration: BoxDecoration(
              color: PremierColors.of(context).negative,
              shape: BoxShape.circle,
            ),
          ),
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
        border: Border.all(
          color: odd ? PremierColors.of(context).warning : PremierColors.of(context).info,
        ),
        borderRadius: BorderRadius.circular(10),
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
