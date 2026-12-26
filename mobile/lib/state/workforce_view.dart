import 'package:flutter/foundation.dart';

import '../data/workforce/last_answers.dart';
import '../models/json.dart';
import 'legal_scope.dart';

/// What the workforce center can be narrowed to beside an office, in the order it is offered in: the web's
/// `FILTERS` (`lib/workforce/filters.js`).
enum WorkforceFilter {
  /// One company of a group. The office of a single company has nothing to choose there.
  entity,
  department,
  role,

  /// Those of the whole app.
  days;

  /// A thing of one office, which none takes along into the next.
  bool get isOfAnOffice => this != days;
}

/// The two ways to read a page that can be drawn as an office.
enum OfficeWay { office, management }

/// What a filter is set to: as the server knows it, and what it is called in both languages where that is
/// known. A link names the first alone.
typedef OfChoice = ({String value, Map<String, dynamic>? named});

/// How an office is told from the others: by its number, and a company that has none yet by its own.
String? keyOfOffice(Map<String, dynamic>? office) => switch (office) {
  null => null,
  {'id': final Object id} => '$id',
  _ => 'company-${mapOf(listOf(office['companies']).firstOrNull)['id']}',
};

/// Which office the workforce center is looking at, what its pages are narrowed to, and which way they are
/// read.
///
/// The office of a company is that of the legal entity chosen everywhere in the app, so moving to another
/// company moves here too. A group is one office of its own and holds until another company is chosen. A
/// part of `FiltersController`, and dropped with it when the reader changes.
class WorkforceView extends ChangeNotifier {
  WorkforceView(this._entities, this._days);

  final LegalScope _entities;

  /// The days the whole app is read in, as parameters.
  final Map<String, String> Function() _days;

  /// The office chosen, by [keyOfOffice], and the company that was chosen in the app at the time.
  String? _office;
  int? _under;
  final Map<WorkforceFilter, OfChoice> _kept = {};
  String? _picked;

  /// What a link names, until the list says whether it is open to this reader.
  ({int? office, int? entity, Map<WorkforceFilter, OfChoice> narrowed, String? picked})? _named;
  bool _isRefused = false;

  OfficeWay _way = OfficeWay.office;
  bool _isKept = true;

  /// `GET /workforce/center/offices`, as it was answered last.
  Map<String, dynamic>? directory;

  /// The list, as long as a page may still open on it.
  Map<String, dynamic>? get kept => _isKept ? directory : null;

  /// The next page asks anew which offices are open. A link and a notice begin like that, because what they
  /// lead to was written down for somebody who might read it then.
  void askAgain() => _isKept = false;

  bool get isOn => directory?['on'] == true;

  List<Map<String, dynamic>> get offices => [
    for (final row in listOf(directory?['offices'])) mapOf(row),
  ];

  /// It is open to this reader and is not off. One that rests can be read.
  bool isOpenFor(Map<String, dynamic> office) =>
      isOn &&
      office['id'] != null &&
      office['why'] == null &&
      const {'on', 'paused', 'stopped'}.contains(office['state']);

  static List<Map<String, dynamic>> companiesOf(Map<String, dynamic> office) => [
    for (final row in listOf(office['companies'])) mapOf(row),
  ];

  static bool isGroup(Map<String, dynamic>? office) => office?['kind'] == 'group';

  Map<String, dynamic>? officeCalled(String? key) =>
      offices.where((one) => keyOfOffice(one) == key).firstOrNull;

  Map<String, dynamic>? _ofCompany(int? id) => id == null
      ? null
      : offices
            .where((one) => !isGroup(one) && companiesOf(one).firstOrNull?['id'] == id)
            .firstOrNull;

  /// The office in view, whether it is open or not. Null where none is this reader's.
  Map<String, dynamic>? get office {
    final chosen = officeCalled(_office);
    if (chosen != null && _under == _entities.entity) return chosen;

    return _ofCompany(_entities.entity) ??
        chosen ??
        offices.where(isOpenFor).firstOrNull ??
        offices.firstOrNull;
  }

  /// A link named an office that is not on the list, and nothing was chosen since.
  bool get wasRefused => _isRefused;

  /// Goes on without the office a link named.
  void forgetNamed() {
    _isRefused = false;
    notifyListeners();
  }

  void remember(Map<String, dynamic> answer) {
    directory = answer;
    _isKept = true;
    final named = _named;
    _named = null;
    if (named != null) {
      final found = named.office != null
          ? offices.where((one) => one['id'] == named.office).firstOrNull
          : _hasCompany(office, named.entity)
          ? office
          : _ofCompany(named.entity);
      _isRefused = found == null;
      if (found != null) {
        if (keyOfOffice(found) != keyOfOffice(office)) _choose(found);
        _narrow({
          ...named.narrowed,
          if (named.entity case final id?) WorkforceFilter.entity: (value: '$id', named: null),
        });
        if (named.picked case final who?) _picked = who;
      }
    }
    notifyListeners();
  }

