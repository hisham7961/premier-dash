/// What the pages of the app say and do, written down so that two releases can be held beside each
/// other: the half of `live_tour.dart` that `tools/screens/tour-phone.mjs --says` asks for.
///
/// A page is taken down as a tree of what is drawn and of what a program that reads it aloud is given,
/// without a word of how it is laid out or which parts it is made of. Whoever reads the tree makes
/// figures with their names, words, buttons and fields of it (`tools/screens/tour/phone-says.mjs`).
/// Everything that opens is opened. What a press changed is put back before the next, so that each
/// press is made on the page as somebody finds it.
part of 'live_tour.dart';

/// Of one page no more than this is pressed, for no longer than this. Of a second record of a kind,
/// less: it holds what the first held, with other figures.
/// The number ends a page and not the time, which a busy machine takes more of: two releases are gone through equally far.
/// `TOUR_MOST` and `TOUR_MINUTES` give a page more of both, for whoever looks for one press on a machine of their own.
final _mostTold = int.parse(_env['TOUR_MOST'] ?? '240');
const _mostToldAgain = 8;
final _longestTold = Duration(minutes: int.parse(_env['TOUR_MINUTES'] ?? '12'));
const _mostForPages = 40;
const _longestForPages = Duration(minutes: 2);

/// How many choices of a menu, and how many ways to send a form, are gone through to their end. A sheet with more
/// choices of one kind than the second is a menu as well: the fourth says of the page what the third said.
/// `TOUR_CHOICES` has more of them gone through, where two releases lay the same choices in another order.
final _choicesTold = int.parse(_env['TOUR_CHOICES'] ?? '3');
const _fewChoices = 7;

/// What shows the rest of a list where it stands, and how many folded parts of a page that is longer than what is
/// looked at are opened at once.
final _showsAll = RegExp('^(عرض|اعرض) (الكل|كل |.*كلها)|^Show (all|every)|^See all');
const _atOnce = 12;

/// A form may ask one thing after another: what leads on stands there again, over other words, and so does what was
/// pressed where the app asks whether it is meant. So many steps of one form are gone, and on a page itself only by a
/// press that is called so.
const _stepsTold = 8;
final _leadsOn = RegExp(r'^(متابعة|التالي|Continue|Next)$');

/// One step on the way to what is told: the line of code it is at, and what it says.
/// What was pressed: the lines of code it stands in, its words, and which of those lines it is.
typedef _Step = ({String way, String words, int nth});

/// What is known of a form that lies open: what offers a choice in it, what shows more of it, and what may send it,
/// each with the way to it. The last is what leaves an empty form as it is or only says what is missing, and of those
/// what stands lowest.
class _Form {
  final askers = <_Step>[];
  final holders = <_Step>[];
  final senders = <({List<_Step> steps, List<String> path, _Step step, int rank, double low})>[];

  /// Whether anything can be written in it, folded away or not.
  var hasFields = false;

  Iterable<({List<_Step> steps, List<String> path, _Step step, int rank, double low})> get likely =>
      senders.toList()..sort((a, b) => a.rank != b.rank ? a.rank - b.rank : a.low.compareTo(b.low));
}

/// What a press made of the layer it stands on, yet to be gone through: the presses that lead there, how they are named,
/// how many they are, what was free there that had not been tried, whether something there is still folded, whether the
/// last of them has sent something, and what is to be pressed there once more, by the lines of code it stands in.
typedef _State = ({
  List<_Step> steps,
  List<String> path,
  int far,
  List<_Place> free,
  bool isShut,
  bool hasSent,
  bool isOther,
  Set<String> again,
});

class _Teller {
  _Teller(this.tour);

  final _Tour tour;
  WidgetTester get tester => tour.tester;
  LiveClient get _client => tour._client;
  List<Route<dynamic>> get _open => tour._layers.open;

  /// Forms that were told in a run before this one, stops that are done, and what the app draws itself.
  late final _painters = _listed('TOUR_PAINTERS', '').toSet();
  late final _done = switch (_env['TOUR_DONE']) {
    final file? => (jsonDecode(File(file).readAsStringSync()) as List).cast<String>().toSet(),
    _ => const <String>{},
  };

  final _sights = <Json>[];
  final _clock = Stopwatch();
  var _presses = 0;
  var _left = 0;
  var _most = _mostTold;
  var _pictures = 0;
  var _records = 0;
  var _page = '';
  String? _from;

  /// What was opened where it stands, by the lines of code it is at and its words.
  final _unfolded = <String>{};

  /// Pages that a press led to, and the way there. One that no address opens is told at the end.
  final _later = <String, ({_Stop stop, List<_Step> steps, bool isSame})>{};
  final _ways = <Json>[];

  /// What the release before pressed on each page, and what each page asked for when it was opened (`TOUR_WENT`). The same
  /// is chosen here and the same record opened: of two hundred figures or eight parts of a page a few are gone through.
  late final _went = switch (_env['TOUR_WENT']) {
    final file? => jsonDecode(File(file).readAsStringSync()) as Json,
    _ => const <String, dynamic>{},
  };
  var _pressedThen = const <String>{};

  /// What was pressed on the page itself, and what is still to be pressed there as a choice made it.
  var _triedHere = <String>{};
  final _due = <_State>[];

  Set<String> _wentTo(String page, String what, [String? address]) => {
    for (final key in [?address, page.split(' ').last])
      ...((_went[key] as Json?)?[what] as List? ?? const []).cast<String>(),
  };

  static final _marks = RegExp('[\u200e\u200f\u2066-\u2069]');

  bool _isWent(_Place place) {
    final words = place.words.replaceAll(_marks, '').replaceFirst(RegExp(r'…$'), '').trim();

    return words.length > 1 &&
        _pressedThen.any((one) => one.startsWith(words) || words.startsWith(one));
  }

  /// The first record of each kind, in the order of the addresses. It is gone through whole and the others in part, and
  /// it is the same one in every release, whichever share of the walk comes to it first.
  late final Set<String> _firsts;

  void begin(List<_Stop> stops) {
    final kinds = <String>{};
    _firsts = {
      for (final (name: _, :address, open: _) in stops)
        if (address != null && kinds.add(_kindOf(address))) address,
    };
    // A shadow is drawn as it is on a phone, and not as the line that tests draw in its place.
    debugDisableShadows = false;
    if (_env['TOUR_TOLD'] case final file?) {
      tour._pressed.addAll((jsonDecode(File(file).readAsStringSync()) as List).cast<String>());
    }
  }

