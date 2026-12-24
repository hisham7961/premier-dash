/// The contextual question — "analyse this", from inside the module.
///
/// §33 wants the assistant reachable from the record itself; §43 wants a persistent, easily
/// reached AI entry point on the handset that does not obstruct the figures. What travels with
/// the question is a *subject* and the scope the subject was being read under, and this file
/// is the one place the Flutter client builds that object.
///
/// It mirrors `backend/resources/js/lib/askAbout.js`. The two are asserted against the same
/// inputs — `test/ask_about_test.dart` here, `askAbout.test.mjs` there — because §41 asks for
/// the same behaviour on web and on both handsets, and a question that carries a different
/// scope on a phone is a different question with the same words on it.
///
/// Three absences matter more than anything present:
///
///  - **No label.** The client sends a kind and an id. The server reads the record's own name
///    and returns it on the stored question, which is what the chip draws. A caption written
///    here would be one the server could not verify.
///  - **No question text.** The client sends which button was pressed. The server composes the
///    sentence, once, so the handset and the browser ask the model the same thing — and so no
///    client-authored prose is ever handed to a model.
///  - **No companies.** The server intersects every question with the reader's own grants, so
///    a list here would be either ignored or a lie.
library;

import '../core/formats.dart';
import '../state/app_state.dart';
import 'json.dart';

/// What the reader is looking at. The kinds are the server's; see `AskedAbout::kinds()`.
class AskSubject {
  const AskSubject({required this.kind, this.id, this.label = ''});

  final String kind;

  /// The record's own id. Null for the dashboard, which has no record behind it.
  final String? id;

  /// The screen's own heading, for the sheet's heading. Never sent to the server.
  final String label;

  static const product = 'product';
  static const customer = 'customer';
  static const supplier = 'supplier';
  static const order = 'order';
  static const invoice = 'invoice';
  static const dashboard = 'dashboard';
  static const metric = 'metric';
  static const report = 'report';
  static const legalEntity = 'legal_entity';
  static const agreement = 'agreement';

  bool sameAs(AskSubject? other) => other != null && other.kind == kind && other.id == id;
}

/// The `context` object for `POST /ai/conversations/ask`.
Map<String, dynamic> askContext(AskSubject subject, FiltersController filters) {
  // What is in a contract does not depend on the period or the currency of the page behind.
  if (subject.kind == AskSubject.agreement) return {'kind': subject.kind, 'id': subject.id};

  final custom = filters.preset == 'custom';

  return {
    'kind': subject.kind,
    if (subject.id != null && subject.id!.isNotEmpty) 'id': subject.id,
    'range': {
      'preset': filters.preset,
      if (custom && filters.customStart != null) 'start': _iso(filters.customStart!),
      if (custom && filters.customEnd != null) 'end': _iso(filters.customEnd!),
    },
    if (filters.currency != null) 'currency': filters.currency,
    'tax': filters.tax,
  };
}

String _iso(DateTime value) =>
    '${value.year.toString().padLeft(4, '0')}-'
    '${value.month.toString().padLeft(2, '0')}-'
    '${value.day.toString().padLeft(2, '0')}';

/// What the server says this reader may ask about, and which actions each kind offers.
///
/// Read from `/ai/capabilities` rather than hard-coded, for the same reason the attachment
/// limits are: a handset that held its own catalogue would draw buttons for modules the reader
/// cannot open, and each of them would be refused.
class AskCapability {
  const AskCapability({
    required this.kinds,
    required this.intents,
    required this.labels,
    required this.nouns,
  });

  /// Only the kinds this reader may open. A courtesy, not the check — the server refuses the
  /// same thing again on every question.
  final List<String> kinds;

  /// Kind → the actions it offers, in the order the server put them.
  final Map<String, List<String>> intents;

  /// Action → its label in the reader's language, as the server wrote it.
  final Map<String, String> labels;

  /// Kind → the word for it, for a heading.
  final Map<String, String> nouns;

  static const none = AskCapability(kinds: [], intents: {}, labels: {}, nouns: {});

  bool offers(String kind) => kinds.contains(kind);

  /// The actions to draw for a kind. Empty for a kind this reader may not open, even when the
  /// catalogue lists actions for it.
  List<String> intentsFor(String kind) => offers(kind) ? (intents[kind] ?? const []) : const [];

  /// The label for an action, falling back to its key rather than to a sentence invented here:
  /// a missing label should be visible, not plausible.
  String labelFor(String intent) => labels[intent] ?? intent;

  String nounFor(String kind) => nouns[kind] ?? kind;

  factory AskCapability.from(Map<String, dynamic> map) => AskCapability(
    kinds: [for (final kind in (map['kinds'] as List?) ?? const []) '$kind'],
    intents: {
      for (final entry in mapOf(map['intents']).entries)
        entry.key: [for (final intent in (entry.value as List?) ?? const []) '$intent'],
    },
    labels: {for (final entry in mapOf(map['labels']).entries) entry.key: '${entry.value}'},
    nouns: {for (final entry in mapOf(map['nouns']).entries) entry.key: '${entry.value}'},
  );
}

/// The subject a stored question was asked about, as the server resolved it.
///
/// Drawn as a chip over the reader's own words. Every field came off the record or the scope
/// the answer was computed under, never out of the request — which is the whole reason it is
/// worth showing.
class AskedAboutChip {
  const AskedAboutChip({
    required this.kind,
    required this.label,
    this.id,
    this.reference,
    this.start,
    this.end,
    this.currency,
  });

  final String kind;
  final String label;

  /// The number of the record, where it was about one.
  final String? id;
  final String? reference;
  final String? start;
  final String? end;
  final String? currency;

  /// The period the answer was computed over, in the reader's own language.
  ///
  /// [formats] is passed in because a model has no locale. It used to interpolate the two
  /// bare ISO dates around an arrow, which bypassed the formatter and, in an Arabic
  /// paragraph, swapped the two ends so the line read end-to-start.
  String? periodText(Formats formats) => formats.range(start, end);

  static AskedAboutChip? from(Object? node) {
    if (node is! Map) return null;

    final map = node.cast<String, dynamic>();
    final range = mapOf(map['range']).cast<String, dynamic>();

    return AskedAboutChip(
      kind: '${map['kind'] ?? ''}',
      label: '${map['label'] ?? ''}',
      id: map['id'] == null ? null : '${map['id']}',
      reference: map['reference'] == null ? null : '${map['reference']}',
      start: range['start'] == null ? null : '${range['start']}',
      end: range['end'] == null ? null : '${range['end']}',
      currency: map['currency'] == null ? null : '${map['currency']}',
    );
  }
}
