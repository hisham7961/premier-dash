/// The analytics registry, read into the shape the figure hints already speak — V3 §29.
///
/// §29 asks the reader for ONE dictionary, and the server keeps it in two halves for a reason
/// the web's `useMetricDictionary` spells out: `GET /kpis/definitions` describes the
/// dashboard's own headline figures (net profit, the cash position) and `GET /analytics/metrics`
/// describes the vocabulary the query engine computes from. They overlap, and where they do
/// they are **not synonyms** — `cost_of_sales` in the registry is the cost carried on sales
/// order lines, and in the dashboard's definitions it is the figure the ledger holds. A screen
/// that shows one and explains the other is showing a formula it did not compute, which is the
/// one thing §29 forbids by name.
///
/// `metric_hint.dart` on this handset only ever spoke the first half: `MetricDictionaryScope`
/// takes a loader returning a [DefinitionsAnswer], and every call site handed it
/// `definitionCatalogue()`. The stock screens need the second half — `stock_quantity`,
/// `reserved_quantity` and `available_quantity` are registry ids, and
/// `GET /inventory/by-item` names exactly those three in its `meta.figures` so that a client
/// binds its disclosure to the figures the query engine computed rather than to prose of its
/// own. `KpiDefinitions::all()` does not carry one of them.
///
/// So this translates a registry row into the hint's shape, and the screens that read registry
/// figures install a scope loading THIS rather than the dashboard's definitions. Nothing is
/// merged: a scope speaks one half of the dictionary, the half its figures came from, and the
/// two never answer for each other. The mirror image of the web's `fromDefinition`, which does
/// the same translation the other way for the same reason.
///
/// ## What is deliberately not carried across
///
/// The registry states its date basis, currency behaviour, tax basis and aggregation as
/// **enumerations** — `as_of_last_sync`, `not_applicable` — while the hint's `date_basis` and
/// `currency` fields are prose it prints as it finds it. The web renders those enumerations
/// through `hint.dateBasis.*` and `hint.currency.*` phrases in its dictionary; this app has no
/// such phrases, and printing `as_of_last_sync` to an Arabic reader would be worse than saying
/// nothing. They are therefore left absent rather than mistranslated, and
/// `MetricDefinitionBody` drops an absent field rather than printing it empty. Nothing here
/// writes an explanation of its own: every word shown comes from the registry the engine
/// computes from, in the registry's own two languages.
library;

import 'definitions.dart';
import 'json.dart';

/// `GET /analytics/metrics` as a dictionary the figure hints can read.
abstract final class MetricRegistryCatalogue {
  /// Reads the registry's answer. A row with no `id` is dropped: there is nothing to key a
  /// hint by, and a hint keyed by an empty string would attach itself to every figure that
  /// names no key at all.
  static DefinitionsAnswer from(Map<String, dynamic> body) {
    final entries = <KpiDefinition>[];

    for (final row in listOf(body['data']).whereType<Map>()) {
      final map = row.cast<String, dynamic>();
      final id = '${map['id'] ?? ''}';
      if (id.isEmpty) continue;

      entries.add(
        KpiDefinition(
          key: id,
          name: '${map['label'] ?? id}',
          nameAr: map['label_ar'] as String?,
          // The registry's `description` is its plain-language derivation — the sentence the
          // web prints as the hint's own line — so it lands in the field this app labels
          // "Formula". Not `derivation`, which the registry leaves null for every inventory
          // figure and uses for the few whose working needs spelling out beyond the sentence.
          formula: map['description'] as String?,
          formulaAr: map['description_ar'] as String?,
          source: map['source_description'] as String?,
          sourceAr: map['source_description_ar'] as String?,
        ),
      );
    }

    final meta = mapOf(body['meta']);

    return DefinitionsAnswer(
      definitions: entries,
      reportingCurrency: meta['reporting_currency'] as String?,
      timezone: meta['timezone'] as String?,
      note: meta['note'] as String?,
      noteAr: meta['note_ar'] as String?,
    );
  }
}
