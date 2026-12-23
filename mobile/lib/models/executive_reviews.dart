/// How the reviews the executives make together are told.
///
/// The rules are the web's (`executiveReviews.js` in `resources/js/lib`).
library;

import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'duties.dart' show saidOf;
import 'json.dart';
import 'papers.dart';

Signal reviewSignal(Object? state) => switch (state) {
  'running' => Signal.info,
  'finished' => Signal.positive,
  'incomplete' => Signal.warning,
  'failed' || 'refused' => Signal.danger,
  _ => Signal.none,
};

Signal reviewStepSignal(Object? state) => switch (state) {
  'running' => Signal.info,
  'done' => Signal.positive,
  'refused' => Signal.warning,
  'failed' => Signal.danger,
  _ => Signal.none,
};

/// That it cannot be said is no bad news and no good news.
Signal conclusionSignal(Object? code) => switch (code) {
  'action_needed' => Signal.warning,
  'nothing_found' => Signal.positive,
  _ => Signal.none,
};

/// Where something was read, with the version it was read under. The version of a set of rules is a
/// mark made from them, and the rules themselves are listed.
String? engineOf(Strings strings, Object? engine) {
  final read = mapOrNull(engine);
  if (read == null) return null;
  final version = '${read['version'] ?? ''}';
  final plain = version.isEmpty || version.startsWith('rules:');

  return strings('legal.workspace.review.${plain ? 'engineOnly' : 'engine'}', {
    'engine': saidOf(strings, read) ?? '',
    'version': named(version),
  });
}

/// "Duties late: 3", as every count of these pages is written.
String countedOf(Strings strings, String? what, String count) =>
    strings('legal.workspace.review.counted', {'what': what ?? '', 'n': named(count)});
