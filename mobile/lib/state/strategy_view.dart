import 'package:flutter/foundation.dart';

import '../models/json.dart';
import 'legal_scope.dart';

/// What the strategic center can be narrowed to beside a company, in the order it is offered in: the
/// web's `FILTERS` (`lib/strategy/filters.js`).
enum StrategyFilter {
  days,
  activity,
  brand,
  product,
  category,
  market,
  country,
  basis,
  currency;

  /// A thing of one company: a brand of this one is none of the next, and several beside one another
  /// have none in common.
  bool get isOfACompany => const {activity, brand, product, category, market}.contains(this);

  /// Kept by the center itself. The days, the tax basis and the currency are the whole app's.
  bool get isKeptHere => isOfACompany || this == country;
}

/// What a filter is set to: as the server knows it, and what it is called in both languages, where that
/// is known. A link names the first alone.
typedef Chosen = ({String value, Map<String, dynamic>? named});

/// What the strategic center is looking at: one company, or several beside one another, and what its
/// pages are narrowed to.
///
/// The center has no company of its own beside the app's: it is the legal entity that is chosen
/// everywhere, and choosing one here brings its books into view. Kept here is what no other page knows:
/// several companies asked for by name, and a brand, an activity or a market of the company they belong
/// to. A part of `FiltersController`, and dropped with it when the reader changes.
class StrategyView extends ChangeNotifier {
  StrategyView(this._entities, this._reading);

  final LegalScope _entities;

  /// The days, the tax basis and the currency the whole app is read in.
  final Map<String, String> Function(StrategyFilter filter) _reading;

  /// The company a link names, until the list says whether it is open to this reader.
  int? _named;
  int? _refused;
  List<int> _group = const [];
  final Map<StrategyFilter, Chosen> _kept = {};

  int _depth = 0;
  Object _reader = Object();

  /// `GET /strategy/center/companies`, as it was answered last: whether the center is on, and the
  /// companies this reader may know of, each with whether it is on for it and why it is closed to them.
  Map<String, dynamic>? directory;

  /// Keeps the list, and settles what a link asked for: the company it named is chosen where it is on
  /// the list, and is refused where it is not. The books of the one that was chosen.
  List<int> remember(Map<String, dynamic> answer) {
    directory = answer;
    _isKept = true;
    final id = _named;
    if (id == null) return const [];

    _named = null;
    final row = companies.where((row) => row['id'] == id).firstOrNull;
    if (row == null) {
      _refused = id;

      return const [];
    }
    _entities.chooseEntity(id);

    return booksOf(row);
  }

  /// The next page asks anew which companies are open. A link and a notice begin like that, because
  /// what they lead to was written down for somebody who might read it then.
  void askAgain() => _isKept = false;

  bool _isKept = true;

  /// The list, as long as a page may still open on it.
  Map<String, dynamic>? get kept => _isKept ? directory : null;

  List<Map<String, dynamic>> get companies => [
    for (final row in listOf(directory?['companies'])) mapOf(row),
  ];

  /// The companies in Odoo whose books stand behind one of [companies].
  static List<int> booksOf(Map<String, dynamic> row) => [
    for (final id in listOf(row['books'])) idOf(id),
  ];

  bool isOpenFor(Map<String, dynamic> row) =>
      directory?['is_on'] == true && row['closed'] == null && row['is_on'] == true;

  /// The company in view, or null where the one a link named is not open to this reader, or none is.
  /// Whoever chose other companies outside the center finds it on one of those.
  Map<String, dynamic>? companyFor(Set<int> books) {
    if (_refused != null) return null;
    bool isNear(Map<String, dynamic> row) => booksOf(row).any(books.contains);

    final rows = companies;
    final chosen = rows.where((row) => row['id'] == _entities.entity).firstOrNull;
    if (chosen != null && (booksOf(chosen).isEmpty || isNear(chosen))) return chosen;
    final near = rows.where(isNear);

    return near.where(isOpenFor).firstOrNull ??
        rows.where(isOpenFor).firstOrNull ??
        near.firstOrNull ??
        rows.firstOrNull;
  }

  /// A link named a company that is not on the list, and nothing was chosen since.
  bool get wasRefused => _refused != null;

  /// Several companies beside one another, by number, as far as they are open. Empty while one is read.
  List<int> get group => [
    for (final row in companies)
      if (_group.contains(row['id']) && isOpenFor(row)) idOf(row['id']),
  ];

  /// The same as they are asked for: also those of the choice that are closed or off, as far as they
  /// are on the list, because the server leaves them out itself and says why. Empty where none is
  /// open.
  List<int> get asked => group.isEmpty
      ? const []
      : [
          for (final row in companies)
            if (_group.contains(row['id'])) idOf(row['id']),
        ];