  /// `/legal/cases/5?entity=1` and `/legal/cases/7` are of one kind: an address without its numbers and without whom it is
  /// asked for. The controls and the technology of the law have a page for the records of each field, and it is one page.
  static String _kindOf(String address) {
    final Uri(:path, :queryParameters) = Uri.parse(address);
    final asked = queryParameters.keys.where((one) => !_whose.contains(one)).toList()..sort();

    return [
      path
          .replaceFirst(RegExp(r'^/legal/(?:controls|technology)/\w+(?=/)'), '/legal/controls/#')
          .replaceAll(RegExp(r'/\d+(?=/|$)'), '/#'),
      ...asked,
    ].join(' ');
  }

  static const _whose = {
    'entity',
    'office',
    'companies',
    'companies[]',
    'currency',
    'range',
    'tax_basis',
  };

  // ── One stop ────────────────────────────────────────────────────────────────────────────

  Future<void> tell(_Stop stop) async {
    if (_done.contains(stop.name)) return;
    _start();
    if (!await _begin(stop)) {
      if (stop.address case final address?) return tour._say('none $address');
      throw StateError('it stood in the menu at the start, and does not now');
    }

    await _tell(stop, tour._classes.join(' '));
  }

  /// The pages that were only ever reached by a press, once every address and every tab was opened.
  Future<void> tellTheRest(List<_Stop> stops) async {
    if (_env['TOUR_LATER'] case final file?) {
      for (final one in (jsonDecode(File(file).readAsStringSync()) as List).cast<Json>()) {
        final stop = stops.where((each) => each.name == one['stop']).firstOrNull;
        if (stop == null) continue;
        _later.putIfAbsent(
          one['page']! as String,
          () => (
            stop: stop,
            isSame: one['same'] == true,
            steps: [
              for (final step in (one['steps']! as List).cast<Json>())
                (
                  way: step['way']! as String,
                  words: step['words']! as String,
                  nth: step['nth'] as int? ?? 0,
                ),
            ],
          ),
        );
      }
    }
    while (_later.isNotEmpty) {
      final MapEntry(key: page, value: (:stop, :steps, isSame: _)) = _later.entries.first;
      _later.remove(page);
      if (_done.contains(page) || _isTold(page)) continue;
      if (!(tour._only?.hasMatch(page) ?? true)) continue;
      tour._say('at ${1000 + _records} $page');
      final own = (
        name: page,
        address: null,
        open: () async {
          if (!await stop.open()) return false;
          for (final step in steps) {
            await _whole();
            if (!await _again(step, inOtherWords: true)) return false;
          }
          return true;
        },
      );
      _start();
      _from = stop.name;
      if (await _begin(own) && tour._classes.join(' ') == page) await _tell(own, page);
    }
  }

  /// Whether a page of this name was told in this run or in the one that is taken up again.
  bool _isTold(String page) =>
      tour._pressed.contains('page $page') || tour._mark('page $page').existsSync();

  void _start() {
    _sights.clear();
    _ways.clear();
    _unfolded.clear();
    _due.clear();
    _client.forget();
    _presses = _left = 0;
    _clock
      ..reset()
      ..start();
  }

  /// Whether this is another page than the one that is told, and takes it down as where a press leads.
  bool _isElsewhere(_Stop stop, List<_Step> steps, List<String> path, String page) {
    final classes = tour._classes;
    if (!classes.any((one) => one.endsWith('Screen')) || classes.join(' ') == page) return false;
    if (_open.last is! PageRoute<dynamic>) return false;
    final other = classes.join(' ');
    _sights.add({
      'path': path,
      'told': 'elsewhere',
      'form': 'page $other',
      'classes': classes,
      'asks': _asks(),
    });
    final asked = {for (final one in _asks()) _asksFor(one)};
    final isSame = _wentTo(other, 'asks').any(asked.contains);
    if (!_isTold(other) &&
        (isSame && _later[other]?.isSame != true || !_later.containsKey(other))) {
      _later[other] = (stop: stop, steps: steps, isSame: isSame);
      _ways.add({
        'page': other,
        if (isSame) 'same': true,
        'stop': stop.name,
        'steps': [
          for (final (:way, :words, :nth) in steps) {'way': way, 'words': words, 'nth': nth},
        ],
      });
    }

    return true;
  }

  /// An address that was asked, without for whom, since when, and how many of what comes. `asksFor` in `tour-phone.mjs`
  /// says the same of what the release before asked.
  static String _asksFor(Json one) {
    final [path, ...rest] = '${one['to']}'.split('?');
    final asked = [
      for (final each in rest.join('?').split('&'))
        if (each.isNotEmpty) Uri.decodeQueryComponent(each),
    ];

    return [
      path.replaceFirst(RegExp(r'^/api/v\d+'), ''),
      ...asked.where((each) => !_ofWhom.hasMatch(each)).toList()..sort(),
    ].join(' ');
  }

  static final _ofWhom = RegExp(
    r'^(?:entity|office|companies(?:\[\])?|currency|range|start|end|tax|tax_basis|limit|direction|sort|page|per_page)=',
  );

  Future<void> _tell(_Stop stop, String page) async {
    _page = page;
    _pressedThen = _wentTo(page, 'words', stop.address);
    // A page that has an address was told under it. A row of the menu says no more than where it leads.
    final isNew = tour._isFirst('page $page');
    if (stop.address == null && !isNew) return _write(stop, page, led: true);
    final isFirst = stop.address == null || _firsts.contains(stop.address);
    // A further record is gone through in part, and what the release before pressed on this one is within that part.
    final then = (_went[stop.address] as Json?)?['words'] as List? ?? const [];
    _most = !isFirst
        ? _mostToldAgain + 2 * math.min(then.length, 12)
        : _isAfterPages
        ? _mostForPages
        : _mostTold;
    try {
      await _sight(const [], pictures: true);
      final folds = _isAfterPages ? null : await _unfold(stop, const [], const [], 0);
      if (folds != null) await _begin(stop);
      if (_env['TOUR_PRESS'] != '0') {
        await _within(stop, const [], const [], _open.length, 0, folds: folds ?? const []);
      }
      if (tour._states.isNotEmpty && isFirst) await _heldBack(stop);
    } finally {
      // Where the page broke, what was told of it until then is kept, and the fault with it.
      if (_sights.isNotEmpty) _write(stop, page);
    }
  }

  /// What takes how long, for whoever asks with `TOUR_TRACE`. Whoever watches over the walk hears that it goes on.
  void _trace(String words) {
    File('${tour._directory}/alive-${tour._share.first}').writeAsStringSync('$_presses');
    if (_env['TOUR_TRACE'] case final file?) {
      File(file).writeAsStringSync('${_clock.elapsedMilliseconds} $words\n', mode: FileMode.append);
    }
  }

