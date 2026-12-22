import 'package:flutter/foundation.dart';

import '../models/filing_period.dart';
import '../models/json.dart';

/// What the Legal & Compliance Center is looking at: one legal entity and one filing period, on the
/// audit's pages the books of one of the entity's companies, and on the pages that compare places
/// one of those.
///
/// A part of `FiltersController`, where the companies and the dates are, and not a filter store
/// beside it. It notifies on its own because the thirty reporting screens that ask again when the
/// companies change have nothing to ask when a reader moves to another legal entity.
class LegalScope extends ChangeNotifier {
  int? _entityId;
  String? _periodKey;
  int? _booksOf;
  int? _placeId;

  Map<String, dynamic>? _directory;
  Set<int> _directoryOf = const {};

  /// `GET /legal/entities` as it was answered for these companies, if it has been.
  ///
  /// Kept so that moving from one page of the center to the next does not ask for the same list
  /// again. A selection of other companies reaches other entities, so its list is not this one.
  Map<String, dynamic>? directoryFor(Set<int> companies) =>
      setEquals(companies, _directoryOf) ? _directory : null;

  /// `GET /legal/modules`: what each part of the center needs from outside. The same for every
  /// company, so it is asked for once.
  Map<String, dynamic>? parts;

  void remember(Set<int> companies, Map<String, dynamic> directory) {
    _directory = directory;
    _directoryOf = {...companies};
  }

  /// The entity a page opens on: the one the reader chose, else the one that answers for the books
  /// they chose, else the first registered one whose figures come from somebody's books, else the
  /// first registered one, else the first.
  ///
  /// The first of the list is no answer by itself. It is usually a holding company with no books,
  /// and a tax position opened on it looks broken.
  Map<String, dynamic>? entityIn(List<Map<String, dynamic>> rows) {
    Map<String, dynamic>? firstWhere(bool Function(Map<String, dynamic>) test) {
      for (final row in rows) {
        if (test(row)) return row;
      }
      return null;
    }

    bool registered(Map<String, dynamic> row) => row['kind'] != 'planned';

    return firstWhere((row) => row['id'] == _entityId) ??
        firstWhere((row) => keepsBooksOf(row, _booksOf)) ??
        firstWhere((row) => registered(row) && booksOf(row).isNotEmpty) ??
        firstWhere(registered) ??
        rows.firstOrNull;
  }

  void chooseEntity(int id) {
    if (_entityId == id) return;
    _entityId = id;
    notifyListeners();
  }

  /// The chosen period, while it is one of those on offer, and otherwise the newest of them.
  FilingPeriod periodIn(List<FilingPeriod> periods) =>
      periods.firstWhere((row) => row.key == _periodKey, orElse: () => periods.first);

  void choosePeriod(String key) {
    if (_periodKey == key) return;
    _periodKey = key;
    notifyListeners();
  }

  /// The company whose books the audit reads, while [entity] answers for it with a verified link.
  /// Null leaves it to the server, which answers for the entity's first.
  int? booksCompanyIn(Map<String, dynamic> entity) =>
      keepsBooksOf(entity, _booksOf) ? _booksOf : null;

  void chooseBooks(int companyId) {
    if (_booksOf == companyId) return;
    _booksOf = companyId;
    notifyListeners();
  }

  /// These books, on the entity that answers for them, whichever was being read.
  void openBooks(int companyId) {
    _entityId = null;
    _booksOf = companyId;
    notifyListeners();
  }

  /// The place whose law is being read, while it is one of [places]. Null is every one of them.
  int? placeIn(Iterable<int> places) => places.contains(_placeId) ? _placeId : null;

  void choosePlace(int? id) {
    if (_placeId == id) return;
    _placeId = id;
    notifyListeners();
  }

  void reset() {
    _entityId = null;
    _placeId = null;
    _periodKey = null;
    _booksOf = null;
    _directory = null;
    _directoryOf = const {};
    parts = null;
    notifyListeners();
  }
}

/// Whether an entity answers for the books of this company.
bool keepsBooksOf(Map<String, dynamic> entity, int? companyId) =>
    companyId != null &&
    listOf(entity['company_links'])
        .whereType<Map<dynamic, dynamic>>()
        .any((link) => link['link_state'] == 'verified' && link['company_id'] == companyId);

/// The companies whose books stand behind an entity: its verified links and no others. A link
/// somebody proposed is not yet a source of figures.
List<String> booksOf(Map<String, dynamic> entity) => [
  for (final link in listOf(entity['company_links']).whereType<Map<dynamic, dynamic>>())
    if (link['link_state'] == 'verified' && '${link['company_name'] ?? ''}'.isNotEmpty)
      '${link['company_name']}',
];

/// Whether anybody keeps books for the entity at all. [booksOf] names only the companies this
/// reader may open: somebody let into the entity and into none of its companies gets no names, and
/// telling them no company is linked would be untrue.
bool booksAreKept(Map<String, dynamic> entity) =>
    listOf(entity['company_links'])
        .whereType<Map<dynamic, dynamic>>()
        .any((link) => link['link_state'] == 'verified');