  /// How many records are open, one over the other, that each came out of a list of several companies.
  int get depth => _depth;

  /// One company. A page that reads one at a time leaves the several that were asked for elsewhere as
  /// they are, with [alone] false.
  void chooseCompany(int id, {bool alone = true}) {
    if (_entities.entity != id || (alone && _group.isNotEmpty)) _dropWhatIsOfACompany();
    _entities.chooseEntity(id);
    _refused = _named = null;
    if (alone) _group = const [];
    notifyListeners();
  }

  /// Several companies beside one another. One alone is that company.
  void chooseGroup(Iterable<int> ids) {
    final several = ids.toSet().toList()..sort();
    if (several.isEmpty) return;
    if (several.length == 1) return chooseCompany(several.single);
    _dropWhatIsOfACompany();
    _refused = _named = null;
    _group = several;
    notifyListeners();
  }

  void _dropWhatIsOfACompany() => _kept.removeWhere((filter, _) => filter.isOfACompany);

  Chosen? chosen(StrategyFilter filter) => _kept[filter];

  /// Sets what the center keeps itself, all of it in one step.
  void narrow(Map<StrategyFilter, Chosen?> to) {
    var isAnother = false;
    for (final MapEntry(key: filter, value: chosen) in to.entries) {
      assert(filter.isKeptHere, '$filter is set for the whole app');
      if (_kept[filter]?.value == chosen?.value) continue;
      isAnother = true;
      chosen == null ? _kept.remove(filter) : _kept[filter] = chosen;
    }
    if (isAnother) notifyListeners();
  }

  /// What a page is narrowed to, as the parameters of a request: the filters it follows and no others.
  Map<String, String> query(Set<StrategyFilter> takes) => {
    for (final filter in StrategyFilter.values)
      if (takes.contains(filter))
        if (filter.isKeptHere) filter.name: ?_kept[filter]?.value else ..._reading(filter),
  };

  /// The same as an address has it, which calls the tax basis by a shorter name.
  Map<String, String> inAddress(Set<StrategyFilter> takes) => {
    for (final MapEntry(:key, :value) in query(takes).entries)
      key == 'tax_basis' ? 'basis' : key: value,
  };

  /// Reads one company for as long as [work] lasts, which is while a record is open that came out of a
  /// list of several. The list behind it is of all of them as before.
  Future<void> reading(int company, Future<void> Function() work) async {
    final (reader, group, kept) = (_reader, _group, {..._kept});
    _depth += 1;
    _group = const [];
    _dropWhatIsOfACompany();
    notifyListeners();
    var isTheirs = false;
    try {
      await _entities.reading(company, () async {
        try {
          await work();
        } finally {
          // The page that is closing has to stand below before its company changes back, or it asks once
          // more for the other one. Whoever reads after them begins with nothing of theirs.
          isTheirs = identical(reader, _reader);
          if (isTheirs) {
            _depth -= 1;
            _group = group;
            _kept
              ..clear()
              ..addAll(kept);
          }
        }
      });
    } finally {
      if (isTheirs) notifyListeners();
    }
  }

  /// Takes up what a link says: the company or the companies it names, and what it narrows them to.
  /// What it does not say stays as it is, and nothing nobody could have chosen is taken from it.
  void readAddress(Uri address) {
    final said = address.queryParameters;
    final several = _numbersIn(said['entities']);
    final one = int.tryParse(said['entity'] ?? '');

    if (several.isNotEmpty) {
      chooseGroup(several);
    } else if (one != null && one > 0) {
      if (one != _entities.entity || _group.isNotEmpty) _dropWhatIsOfACompany();
      _group = const [];
      _refused = null;
      _named = one;
    }
    narrow({
      for (final filter in StrategyFilter.values)
        if (filter.isKeptHere)
          if (_readable(filter, said[filter.name]) case final value?)
            filter: (
              value: value,
              named: _kept[filter]?.value == value ? _kept[filter]?.named : null,
            ),
    });
  }

  static Set<int> _numbersIn(String? said) => {
    for (final one in (said ?? '').split(','))
      if (RegExp(r'^[1-9]\d*$').hasMatch(one)) int.parse(one),
  };

  static String? _readable(StrategyFilter filter, String? said) {
    final value = said?.trim() ?? '';
    if (value.isEmpty || value.length > 120) return null;
    if (filter == StrategyFilter.country && !RegExp(r'^[A-Z]{2}$').hasMatch(value)) return null;

    return value;
  }

  void reset() {
    _reader = Object();
    _depth = 0;
    _named = _refused = null;
    _group = const [];
    _kept.clear();
    directory = null;
    notifyListeners();
  }
}
