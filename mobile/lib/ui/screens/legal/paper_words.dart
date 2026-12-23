/// The lists papers and letters are described from, with their names in both languages.
library;

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'paper_pieces.dart';

typedef Choice = (String, String, String?);

/// The lists a paper is described from, with their names in both languages.
class PaperWords {
  const PaperWords(this.vocabulary, this.authorities, this.places);

  static Future<PaperWords> of(Desk desk) async {
    final [
      words as Json,
      authorities as List<Json>,
      places as List<Json>,
    ] = await Future.wait<Object>([
      desk.papers.documentWords(),
      desk.papers.authorities(),
      desk.papers.places(),
    ]);

    return PaperWords(words, authorities, places);
  }

  final Json vocabulary;
  final List<Json> authorities;
  final List<Json> places;

  List<String> listed(String name) => [for (final key in listOf(vocabulary[name])) '$key'];

  String kind(Strings strings, Object? key) =>
      labelOf(strings, mapOf(vocabulary['category_labels'])['$key'], '$key');

  /// What a paper is, and whether anybody has settled it.
  String kindOf(Strings strings, Json paper) {
    final name = kind(strings, paper['classification']);
    if (paper['classification_is_suggested'] != true) return name;

    return paper['classification'] == 'unclassified'
        ? strings('legal.document.unrecognised')
        : strings('legal.document.suggested', {'kind': name});
  }

  String clause(Strings strings, Object? key) =>
      labelOf(strings, mapOf(vocabulary['clause_labels'])['$key'], '$key');

  /// A kind of paper that never ends has nothing to count, and is not told that it lacks a date. Nor
  /// is the paper of a contract nobody signed.
  bool mayEnd(Json paper) =>
      paper['state'] != 'draft' &&
      (mapOf(paper['expiry'])['expires_on'] != null ||
          listed('expirable_categories').contains('${paper['classification']}'));

  /// How near its end a paper is before the list says so.
  int get horizon => (vocabulary['default_expiry_window_days'] as num?)?.toInt() ?? 60;

  int? get largest => (vocabulary['max_bytes'] as num?)?.toInt();

  List<Choice> kinds(Strings strings) => [
    for (final key in listed('categories')) (key, kind(strings, key), null),
  ];

  static List<Choice> named(Strings strings, List<Json> rows) => [
    for (final row in rows) ('${row['id']}', nameOf(strings, row) ?? '${row['code']}', null),
  ];

  Json? authority(Object? id) =>
      authorities.where((row) => '${row['id']}' == '${id ?? ''}').firstOrNull;
}