  Future<bool> _begin(_Stop stop) async {
    await tour._home();
    _client.asked.clear();

    return stop.open();
  }

  void _write(_Stop stop, String page, {bool led = false}) {
    File('${tour._directory}/told-${tour._share.first}-${_records++}.json').writeAsStringSync(
      jsonEncode({
        'name': stop.name,
        'address': stop.address,
        'page': page,
        'reader': tour._reader,
        'language': tour._language,
        'led': led,
        'sights': _sights,
        'later': _ways,
        'from': _from,
        'left': _left,
        'seconds': _clock.elapsed.inSeconds,
      }),
    );
  }

  /// The page once more for each state, with its answers held back.
  Future<void> _heldBack(_Stop stop) async {
    final isTab = _open.length == 1;
    for (final state in tour._states) {
      await tour._home();
      _client
        ..held.clear()
        ..hold = state;
      try {
        if (isTab) await tour._anew();
        if (await stop.open()) await _sight(const [], state: state, pictures: true);
      } finally {
        _client.hold = null;
      }
    }
    if (isTab) await tour._anew();
  }

  // ── What a press brings ─────────────────────────────────────────────────────────────────

  /// The page that lies at the bottom of what is pressed: where a form lies over it, none that a press
  /// within the form could lead to.
  String _layerPage(int depth) =>
      _open.last is PageRoute<dynamic> ? _page : tour._classes.join(' ');

  bool get _isOver =>
      _presses >= _most || _clock.elapsed > (_isAfterPages ? _longestForPages : _longestTold);

  /// Only the pages that a press leads to are looked for, and nothing of what else it opens is told.
  late final _isAfterPages = _env['TOUR_PRESS'] == 'pages';

  /// Presses everything on the layer that is open, and then what each of those presses brought, so that everything is
  /// pressed as near to the start as it stands. [steps] lead to the layer from the start of the page, [path] names
  /// them, [depth] is how many layers are open, and [far] how many presses it took. [folds] are its folded parts, each
  /// with what lies in it: the rows of a list fold alike, and what one of them offers the next may not.
  Future<void> _within(
    _Stop stop,
    List<_Step> steps,
    List<String> path,
    int depth,
    int far, {
    bool isMenu = false,
    List<_State> folds = const [],
  }) async {
    final form = _Form();
    final tried = <String>{};
    if (path.isEmpty) _triedHere = tried;
    final said = <String>{};
    final states = <_State>[
      (
        steps: steps,
        path: path,
        far: far,
        free: const [],
        isShut: false,
        hasSent: false,
        isOther: false,
        again: const {},
      ),
      ...folds,
    ];
    final deepest = _isAfterPages ? 1 : _deepest;
    var (choices, own, gone) = (0, 0, 0);
    final chosen = <String, int>{};
    await _whole();

    for (var at = 0; at < states.length; at++) {
      final state = states[at];
      if (at > 0) {
        for (final one in state.free.where((one) => state.again.contains(one.way))) {
          tried
            ..remove('${one.line} ${one.words}')
            ..remove(one.way);
        }
        final untried = state.free.where((one) => !_isTried(one, tried));
        if (_isOver) {
          _left += untried.length;
          for (final one in untried.toList()) {
            _isUntried(one, tried);
          }
          continue;
        }
        if (untried.isEmpty && !state.isShut) continue;
        if (!await _return(stop, state.steps, depth)) continue;
      }
      final (seen, under) = (tour._words(), _saidUnder());
      said.addAll(seen);
      final (many, fields) = (form.askers.length, _fields().length);
      if (at == 0) own = fields;
      form.hasFields |= fields > 0;
      var isLost = false;

      while (at == 0 || state.far <= deepest) {
        final places = _free().toList();
        final place = _inTurn(places).where((one) => _isUntried(one, tried)).firstOrNull;
        if (place == null) break;
        final isFold = !_isAfterPages && _shut().any((one) => one.at == place.at);
        if (_isOver || isMenu && choices >= _choicesTold && !_isWent(place)) {
          if (!isMenu) _left++;
          continue;
        }
        final kind = _bare(place.way);
        if ((chosen[kind] ?? 0) >= _choicesTold &&
            !_isWent(place) &&
            places.where((one) => _bare(one.way) == kind).length > _fewChoices) {
          continue;
        }
        _presses++;
        _trace('press ${state.path.join(' > ')} > ${place.words}');
        final step = (
          way: place.way,
          words: place.words,
          nth: places.where((one) => _bare(one.way) == kind).toList().indexOf(place),
        );
        final way = [...state.steps, step];
        final now = [...state.path, place.words];
        final stage = tour._auth.stage;
        final low = tour._height - place.at.dy;
        // What a press on the way here has sent says nothing of this one.
        _client
          ..asked.clear()
          ..wrote.clear();
        await tester.tapAt(place.at);
        await tour._settle();

        var isMoved = false;
        if (tour._auth.stage != stage || _open.isEmpty) {
          _sights.add({'path': now, 'leaves': true, 'asks': _asks()});
          isMoved = true;
        } else if (_open.length > depth) {
          await _opened(stop, way, now, state.far, seen: at == 0 && far == 0 ? seen : null);
          if (_open.length > depth && _open.last is! PageRoute<dynamic>) form.askers.add(step);
          if (_open.length > depth) await tour._back(depth);
          await _whole();
          isMoved = _open.length != depth || !setEquals(tour._words(), seen);
        } else if (_open.length < depth) {
          // It closed what it stands on: a choice was made, or a form was left.
          choices++;
          if (_client.wrote.isEmpty) chosen.update(kind, (many) => many + 1, ifAbsent: () => 1);
          if (!_isElsewhere(stop, way, now, _page) && !_isAfterPages) await _chosen(stop, way, now);
          isMoved = true;
        } else {
          await _whole();
          if (_isElsewhere(stop, way, now, _layerPage(depth))) {
            isMoved = true;
          } else {
            final words = tour._words();
            isMoved = !setEquals(words, seen);
            // Where much of what stood here is gone, its parts hold something else under the names they had.
            final isOther = seen.where((one) => !words.contains(one)).length * 3 > seen.length;
            final free = _free().toList();
            final isNext =
                !_isAfterPages &&
                !isFold &&
                _client.wrote.isEmpty &&
                gone < _stepsTold &&
                (depth > 1 || _leadsOn.hasMatch(place.words)) &&
                !said.containsAll(words) &&
                isOther;
            final again = {
              if (isNext)
                for (final one in free)
                  if (one.words == place.words || _bare(one.way) == _bare(place.way)) one.way,
            };
            if (again.isNotEmpty) gone++;
            // Of a form in steps the first is filled in and led to its end: that goes through all of them.
            if (_client.wrote.isEmpty && (again.isEmpty || at == 0)) {
              // An empty form that is sent says what is missing, and offers nothing it did not offer before.
              final rank = words.containsAll(seen) && free.length <= places.length ? 0 : 1;
              form.senders.add((
                steps: state.steps,
                path: state.path,
                step: step,
                rank: rank,
                low: low,
              ));
            }
            if (isMoved) {
              if (!_isAfterPages) await _sight(now);
              final untried = free
                  .where((one) => !_isTried(one, tried) || again.contains(one.way))
                  .toList();
              final isShut = !_isAfterPages && _stillShut(_unfolded, isChosen: isOther).isNotEmpty;
              if (untried.isNotEmpty && (state.far < deepest || again.isNotEmpty) || isShut) {
                states.add((
                  steps: way,
                  path: now,
                  far: isFold || again.isNotEmpty ? state.far : state.far + 1,
                  free: untried,
                  isShut: isShut,
                  hasSent: _client.wrote.isNotEmpty,
                  isOther: isOther,
                  again: again,
                ));
              }
            } else if (_client.asked.isNotEmpty && !_isAfterPages) {
              _sights.add({'path': now, 'asks': _asks()});
            }
            if (_client.wrote.isEmpty && !_isAfterPages && _isOtherUnder(under)) {
              chosen.update(kind, (many) => many + 1, ifAbsent: () => 1);
              await tour._back(depth - 1);
              await _chosen(stop, way, [...now, 'under it'], asks: const []);
              isMoved = true;
            }
          }
        }
        tour._auth.setApiLocale(tour._language);
        if (path.isEmpty) {
          states.addAll(_due);
          _due.clear();
        }
        if (isMoved) _trace('back');
        if (isMoved && !await _return(stop, state.steps, depth)) {
          // They are not tried by being counted: whoever pressed [steps] may still come to them.
          _left += _free().where((one) => !_isTried(one, tried)).length;
          isLost = true;
          break;
        }
      }

      if (at == 0) continue;
      final isNear = state.steps.length == steps.length + 1;
      if (isNear &&
          !state.hasSent &&
          state.again.isEmpty &&
          (form.askers.length > many || fields > own)) {
        form.holders.add(state.steps.last);
      }
      if (!isLost && !_isAfterPages && _stillShut(_unfolded, isChosen: state.isOther).isNotEmpty) {
        final found = await _unfold(
          stop,
          state.steps,
          state.path,
          state.far,
          isChosen: state.isOther,
        );
        if (found != null) states.addAll(found);
      }
    }

    if (isMenu || _isAfterPages) return;
    if (form.hasFields) await _typed(stop, steps, path, depth);
    await _filledIn(stop, form, depth);
    await _return(stop, steps, depth);
  }

