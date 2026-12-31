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
/// `TOUR_MOST` and `TOUR_MINUTES` give a page more of both, for whoever looks for one press on a machine of their own.
final _mostTold = int.parse(_env['TOUR_MOST'] ?? '90');
const _mostToldAgain = 8;
final _longestTold = Duration(minutes: int.parse(_env['TOUR_MINUTES'] ?? '6'));
const _mostForPages = 40;
const _longestForPages = Duration(minutes: 2);

/// How many choices of a menu, and how many ways to send a form, are gone through to their end.
const _choicesTold = 3;

/// What shows the rest of a list where it stands, and how many folded parts of a page that is longer than what is
/// looked at are opened at once.
final _showsAll = RegExp('^(عرض|اعرض) (الكل|كل |.*كلها)|^Show (all|every)|^See all');
const _atOnce = 12;

/// One step on the way to what is told: the line of code it is at, and what it says.
/// What was pressed: the lines of code it stands in, its words, and which of those lines it is.
typedef _Step = ({String way, String words, int nth});

/// What is known of a form that lies open: what offers a choice in it, and what may send it, each with
/// the way to it.
class _Form {
  final askers = <_Step>[];
  final senders = <({List<_Step> steps, List<String> path, _Step step})>[];
}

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
  final _later = <String, ({_Stop stop, List<_Step> steps})>{};
  final _ways = <Json>[];

  void begin() {
    // A shadow is drawn as it is on a phone, and not as the line that tests draw in its place.
    debugDisableShadows = false;
    if (_env['TOUR_TOLD'] case final file?) {
      tour._pressed.addAll((jsonDecode(File(file).readAsStringSync()) as List).cast<String>());
    }
  }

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
      final MapEntry(key: page, value: (:stop, :steps)) = _later.entries.first;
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
    if (!_isTold(other) && !_later.containsKey(other)) {
      _later[other] = (stop: stop, steps: steps);
      _ways.add({
        'page': other,
        'stop': stop.name,
        'steps': [
          for (final (:way, :words, :nth) in steps) {'way': way, 'words': words, 'nth': nth},
        ],
      });
    }

    return true;
  }

  Future<void> _tell(_Stop stop, String page) async {
    _page = page;
    // A page that has an address was told under it. A row of the menu says no more than where it leads.
    final isFirst = tour._isFirst('page $page');
    if (stop.address == null && !isFirst) return _write(stop, page, led: true);
    _most = !isFirst
        ? _mostToldAgain
        : _isAfterPages
        ? _mostForPages
        : _mostTold;
    try {
      await _sight(const [], pictures: true);
      if (!_isAfterPages && await _unfold(stop, const [], const [])) await _begin(stop);
      if (_env['TOUR_PRESS'] != '0') await _within(stop, const [], const [], _open.length, 0, {});
      if (tour._states.isNotEmpty && isFirst) await _heldBack(stop);
    } finally {
      // Where the page broke, what was told of it until then is kept, and the fault with it.
      if (_sights.isNotEmpty) _write(stop, page);
    }
  }

  /// What takes how long, for whoever asks with `TOUR_TRACE`.
  void _trace(String words) {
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

  /// Presses everything on the layer that is open and was not pressed on it yet. [steps] lead to it from
  /// the start of the page, [path] names them, and [depth] is how many layers are open.
  Future<void> _within(
    _Stop stop,
    List<_Step> steps,
    List<String> path,
    int depth,
    int far,
    Set<String> tried, {
    bool isMenu = false,
    _Form? within,
  }) async {
    final form = within ?? _Form();
    await _whole();
    final seen = tour._words();
    var choices = 0;

    while (true) {
      final places = _free().toList();
      final place = places.where((one) => _isUntried(one, tried)).firstOrNull;
      if (place == null) break;
      if (_isOver || isMenu && choices >= _choicesTold) {
        if (!isMenu) _left++;
        continue;
      }
      _presses++;
      _trace('press ${path.join(' > ')} > ${place.words}');
      final step = (
        way: place.way,
        words: place.words,
        nth: places.where((one) => _bare(one.way) == _bare(place.way)).toList().indexOf(place),
      );
      final now = [...path, place.words];
      final stage = tour._auth.stage;
      _client.asked.clear();
      await tester.tapAt(place.at);
      await tour._settle();

      var isMoved = false;
      if (tour._auth.stage != stage || _open.isEmpty) {
        _sights.add({'path': now, 'leaves': true, 'asks': _asks()});
        isMoved = true;
      } else if (_open.length > depth) {
        await _opened(stop, [...steps, step], now, far);
        if (_open.length > depth && _open.last is! PageRoute<dynamic>) form.askers.add(step);
        if (_open.length > depth) await tour._back(depth);
        await _whole();
        isMoved = _open.length != depth || !setEquals(tour._words(), seen);
      } else if (_open.length < depth) {
        // It closed what it stands on: a choice was made, or a form was left.
        choices++;
        if (!_isElsewhere(stop, [...steps, step], now, _page) && !_isAfterPages) await _sight(now);
        isMoved = true;
      } else {
        await _whole();
        if (_isElsewhere(stop, [...steps, step], now, _layerPage(depth))) {
          isMoved = true;
        } else if (!setEquals(tour._words(), seen)) {
          if (!_isAfterPages) await _sight(now);
          if (_client.wrote.isEmpty) form.senders.add((steps: steps, path: path, step: step));
          final hasMore = !_isAfterPages && _hasFolded();
          if (far < (_isAfterPages ? 1 : _deepest)) {
            await _within(stop, [...steps, step], now, depth, far + 1, tried, within: form);
          }
          if (hasMore && await _return(stop, [...steps, step], depth)) {
            await _unfold(stop, [...steps, step], now);
          }
          isMoved = true;
        } else {
          if (_client.asked.isNotEmpty && !_isAfterPages) {
            _sights.add({'path': now, 'asks': _asks()});
          }
          form.senders.add((steps: steps, path: path, step: step));
        }
      }
      tour._auth.setApiLocale(tour._language);
      if (isMoved) _trace('back');
      if (isMoved && !await _return(stop, steps, depth)) {
        // They are not tried by being counted: whoever pressed [steps] may still come to them.
        _left += _free().where((one) => !_isTried(one, tried)).length;
        return;
      }
    }

    // A form says what it sends once it is filled in.
    if (isMenu || within != null || _isAfterPages || _fields().isEmpty) return;
    for (final (steps: way, path: named, :step) in form.senders.reversed.take(_choicesTold)) {
      if (_isOver) return;
      _presses++;
      _trace('fill ${named.join(' > ')} > ${step.words}');
      if (!await _return(stop, way, depth)) return;
      await _answer(form.askers, depth);
      await _fill();
      _client.asked.clear();
      if (!await _again(step)) continue;
      if (_open.length > depth) {
        await _opened(stop, [...way, step], [...named, 'filled in', step.words], _deepest);
      } else {
        await _sight([...named, 'filled in', step.words], pictures: true);
      }
    }
    await _return(stop, steps, depth);
  }

  /// Takes down what opened over the page, once in a run for what is the same wherever it is opened.
  Future<void> _opened(_Stop stop, List<_Step> steps, List<String> path, int far) async {
    if (_isElsewhere(stop, steps, path, _page)) return;
    final classes = tour._classes;
    final isMenu = classes.isEmpty;
    final asks = _asks();
    if (_isAfterPages) {
      if (isMenu) {
        await _within(stop, steps, path, _open.length, _deepest, {}, isMenu: true);
      }
      return;
    }
    await tour._dress(height: _high);
    await _whole();
    final own = tour._words().where(tour._ownWords.contains).toList()..sort();
    final form = isMenu ? null : '${classes.join(' ')} ${_Tour._inShort(own.join('|'))}';
    if (form != null && !tour._isFirst('form $form')) {
      _sights.add({
        'path': path,
        'form': form,
        'told': 'elsewhere',
        'classes': classes,
        'asks': asks,
      });
      return;
    }
    await _sight(path, form: form, asks: asks, pictures: true);
    final depth = _open.length;
    final hasMore = !isMenu && _hasFolded();
    if (far < _deepest) await _within(stop, steps, path, depth, far + 1, {}, isMenu: isMenu);
    if (hasMore && await _return(stop, steps, depth)) await _unfold(stop, steps, path);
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

  /// Whether something is folded here that was opened nowhere on this page.
  bool _hasFolded() => _shut().any((one) => !_unfolded.contains(_named(one)));

  /// Opens whatever is folded where it stands, all of it at once, and takes that down: the rows of a list are drawn by
  /// one line of code, and the press of one of them says nothing of what the others hold. [steps] lead to what is open.
  /// Says whether there was anything.
  Future<bool> _unfold(_Stop stop, List<_Step> steps, List<String> path) async {
    final depth = _open.length;
    final outer = {for (final one in _shut()) _bare(one.way)};
    var isOpened = false;
    // How many of the outermost were gone through. On a page longer than what is looked at they are opened a few at a
    // time, and those over them stay shut.
    var from = 0;
    while (outer.isNotEmpty && _clock.elapsed < _longestTold) {
      _client.asked.clear();
      var at = from;
      var opened = 0;
      var isWhole = false;
      while (true) {
        final next = _shut().skip(at).firstOrNull;
        isWhole = next == null && tour._height < _longest;
        if (next == null) break;
        final isOuter = outer.contains(_bare(next.way));
        if (isOuter && opened >= _atOnce && tour._height >= _longest) break;
        if (isOuter) from++;
        _unfolded.add(_named(next));
        _trace('unfold ${path.join(' > ')} > ${next.words}');
        await tester.tapAt(next.at);
        await tour._settle();
        if (_open.length < depth) return true;
        if (_open.length > depth) await tour._back(depth);
        await tour._stretch();
        // What opens something of its own over the page stands as it stood, and is told where it is pressed.
        final still = _shut().skip(at).firstOrNull;
        if (still != null && (still.at - next.at).distance < 1) {
          at++;
        } else {
          opened++;
        }
      }
      if (opened == 0) break;
      isOpened = true;
      await _sight([...path, 'folded']);
      if (isWhole || !await _return(stop, steps, depth)) break;
    }

    return isOpened;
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

  /// One row of many that are drawn by the same line of code stands for all of them.
  static bool _isUntried(_Place place, Set<String> tried) =>
      tried.add('${place.line} ${place.words}') && tried.add(place.way);

  static bool _isTried(_Place place, Set<String> tried) =>
      tried.contains('${place.line} ${place.words}') || tried.contains(place.way);

  /// What can be pressed on the page itself, without the tabs that stand under every page.
  Iterable<_Place> _free() {
    final tabs = [
      for (final element in tour._drawn(tour._tabs))
        if (element.renderObject case final RenderBox box when _Tour._isLaidOut(box))
          MatrixUtils.transformRect(box.getTransformTo(null), Offset.zero & box.size),
    ];

    return tour._places().where((place) => !tabs.any((tab) => tab.contains(place.at)));
  }

  Future<void> _whole() async {
    await tour._dress(theme: tour._themes.first);
    if (tour._height == _high) await tour._stretch();
  }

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
