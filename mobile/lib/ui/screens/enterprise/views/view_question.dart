/// What a page told by the server is asked: which one, for which days, against which, in which currency, and what it
/// is narrowed to.
///
/// The days, the currency and the tax are the whole app's, and go along from page to page; what a page is compared
/// with goes along within its area. What it is narrowed to belongs to the page and to the companies it was chosen
/// for: a brand of one company is none of the next.
library;

import 'package:flutter/foundation.dart';

import '../../../../data/enterprise/views_repository.dart' show narrowing;
import '../../../../models/enterprise_view.dart';
import '../../../../state/app_state.dart';

class ViewQuestion extends ChangeNotifier {
  ViewQuestion(this.filters, Map<String, String> said, {required this.area})
    : _named = _wordIn(said['view']),
      against = _comparisons.contains(said['against']) ? said['against'] : null {
    _narrowed = {for (final name in narrowing) name: ?_wordIn(said[name])};
    _page = switch (int.tryParse(said['page'] ?? '')) {
      final page? when page > 1 => page,
      _ => null,
    };
    _sort = _wordIn(said['sort']);
  }

  static const _comparisons = ['previous', 'last_year'];

  final FiltersController filters;
  final String area;

  /// The page a link names, or somebody chose. Null until the server has said which there are.
  String? _named;
  String? against;
  late Map<String, String> _narrowed;
  int? _page;
  String? _sort;

  /// Whose it is, once that is known.
  String? _companies;

  /// The pages of the area, for the companies in view. Null until they are known.
  List<ViewHead>? offered;

  /// The page of the last answer and what there is to choose on it, which stay while another is asked for.
  ViewHead? head;
  Map<String, List<ChoiceOf>> choices = const {};

  /// The asking whose answer is still waited for. What comes of an earlier one, of another page or of other companies
  /// says nothing of the page in view.
  Object? _asking;

  /// Counts up with every other page of rows or order, which is asked for with the last answer still in sight.
  int turn = 0;

  bool _isGone = false;

  @override
  void dispose() {
    _isGone = true;
    super.dispose();
  }

  /// An answer can arrive after its page was left.
  @override
  void notifyListeners() {
    if (!_isGone) super.notifyListeners();
  }

  static String? _wordIn(String? said) {
    final word = said?.trim() ?? '';

    return word.isEmpty || word.length > 200 ? null : word;
  }

  String? get view => _named;
  Map<String, String> get narrowed => Map.unmodifiable(_narrowed);
  String? get sort => _sort;

  /// Something narrows the page beside its days, so that nothing found is not nothing there.
  bool get isNarrowed => _narrowed.isNotEmpty;

  /// How many are set besides the days, wherever they are chosen.
  int get set =>
      _narrowed.length +
      (against == null ? 0 : 1) +
      (filters.currency == null ? 0 : 1) +
      (filters.taxBasis == 'including_tax' ? 1 : 0);

  /// What it is asked beside the companies and the days, which go with every request of the center.
  Map<String, String> get asked => {
    'against': ?against,
    'currency': ?filters.currency,
    'tax_basis': filters.taxBasis,
    ..._narrowed,
    if (_page case final page?) 'page': '$page',
    'sort': ?_sort,
  };

  /// The same without the rows in sight: another of these is another answer altogether.
  String get scope =>
      '$view ${{...asked}
        ..remove('page')
        ..remove('sort')}';

  /// Told by the page what it is about. What was chosen for others is chosen no longer.
  void isAbout(Iterable<int> companies) {
    final now = companies.join(',');
    if (_companies != null && _companies != now) {
      _narrowed = {};
      _page = null;
      offered = null;
      _letGo();
    }
    _companies = now;
  }

  /// The pages of the area have arrived, for [companies]. Those of others are none of this one's. Where nobody named one, the one that was read last is read again, or the
  /// first. One that is named and not among them is asked for all the same: whether it is theirs is the server's
  /// to say.
  void learnOffered(Iterable<int> companies, List<ViewHead> views) {
    if (companies.join(',') != _companies) return;
    offered = views;
    _settle();
    notifyListeners();
  }

  void _settle() {
    final views = offered ?? const <ViewHead>[];
    final last = filters.enterprise.lastRead[area];
    _named ??= (views.where((one) => one.key == last).firstOrNull ?? views.firstOrNull)?.key;
    if (_named case final view? when views.any((one) => one.key == view)) {
      filters.enterprise.lastRead[area] = view;
    }
  }

  void open(String view) {
    if (view == _named) return;
    _named = view;
    _forget();
    _settle();
    notifyListeners();
  }

  /// Back to what the area opens with.
  void leave() {
    _named = null;
    filters.enterprise.lastRead.remove(area);
    _forget();
    _settle();
    notifyListeners();
  }

  void _forget() {
    _narrowed = {};
    _page = null;
    _sort = null;
    _letGo();
  }

  void _letGo() {
    _asking = null;
    head = null;
    choices = const {};
  }

  /// Begins to ask. What is returned names this asking to [learn] and to [forget].
  Object ask() => _asking = Object();

  /// An answer has arrived: what there is to choose is known.
  void learn(Object asking, ViewAnswer answer) {
    if (asking != _asking) return;
    final isNew = head?.key != answer.view.key;
    head = answer.view;
    choices = answer.choices;
    if (isNew) notifyListeners();
  }

  /// The page is closed to this reader, or there is none: no name out of it stays to be chosen.
  void forget(Object asking) {
    if (asking != _asking) return;
    _letGo();
    notifyListeners();
  }

  /// Any other choice begins at the first page of its rows.
  void narrow(Map<String, String> narrowed, {required String? against}) {
    _narrowed = {for (final name in narrowing) name: ?_wordIn(narrowed[name])};
    this.against = _comparisons.contains(against) ? against : null;
    _page = null;
    notifyListeners();
  }

  void widen() {
    _narrowed = {};
    _page = null;
    notifyListeners();
  }

  /// Without anything a link says of it, where the server cannot read what it says.
  void beginAgain() {
    _narrowed = {};
    _page = null;
    _sort = null;
    against = null;
    filters.setPreset('last_30_days');
    filters.setCurrency(null);
    filters.setTaxBasis('excluding_tax');
    notifyListeners();
  }

  void askForRows({int? page, String? sort}) {
    if (sort != null) _sort = _wordIn(sort);
    _page = page == null || page == 1 ? null : page;
    turn++;
    notifyListeners();
  }
}