  /// What is asked for while somebody types, and what the key that ends the typing sends: many a list is searched by
  /// nothing else. [steps] lead to the fields.
  Future<void> _typed(_Stop stop, List<_Step> steps, List<String> path, int depth) async {
    if (_isOver || !await _return(stop, steps, depth)) return;
    void told(String by) {
      if (_client.asked.isEmpty) return;
      _sights.add({
        'path': [...path, by],
        'asks': _asks(),
      });
    }

    _presses++;
    _trace('type ${path.join(' > ')}');
    _client
      ..asked.clear()
      ..wrote.clear();
    await _fill();
    await tester.pump(_typingEnds);
    await tour._settle();
    told('typed');
    final many = _fields().where(_isSentByKey).length;
    for (var at = 0; at < math.min(many, _choicesTold); at++) {
      if (at > 0) {
        if (!await _return(stop, steps, depth)) return;
        await _fill();
      }
      final field = _fields().where(_isSentByKey).elementAtOrNull(at);
      if (field == null) return;
      _client
        ..asked.clear()
        ..wrote.clear();
      await tester.showKeyboard(find.byElementPredicate((one) => one == field));
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tour._settle();
      told('typed and sent');
    }
  }

  /// Longer than any page waits for the next letter.
  static const _typingEnds = Duration(milliseconds: 700);

  static bool _isSentByKey(Element field) => (field.widget as EditableText).onSubmitted != null;

  /// A form says what it sends once it is filled in, with what is folded away in it.
  Future<void> _filledIn(_Stop stop, _Form form, int depth) async {
    final isPage = _open.isNotEmpty && _open.last is PageRoute<dynamic>;
    if (!form.hasFields && (isPage || form.askers.isEmpty)) return;
    for (final (steps: way, path: named, :step, rank: _, low: _) in form.likely.take(
      _choicesTold,
    )) {
      if (_isOver) return;
      _presses++;
      _trace('fill ${named.join(' > ')} > ${step.words}');
      if (!await _return(stop, way, depth)) return;
      for (final holder in form.holders.take(_choicesTold)) {
        if (holder == step || way.contains(holder) || !await _again(holder)) continue;
        if (_open.length != depth && !await _return(stop, way, depth)) return;
        await _whole();
      }
      await _answer(form.askers, depth);
      await _fill();
      _client
        ..asked.clear()
        ..wrote.clear();
      final (seen, isFold) = (tour._words(), _shut().any((one) => one.words == step.words));
      if (!await _again(step)) continue;
      final (sends, now) = ([...way, step], [...named, 'filled in', step.words]);
      if (_open.length > depth) {
        await _opened(stop, sends, now, _deepest);
      } else if (!_isElsewhere(stop, sends, now, _layerPage(depth))) {
        await _sight(now, pictures: true);
        if (_open.length == depth && !isFold) await _toTheEnd(stop, step, sends, now, depth, seen);
      }
    }
  }

  /// A form that asks one thing after another is answered to its end. What stands where [step] stood leads on, and at
  /// last sends it; where it stays and says that something is missing, the first choice there is made. [asked] is what the
  /// form said first: what comes back to it leads nowhere.
  Future<void> _toTheEnd(
    _Stop stop,
    _Step step,
    List<_Step> steps,
    List<String> path,
    int depth,
    Set<String> asked,
  ) async {
    var now = path;
    var isChosen = false;
    final told = [asked];
    for (var gone = 1; gone < _stepsTold && _client.wrote.isEmpty && !_isOver; gone++) {
      await _fill();
      final seen = tour._words();
      final next = _free().where((one) => _bare(one.way) == _bare(step.way)).lastOrNull;
      if (next == null) return;
      _presses++;
      now = [...now, next.words];
      _trace('on ${now.join(' > ')}');
      _client
        ..asked.clear()
        ..wrote.clear();
      await tester.tapAt(next.at);
      await tour._settle();
      if (_open.length > depth) return _opened(stop, steps, now, _deepest);
      if (_isElsewhere(stop, steps, now, _open.length == depth ? _layerPage(depth) : _page)) return;
      await _whole();
      final words = tour._words();
      if (_client.wrote.isEmpty && words.containsAll(seen)) {
        // It says what is missing, or nothing at all.
        if (isChosen || !await _chooses(next)) return;
        isChosen = true;
        continue;
      }
      isChosen = false;
      if (_client.wrote.isEmpty && told.any((one) => setEquals(one, words))) return;
      told.add(words);
      await _sight(now, pictures: true);
      if (_open.length < depth) return;
    }
  }

