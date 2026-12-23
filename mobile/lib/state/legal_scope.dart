import 'package:flutter/foundation.dart';

import '../models/filing_period.dart';
import '../models/json.dart';
import '../models/legal_view.dart';

/// What the Legal & Compliance Center is looking at: one legal entity and one filing period, on the
/// audit's pages the books of one of the entity's companies, and what its registers are narrowed
/// to, which is a place, an activity and a day.
///
/// A part of `FiltersController`, where the companies and the dates are, and not a filter store
/// beside it. It notifies on its own because the thirty reporting screens that ask again when the
/// companies change have nothing to ask when a reader moves to another legal entity.
class LegalScope extends ChangeNotifier {
  int? _entityId;
  String? _periodKey;
  int? _booksOf;
  int? _placeId;
  String? _activity;
  String? _asOf;
  String? _rulesOn;

  Map<String, dynamic>? _directory;
  Set<int> _directoryOf = const {};

  ViewChoices? _choices;
  Set<int> _choicesOf = const {};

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

  /// Somebody changed what the list says, on a page that does not read it.
  void forgetDirectory() => _directory = null;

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

  /// The companies behind the entity being read. None until the list it is chosen from has come.
  Set<int> companiesOnShow(Set<int> companies) {
    final entity = entityIn([
      for (final row in listOf(directoryFor(companies)?['data'])) mapOf(row),
    ]);

    return entity == null ? const {} : companiesBehind(entity);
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

  /// The place, the activity and the day the registers are narrowed to, each null where nothing is
  /// chosen. They stay from page to page, and each page follows those its answer can.
  int? get place => _placeId;
  String? get activity => _activity;
  String? get asOf => _asOf;

  void setView({required int? place, required String? activity, required String? asOf}) {
    if (_placeId == place && _activity == activity && _asOf == asOf) return;
    _placeId = place;
    _activity = activity;
    _asOf = asOf;
    notifyListeners();
  }

  /// What was chosen, as the parameters of a request: the parts a page follows and no others.
  Map<String, String> viewFor(Set<ViewPart> follows) => {
    for (final part in ViewPart.values)
      if (follows.contains(part))
        part.parameter: ?switch (part) {
          ViewPart.place => _placeId?.toString(),
          ViewPart.activity => _activity,
          ViewPart.day => _asOf,
        },
  };

  /// What there is to choose from, if it has been asked for these companies. The places their
  /// entities have something in come first, so another selection has another list.
  ViewChoices? choicesFor(Set<int> companies) => setEquals(companies, _choicesOf) ? _choices : null;

  /// A place taken off the register, or an activity off the list, is no longer a choice.
  void rememberChoices(Set<int> companies, ViewChoices choices) {
    _choices = choices;
    _choicesOf = {...companies};
    setView(
      place: choices.place(_placeId) == null ? null : _placeId,
      activity: choices.activity(_activity) == null ? null : _activity,
      asOf: _asOf,
    );
  }

  /// The day whose rules the places are compared by. Null is today, whichever day that is.
  String? get rulesOn => _rulesOn;

  void readRulesOn(String? day) {
    if (_rulesOn == day) return;
    _rulesOn = day;
    notifyListeners();
  }

  void reset() {
    _entityId = null;
    _placeId = null;
    _activity = null;
    _asOf = null;
    _rulesOn = null;
    _periodKey = null;
    _booksOf = null;
    _directory = null;
    _directoryOf = const {};
    _choices = null;
    _choicesOf = const {};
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

/// The companies behind an entity by number, as its verified links name them.
Set<int> companiesBehind(Map<String, dynamic> entity) => {
  for (final link in listOf(entity['company_links']).whereType<Map<dynamic, dynamic>>())
    if (link['link_state'] == 'verified') ?(link['company_id'] as num?)?.toInt(),
};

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