  static bool _hasCompany(Map<String, dynamic>? office, Object? id) =>
      isGroup(office) && companiesOf(office!).any((one) => '${one['id']}' == '$id');

  void choose(String key) {
    final one = officeCalled(key);
    if (one == null) return;
    _choose(one);
    notifyListeners();
  }

  void _choose(Map<String, dynamic> office) {
    if (!isGroup(office)) {
      if (companiesOf(office).firstOrNull?['id'] case final int id) _entities.chooseEntity(id);
    }
    // A department, a role and whoever was picked belong to the office that is left.
    _kept.clear();
    _picked = null;
    _office = keyOfOffice(office);
    _under = _entities.entity;
    _isRefused = false;
  }

  /// What is kept is about the office in view, and not about one that was left by way of the app's own
  /// choice of a company.
  bool get _isOurs => _office == keyOfOffice(office) && _under == _entities.entity;

  /// What a filter is set to, or null where it leaves nothing out. The days are the app's.
  OfChoice? chosen(WorkforceFilter filter) {
    if (!filter.isOfAnOffice || !_isOurs) return null;
    final one = _kept[filter];

    return filter == WorkforceFilter.entity && !_hasCompany(office, one?.value) ? null : one;
  }

  /// Sets what the center keeps itself, all of it in one step.
  void narrow(Map<WorkforceFilter, OfChoice?> to) {
    _narrow(to);
    notifyListeners();
  }

  void _narrow(Map<WorkforceFilter, OfChoice?> to) {
    if (to.isEmpty || office == null) return;
    _own();
    for (final MapEntry(key: filter, value: chosen) in to.entries) {
      assert(filter.isOfAnOffice, 'the days are set for the whole app');
      chosen == null ? _kept.remove(filter) : _kept[filter] = chosen;
    }
  }

  /// From here on what is kept is of the office in view.
  void _own() {
    if (_isOurs) return;
    _kept.clear();
    _picked = null;
    _office = keyOfOffice(office);
    _under = _entities.entity;
  }

  /// What a page is narrowed to, as the parameters of a request and of an address: the filters it follows
  /// and no others.
  Map<String, String> query(Set<WorkforceFilter> takes) => {
    for (final filter in WorkforceFilter.values)
      if (takes.contains(filter))
        if (filter.isOfAnOffice) filter.name: ?chosen(filter)?.value else ..._days(),
  };

  /// Which way a page that can be drawn is read. It stays from page to page.
  OfficeWay get way => _way;

  void readAs(OfficeWay way) {
    if (_way == way) return;
    _way = way;
    notifyListeners();
  }

  /// Who or what is chosen in either view, `d12` for an employee, `u7` for a colleague, or a room.
  String? get picked => _isOurs ? _picked : null;

  void pick(String? id) {
    if (office == null || picked == id) return;
    _own();
    _picked = id;
    notifyListeners();
  }

  /// Takes up what a link says: the office or the company it names, and what it narrows that to. What it
  /// does not say stays as it was chosen.
  void readAddress(Uri address, {Set<WorkforceFilter> takes = const {}, bool isDrawn = false}) {
    final said = address.queryParameters;
    final (id, entity) = (_numberIn(said['office']), _numberIn(said['entity']));
    final narrowed = {
      for (final filter in const [WorkforceFilter.department, WorkforceFilter.role])
        if (takes.contains(filter))
          if (_wordIn(said[filter.name]) case final value?) filter: (value: value, named: null),
    };
    final picked = isDrawn ? _wordIn(said['picked']) : null;
    _isRefused = false;
    if (isDrawn) {
      _way = OfficeWay.values.where((one) => one.name == said['view']).firstOrNull ?? _way;
    }
    if (id != null || entity != null) {
      _named = (office: id, entity: entity, narrowed: narrowed, picked: picked);
    } else {
      _narrow(narrowed);
      if (picked != null && office != null) {
        _own();
        _picked = picked;
      }
    }
    notifyListeners();
  }

  static int? _numberIn(String? said) =>
      RegExp(r'^[1-9]\d{0,14}$').hasMatch(said ?? '') ? int.parse(said!) : null;

  static String? _wordIn(String? said) {
    final word = said?.trim() ?? '';

    return word.isEmpty || word.length > 120 ? null : word;
  }

  /// What the pages that tell how the house stands were told last.
  final lastAnswers = LastAnswers();

  void reset() {
    lastAnswers.forget();
    _office = _under = _picked = null;
    _named = null;
    _isRefused = false;
    _way = OfficeWay.office;
    _kept.clear();
    directory = null;
    notifyListeners();
  }
}