  /// Makes the first choice that stands open, or in what the first press there opens. [next] leads on from it.
  Future<bool> _chooses(_Place next) async {
    final depth = _open.length;
    for (final (node: _, :data, element: _, :box) in tour._used()) {
      final flags = data.flagsCollection;
      if (data.hasAction(SemanticsAction.tap) &&
          (flags.isChecked == ui.CheckedState.isFalse || flags.isSelected == ui.Tristate.isFalse)) {
        await tester.tapAt(box.center);
        await tour._settle();
        await _whole();

        return true;
      }
    }
    for (final place in _free().where((one) => one.way != next.way).take(_choicesTold).toList()) {
      await tester.tapAt(place.at);
      await tour._settle();
      if (_open.length < depth) return false;
      if (_open.length == depth) continue;
      await _whole();
      if (_free().firstOrNull case final choice?) await tester.tapAt(choice.at);
      await tour._settle();
      if (_open.length > depth) await tour._back(depth);
      await _whole();

      return true;
    }

    return false;
  }

  /// The order in which places are pressed: from the top down, and on a list that something is chosen from by their
  /// names, so that of two lists with the same choices the same is chosen, however they stand.
  List<_Place> _inTurn(List<_Place> places) =>
      _open.last is PageRoute<dynamic> || _fields().isNotEmpty ? places : _byName(places);

  /// The page as a choice made it, with what is folded there now: what lay in it before the choice was other rows. What
  /// the release before pressed is pressed there too, where nothing before the choice had that name, and so is a press that
  /// came with the choice and is no row of a list.
  Future<void> _chosen(_Stop stop, List<_Step> steps, List<String> path, {List<Json>? asks}) async {
    await _sight(path, asks: asks);
    final places = _free().toList();
    final free = places
        .where((one) => !_isTried(one, _triedHere))
        .where(
          (one) =>
              _isWent(one) ||
              places.where((other) => _bare(other.way) == _bare(one.way)).length < 3,
        )
        .toList();
    if (free.isNotEmpty) {
      _due.add((
        steps: steps,
        path: path,
        far: _deepest,
        free: free,
        isShut: false,
        hasSent: false,
        isOther: false,
        again: const {},
      ));
    }
    if (_stillShut(_unfolded, isChosen: true).isNotEmpty) {
      await _unfold(stop, steps, path, _deepest, isChosen: true);
    }
  }

  /// What the page under a sheet says. A choice can be made on a sheet that stays open, and shows under it alone.
  Set<String> _saidUnder() => switch (_open) {
    [..., final ModalRoute<dynamic> page, final sheet] when sheet is! PageRoute<dynamic> => {
      for (final element in collectAllElementsFrom(
        page.subtreeContext! as Element,
        skipOffstage: true,
      ))
        if (element.widget case final RichText text) text.text.toPlainText(),
    },
    _ => const {},
  };

  /// Whether something that stood [under] a sheet stands there no longer. What only came was built as the window grew.
  bool _isOtherUnder(Set<String> under) {
    if (under.isEmpty) return false;
    final now = _saidUnder();

    return under.any((one) => !now.contains(one));
  }

  List<_Place> _byName(List<_Place> places) {
    String turn(_Place one) => '${_isWent(one) ? 0 : 1} ${one.words.replaceAll(_marks, '')}';
    final turns = {for (final one in places) one: turn(one)};
    return places.toList()..sort((a, b) => turns[a]!.compareTo(turns[b]!));
  }

  /// What a choice makes of the page under it is that page's own, however often the list it is made on was told: whom it
  /// is read for, since when, which part of it. [steps] open the list, and [seen] is what the page said before.
  Future<void> _choose(_Stop stop, List<_Step> steps, List<String> path, Set<String> seen) async {
    final (depth, under) = (_open.length, _saidUnder());
    final words = MaterialLocalizations.of(tour._navigator.context);
    final tried = <String>{words.closeButtonLabel, words.cancelButtonLabel};
    for (var made = 0; !_isOver;) {
      final places = _free().where((one) => !tried.contains(one.words)).toList();
      final place = _byName(places).where((one) => _isUntried(one, tried)).firstOrNull;
      if (place == null || made >= _choicesTold - 1 && !_isWent(place)) return;
      final stage = tour._auth.stage;
      final now = [...path, place.words];
      _presses++;
      _trace('choose ${now.join(' > ')}');
      _client
        ..asked.clear()
        ..wrote.clear();
      await tester.tapAt(place.at);
      await tour._settle();
      if (tour._auth.stage != stage || _open.length > depth) return;
      if (_open.length == depth) {
        // A form that stays open and changes nothing under it makes nothing of the page yet, and is told once for all.
        if (!_isOtherUnder(under)) return;
        await tour._back(depth - 1);
      }
      if (_isElsewhere(
        stop,
        [...steps, (way: place.way, words: place.words, nth: -1)],
        now,
        _page,
      )) {
        return;
      }
      await _whole();
      if (_client.asked.isNotEmpty || !setEquals(tour._words(), seen)) {
        await _chosen(stop, [...steps, (way: place.way, words: place.words, nth: -1)], now);
        made++;
      }
      tour._auth.setApiLocale(tour._language);
      if (!await _return(stop, steps, depth)) return;
    }
  }

