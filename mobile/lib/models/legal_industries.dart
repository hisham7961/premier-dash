/// What a business does and what that asks of it, as the pages read the answer. The web's
/// `lib/legalIndustries.js`.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'papers.dart';

Signal activitySignal(Object? standing) => switch (standing) {
  'licensed_and_carried_on' => Signal.positive,
  'no_licence_on_record' || 'not_confirmed' => Signal.warning,
  _ => Signal.none,
};

Signal appliesSignal(Object? applicability) => switch (applicability) {
  'yes' => Signal.info,
  'unknown' => Signal.warning,
  _ => Signal.none,
};

Signal coverageSignal(Object? reason) => switch (reason) {
  'rules_approved' => Signal.positive,
  'rules_recorded_and_not_in_force' => Signal.warning,
  _ => Signal.none,
};

/// The name of an activity or of a country, in the reader's language where it is known in it.
String labelled(Strings strings, Json row) =>
    inLanguage(strings, row['label'], row['label_ar']) ?? '${row['code'] ?? ''}';

/// Activity codes by their names, in a sentence. A code no list knows is shown as it is.
String activityNames(Strings strings, Object? codes, List<Json> listed) =>
    Formats(strings.locale.languageCode).list([
      for (final code in codes is List ? codes : const <Object?>[])
        labelled(strings, {
          'code': code,
          ...?listed.where((one) => one['code'] == code).firstOrNull,
        }),
    ]);

/// How many requirements stand each way.
({int brought, int regardless, int exempt, int open}) requirementCounts(List<Json> requirements) {
  int count(bool Function(Json one) stands) => requirements.where(stands).length;
  bool applies(Json one) => one['applicability'] == 'yes';
  bool brought(Json one) => one['group'] == 'brought_by_activity';

  return (
    brought: count((one) => applies(one) && brought(one)),
    regardless: count((one) => applies(one) && !brought(one)),
    exempt: count((one) => one['applicability'] == 'exempt'),
    open: count((one) => one['applicability'] == 'unknown'),
  );
}