  /// Takes down what opened over the page, once in a run for what is the same wherever it is opened. [seen] is what the
  /// page under it says, where what is chosen here changes it.
  Future<void> _opened(
    _Stop stop,
    List<_Step> steps,
    List<String> path,
    int far, {
    Set<String>? seen,
  }) async {
    if (_isElsewhere(stop, steps, path, _page)) return;
    final classes = tour._classes;
    final isMenu = classes.isEmpty;
    final asks = _asks();
    if (_isAfterPages) {
      if (isMenu) {
        await _within(stop, steps, path, _open.length, _deepest, isMenu: true);
      }
      return;
    }
    await tour._dress(height: _high);
    await _whole();
    final form = isMenu ? null : '${classes.join(' ')} ${_Tour._inShort(_calledBy().join('|'))}';
    if (form != null && !tour._isFirst('form $form')) {
      _sights.add({
        'path': path,
        'form': form,
        'told': 'elsewhere',
        'classes': classes,
        'asks': asks,
      });
      if (seen != null && _open.last is! PageRoute<dynamic>) {
        await _choose(stop, steps, path, seen);
      }
      return;
    }
    await _sight(path, form: form, asks: asks, pictures: true);
    final depth = _open.length;
    final folds = !isMenu && _stillShut(_unfolded).isNotEmpty
        ? await _unfold(stop, steps, path, far + 1)
        : null;
    if (folds != null && !await _return(stop, steps, depth)) return;
    if (far < _deepest || !isMenu && _fields().isNotEmpty) {
      await _within(stop, steps, path, depth, far + 1, isMenu: isMenu, folds: folds ?? const []);
    }
  }

  /// What a form is known by: the words of the app itself on it, and of what is pressed what it is called, without what
  /// is said under its name. A menu that says more of the page it is opened from is the same menu.
  List<String> _calledBy() {
    final names = <String>{};
    final under = <String>{};
    for (final (node: _, :data, element: _, box: _) in tour._used()) {
      if (!data.hasAction(SemanticsAction.tap)) continue;
      final lines = data.label.split('\n').map((one) => one.trim());
      names.addAll(lines.take(1));
      under.addAll(lines.skip(1));
    }

    return tour
        ._words()
        .map((one) => one.trim())
        .where(tour._ownWords.contains)
        .where((one) => names.contains(one) || !under.contains(one))
        .toSet()
        .toList()
      ..sort();
  }

  /// What is folded where it stands, from the top down: a part that says so of itself, and the end of a list that shows
  /// its first few.
  List<_Place> _shut() {
    final words = MaterialLocalizations.of(tour._navigator.context);
    final shut = {
      for (final (node: _, :data, element: _, :box) in tour._used())
        // The framework calls by the name of what a press does what it says of the part as it is.
        if (data.flagsCollection.isExpanded == ui.Tristate.isFalse ||
            data.hint.contains(words.expandedHint))
          box.center,
    };

    return [
      for (final place in _free())
        if (shut.contains(place.at) || _showsAll.hasMatch(place.words)) place,
    ];
  }

  static String _named(_Place place) => '${_bare(place.way)} ${place.words}';

  /// What is folded here and was not opened [before]. After a choice a part of the page holds something else under the
  /// same name, and is opened again; of many rows alike each is what it was.
  List<_Place> _stillShut(Set<String> before, {bool isChosen = false}) {
    final shut = _shut();
    final alike = <String, int>{};
    for (final one in shut) {
      alike.update(_bare(one.way), (many) => many + 1, ifAbsent: () => 1);
    }

    return [
      for (final one in shut)
        if (!before.contains(_named(one)) || isChosen && alike[_bare(one.way)]! <= _fewChoices) one,
    ];
  }

  /// Opens whatever is folded where it stands, all of it at once, and takes that down: the rows of a list are drawn by
  /// one line of code, and the press of one of them says nothing of what the others hold. [steps] lead to what is open.
  /// Says what each of them brought, for whoever presses it, and null where nothing was folded. What is opened where it
  /// stands leads nowhere, so it is no nearer to what lies too [far].
  Future<List<_State>?> _unfold(
    _Stop stop,
    List<_Step> steps,
    List<String> path,
    int far, {
    bool isChosen = false,
  }) async {
    final depth = _open.length;
    // What was opened on this page already says what it said then.
    final before = path.isEmpty ? const <String>{} : {..._unfolded};
    final known = <String>{};
    List<_Place> shut() => [
      for (final one in _stillShut(before, isChosen: isChosen))
        if (!known.contains(_named(one))) one,
    ];
    final outer = {for (final one in shut()) _bare(one.way)};
    final found = <_State>[];
    var isOpened = false;
    // How many of the outermost were gone through. On a page longer than what is looked at they are opened a few at a
    // time, and those over them stay shut.
    var from = 0;
    while (outer.isNotEmpty && _clock.elapsed < _longestTold) {
      _client.asked.clear();
      var seen = {for (final one in _free()) _named(one)};
      var ways = <_Place>[];
      var at = from;
      var opened = 0;
      var isWhole = false;
      // What opens where it stands leaves the rest where it was. A link that says "Show all" may take a filter away.
      (double, int) stands() => (tour._height, Object.hashAllUnordered(tour._words()));
      final stood = {stands()};
      while (_clock.elapsed < _longestTold) {
        final next = shut().skip(at).firstOrNull;
        isWhole = next == null && tour._height < _longest;
        if (next == null) break;
        final isOuter = outer.contains(_bare(next.way));
        if (isOuter && opened >= _atOnce && tour._height >= _longest) break;
        if (isOuter) from++;
        _unfolded.add(_named(next));
        _trace('unfold ${path.join(' > ')} > ${next.words}');
        final words = tour._words();
        await tester.tapAt(next.at);
        await tour._settle();
        if (_open.length < depth) return found;
        if (_open.length > depth) await tour._back(depth);
        await tour._stretch();
        final gone = words.difference(tour._words()).length;
        final isRound = !stood.add(stands()) && gone > 0;
        if (isRound || gone * 3 > words.length) {
          // Where one closes what another opened, each is taken down as it stands open.
          if (isRound) await _sight([...path, 'folded']);
          known.add(_named(next));
          at = from = opened = 0;
          if (!await _return(stop, steps, depth)) return found;
          continue;
        }
        // What opens something of its own over the page stands as it stood, and is told where it is pressed.
        final still = shut().skip(at).firstOrNull;
        if (still != null && (still.at - next.at).distance < 1) {
          at++;
        } else {
          opened++;
          ways = isOuter ? [next] : [...ways, next];
          final free = _free().toList();
          final brought = free.where((one) => !seen.contains(_named(one))).toList();
          seen = {for (final one in free) _named(one)};
          if (brought.isNotEmpty) {
            found.add((
              steps: [...steps, for (final one in ways) (way: one.way, words: one.words, nth: 0)],
              path: [...path, for (final one in ways) one.words],
              far: far,
              free: brought,
              isShut: false,
              hasSent: false,
              isOther: false,
              again: const {},
            ));
          }
        }
      }
      if (opened == 0) break;
      isOpened = true;
      await _sight([...path, 'folded']);
      if (isWhole || !await _return(stop, steps, depth)) break;
    }

    return isOpened ? found : null;
  }

  /// Back to where [steps] lead, as somebody finds it who comes anew.
  Future<bool> _return(_Stop stop, List<_Step> steps, int depth) async {
    if (!await _begin(stop)) return false;
    for (final step in steps) {
      await _whole();
      if (!await _again(step)) return false;
    }
    await _whole();

    return _open.length == depth;
  }

  /// Presses what was pressed before. In another language it is known by its place alone.
  Future<bool> _again(_Step step, {bool inOtherWords = false}) async {
    final places = _free();
    final place =
        places.where((one) => one.way == step.way && one.words == step.words).firstOrNull ??
        places.where((one) => one.words == step.words).firstOrNull ??
        (inOtherWords
            ? places
                  .where((one) => _bare(one.way) == _bare(step.way))
                  .skip(math.max(step.nth, 0))
                  .firstOrNull
            : null);
    if (place == null) return false;
    await tester.tapAt(place.at);
    await tour._settle();

    return true;
  }

  /// The lines of code of a place, without the words of the app that stand in it.
  static String _bare(String way) =>
      RegExp(r'^.*[A-Za-z](?:Screen|Sheet|Dialog)(?= |$)').stringMatch(way) ?? way;

  /// One row of many that are drawn by the same line of code stands for all of them, and with it whatever the release
  /// before pressed here.
  bool _isUntried(_Place place, Set<String> tried) =>
      tried.add('${place.line} ${place.words}') && (tried.add(place.way) || _isWent(place));

  bool _isTried(_Place place, Set<String> tried) =>
      tried.contains('${place.line} ${place.words}') ||
      tried.contains(place.way) && !_isWent(place);

  /// What can be pressed on the page itself, without the tabs that stand under every page.
  Iterable<_Place> _free() {
    final tabs = [
      for (final element in tour._drawn(tour._tabs))
        if (element.renderObject case final RenderBox box when _Tour._isLaidOut(box))
          MatrixUtils.transformRect(box.getTransformTo(null), Offset.zero & box.size),
    ];

    return tour._places().where((place) => !tabs.any((tab) => tab.contains(place.at)));
  }

  /// Makes the window as tall as what is open, also where a form is longer than the page it was opened on, or grew when a
  /// part of it was opened: what lies under the edge cannot be pressed. What still scrolls in the tallest window it was
  /// given has a height of its own, and is not waited for again.
  Future<void> _whole() async {
    await tour._dress(theme: tour._themes.first);
    if (tour._height > _high && tour._under() <= (_scrolls[_open.last] ?? 0)) return;
    await tour._stretch();
    _scrolls[_open.last] = tour._under();
  }

  final _scrolls = Expando<double>();

  // ── Forms ───────────────────────────────────────────────────────────────────────────────

  List<Element> _fields() => tour._parts
      .where((one) => one.widget is EditableText && !(one.widget as EditableText).readOnly)
      .toList();

  /// Makes the first choice wherever the form offers one, and takes the day a calendar opens at.
  Future<void> _answer(List<_Step> askers, int depth) async {
    final words = MaterialLocalizations.of(tour._navigator.context);
    for (final asker in askers.take(8)) {
      if (!await _again(asker)) continue;
      if (_open.length > depth) {
        await _whole();
        final places = _free();
        final takes = _takes(words);
        final choice = places.where((one) => one.words == takes).firstOrNull ?? places.firstOrNull;
        if (choice != null) await tester.tapAt(choice.at);
        await tour._settle();
      }
      if (_open.length > depth) await tour._back(depth);
      await _whole();
    }
  }

  /// What takes the day a calendar stands at, or the hour of a clock: the app may call it by what it is for.
  String _takes(MaterialLocalizations words) =>
      tour._parts
          .map(
            (one) => switch (one.widget) {
              DatePickerDialog(:final confirmText) ||
              TimePickerDialog(:final confirmText) => confirmText,
              _ => null,
            },
          )
          .nonNulls
          .firstOrNull ??
      words.okButtonLabel;

  /// The same words into the same field each time, so that two releases are given the same.
  Future<void> _fill() async {
    for (final field in _fields()) {
      if (!field.mounted) continue;
      final EditableText(:controller, :keyboardType) = field.widget as EditableText;
      if (controller.text.isNotEmpty) continue;
      final words = switch (keyboardType) {
        final type when type.index == TextInputType.number.index => '7',
        TextInputType.emailAddress => 'someone@example.test',
        TextInputType.url => 'https://example.test/',
        TextInputType.phone => '+96500000000',
        TextInputType.datetime => '2026-12-29',
        _ => 'Written by the tour to be compared',
      };
      await tester.enterText(find.byElementPredicate((one) => one == field), words);
      await tester.pump(const Duration(milliseconds: 50));
    }
    await tour._settle();
    await _whole();
  }

  // ── What is there ───────────────────────────────────────────────────────────────────────

  List<Json> _asks() => [
    for (final (:method, :to, :body) in _client.asked) {'method': method, 'to': to, 'body': ?body},
  ];

  Future<void> _sight(
    List<String> path, {
    String state = 'ordinary',
    String? form,
    List<Json>? asks,
    bool pictures = false,
  }) async {
    final asked = asks ?? _asks();
    await _whole();
    final classes = tour._classes;
    final sight = <String, Object?>{
      'path': path,
      'asks': asked,
      'form': form,
      'state': state,
      'classes': classes,
      'layer': classes.isEmpty
          ? 'menu'
          : _open.last is PageRoute<dynamic>
          ? 'page'
          : 'sheet',
      'tree': _treeOf(),
      'made': {for (final element in tour._parts) tour._called(element)}.toList(),
      'tall': tour._height.round(),
      'wide': _wide.round(),
      'waits': tour._parts.any(_Tour._isWaiting),
      'ruled': _ruled(),
      if (state != 'ordinary') 'said': tour._saidOfItself(),
    };
    if (pictures && _env['TOUR_PICTURES'] != null) sight['pictures'] = await _drawnIn();
    _sights.add(sight);
  }

  /// A picture in each theme. A form keeps some colours of the moment it was opened in, so it is drawn
  /// in the theme it was opened in alone.
  Future<Json> _drawnIn() async {
    final made = <String, Object?>{};
    final isPage = _open.last is PageRoute<dynamic>;
    for (final theme in [tour._themes.first, if (isPage) ...tour._themes.skip(1)]) {
      await tour._dress(theme: theme);
      final view = tester.binding.renderViews.first;
      final name = 'picture-${tour._share.first}-${_pictures++}.png';
      await tester.runAsync(() async {
        final image = await (view.debugLayer! as OffsetLayer).toImage(
          view.paintBounds,
          pixelRatio: tour._height > 6000 ? 1 : 2,
        );
        final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
        image.dispose();
        File('${tour._directory}/$name').writeAsBytesSync(bytes!.buffer.asUint8List());
      });
      made[theme] = name;
    }
    await tour._dress(theme: tour._themes.first);

    return made;
  }

  /// The page as a tree. What holds one thing alone is left out, so that only what groups is left:
  ///
  ///     t  a text that is drawn         b  its box: left, top, right, bottom
  ///     u  what is said of a part       k  what is in it
  ///     as table, place (a tab under every page) or drawing
  ///     m  drawn, and never read aloud
  Json? _treeOf() {
    final used = {for (final one in tour._used()) one.element: one};
    // Whether a part is folded is said by the framework in words of its own.
    final words = MaterialLocalizations.of(tour._navigator.context);
    final quiet = {
      '',
      words.expandedHint,
      words.collapsedHint,
      words.expansionTileExpandedHint,
      words.expansionTileCollapsedHint,
      words.expansionTileExpandedTapHint,
      words.expansionTileCollapsedTapHint,
    };
    List<int> boxOf(Rect box) => [
      box.left.round(),
      box.top.round(),
      box.right.round(),
      box.bottom.round(),
    ];

    Json? walk(Element element, {required bool isMute}) {
      final widget = element.widget;
      final kids = <Json>[];
      final own = <String, Object?>{};
      var mute = isMute;

      if (widget is ExcludeSemantics && widget.excluding) mute = true;
      if (element is RenderObjectElement) {
        final render = element.renderObject;
        if (render is RenderOpacity && render.opacity == 0) return null;
        if (render is RenderAnimatedOpacity && render.opacity.value == 0) return null;
        if (render is RenderBox && _Tour._isLaidOut(render)) {
          final place = MatrixUtils.transformRect(
            render.getTransformTo(null),
            Offset.zero & render.size,
          );
          // What is still drawn at the size of nothing stands nowhere.
          final box = place.isFinite ? place : Rect.zero;
          if (widget is RichText && !_Tour._isIcon(element) && !box.isEmpty) {
            final text = widget.text.toPlainText(includePlaceholders: false);
            if (text.trim().isNotEmpty) {
              own.addAll({'t': text, 'b': boxOf(box), if (mute) 'm': true});
            }
          }
          if (widget is CustomPaint && box.width >= 60 && box.height >= 30) {
            final painters = [widget.painter, widget.foregroundPainter];
            if (painters.any((one) => _painters.contains('${one.runtimeType}'))) {
              own.addAll({'as': 'drawing', 'b': boxOf(box)});
            }
          }
          if (widget is Table) {
            own.addAll({'as': 'table', 'rows': widget.children.length, 'b': boxOf(box)});
          }
        }
      }
      if (widget is EditableText) {
        final text = widget.obscureText ? '' : widget.controller.text;
        if (widget.readOnly && text.trim().isNotEmpty) {
          final render = element.renderObject;
          if (render is RenderBox && _Tour._isLaidOut(render)) {
            final box = MatrixUtils.transformRect(
              render.getTransformTo(null),
              Offset.zero & render.size,
            );

            return {'t': text, 'b': boxOf(box), if (mute) 'm': true};
          }
        }
        own.addAll({
          'edit': {
            'v': text,
            'type': '${widget.keyboardType.toJson()['name']}'.split('.').last,
            if (widget.obscureText) 'secret': true,
            if (widget.maxLines != 1) 'long': true,
          },
        });
      }
      if (_Tour._tabNames.contains('${widget.runtimeType}')) own['as'] = 'place';
      if (used[element] case (node: _, :final data, element: _, :final box)) {
        final flags = data.flagsCollection;
        final said = <String, Object?>{
          if (!quiet.contains(data.label)) 'l': data.label,
          if (!quiet.contains(data.value)) 'v': data.value,
          if (!quiet.contains(data.hint)) 'h': data.hint,
          if (!quiet.contains(data.tooltip)) 't': data.tooltip,
          if (flags.isHeader) 'head': true,
          'r': ?_roleOf(data),
          if (data.hasAction(SemanticsAction.longPress)) 'hold': true,
          if (flags.isEnabled == ui.Tristate.isFalse) 'off': true,
          if (flags.isChecked == ui.CheckedState.isTrue ||
              flags.isSelected == ui.Tristate.isTrue ||
              flags.isToggled == ui.Tristate.isTrue)
            'on': true,
        };
        if (said.isNotEmpty) own.addAll({'u': said, 'b': own['b'] ?? boxOf(box)});
      }

      element.debugVisitOnstageChildren((child) {
        if (walk(child, isMute: mute) case final kid?) kids.add(kid);
      });
      // A cell of a table without a word is one of its cells all the same.
      if (widget is Table) own['cells'] = kids.length;
      if (own.isEmpty) return kids.isEmpty ? null : (kids.length == 1 ? kids.single : {'k': kids});

      return {...own, if (kids.isNotEmpty) 'k': kids};
    }

    return walk((_open.last as ModalRoute<dynamic>).subtreeContext! as Element, isMute: false);
  }

  /// How many lines part one row from the next. One alone in its place stays: it stands under a head.
  int _ruled() {
    final lines = <Element, int>{};
    void visit(Element element) {
      if (element.widget is! Divider) return element.debugVisitOnstageChildren(visit);
      element.visitAncestorElements((above) {
        if (above is! MultiChildRenderObjectElement && above is! SliverMultiBoxAdaptorElement) {
          return true;
        }
        lines[above] = (lines[above] ?? 0) + 1;
        return false;
      });
    }

    visit((_open.last as ModalRoute<dynamic>).subtreeContext! as Element);

    return lines.values.where((many) => many > 1).fold(0, (all, many) => all + many);
  }

  /// What a part is to whoever hears the page, and nothing for one that cannot be used.
  static String? _roleOf(SemanticsData data) {
    final flags = data.flagsCollection;
    if (flags.isTextField) return 'field';
    if (flags.isSlider) return 'slider';
    if (flags.isImage && !data.hasAction(SemanticsAction.tap)) return 'image';
    final isPressed = data.hasAction(SemanticsAction.tap);
    if (!isPressed && !(flags.isButton && flags.isEnabled == ui.Tristate.isFalse)) return null;

    return switch (flags) {
      _ when flags.isInMutuallyExclusiveGroup => 'radio',
      _ when flags.isChecked != ui.CheckedState.none => 'checkbox',
      _ when flags.isToggled != ui.Tristate.none => 'switch',
      _ when flags.isLink => 'link',
      _ => 'button',
    };
  }
}
