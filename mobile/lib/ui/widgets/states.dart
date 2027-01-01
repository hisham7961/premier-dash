/// The states a panel can be in, and what each one says.
///
/// Nine, not two. Loading, ready, empty, error, offline and forbidden all look different to a
/// reader and mean different things to the business — and `idle` is the seventh, the state
/// before anything has been asked for, which is why a screen that has not fetched yet draws
/// nothing rather than an empty table. Collapsing them into a spinner and a blank is how a
/// dashboard ends up implying a figure is zero when it is simply missing.
///
/// `unknown` is the eighth: the server answered, and its answer is that nobody can say. No request
/// ends in it, because asking again would not help; a screen that reads such an answer shows it.
///
/// `off` is the ninth: a part of the legal center that is not turned on here. The reader may open
/// it, so it is no refusal, and what was recorded in it is kept, so it is not empty either.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../kit/kit.dart';
import 'reading.dart';

enum LoadState {
  idle,
  loading,
  ready,
  empty,
  error,
  offline,
  forbidden,
  off,
  unknown;

  /// Asking again would end the same way, and a button that cannot work is worse than none.
  bool get canBeAskedAgain => this != forbidden && this != off;
}

/// Holds one request's result and the state it ended in.
class Loadable<T> {
  const Loadable({this.state = LoadState.idle, this.value, this.error, this.notRefreshed});

  final LoadState state;
  final T? value;
  final ApiException? error;

  /// How the last attempt to refresh [value] ended, for as long as no later one has succeeded.
  final LoadState? notRefreshed;

  bool get isLoading => state == LoadState.loading;
  bool get isReady => state == LoadState.ready && value != null;
  bool get hasValue => value != null;

  /// There is something on the screen and the last request to finish did not produce it.
  ///
  /// Keeping the figures is right: a reader mid-sentence does not want the page emptied. They
  /// say so for as long as it is true, which includes the time in which it is tried again, and
  /// they are only ever kept within one question ([FollowsReading]).
  bool get isStale => hasValue && notRefreshed != null;

  Loadable<T> loading() => Loadable(
    state: LoadState.loading,
    value: value,
    error: value == null ? null : error,
    notRefreshed: value == null ? null : notRefreshed,
  );

  Loadable<T> ready(T next) => Loadable(state: LoadState.ready, value: next);

  /// Keeps whatever was already loaded. A failed refresh should not wipe the figures a
  /// reader is looking at; it should say the refresh failed.
  ///
  /// A refusal is the exception: what somebody may no longer read, or what was turned off, goes.
  Loadable<T> failed(ApiException cause) {
    final ended = switch (cause) {
      _ when cause.isTurnedOff => LoadState.off,
      _ when cause.isForbidden || cause.saidAtTheDoor != null => LoadState.forbidden,
      _ when cause.isOffline => LoadState.offline,
      _ => LoadState.error,
    };
    final kept = ended.canBeAskedAgain ? value : null;

    return Loadable(
      state: ended,
      value: kept,
      error: cause,
      notRefreshed: kept == null ? null : ended,
    );
  }
}

/// Asking the server one question and keeping its last answer.
///
/// Shared by a screen that is one answer ([AsyncView]) and by a page made of several
/// ([AsyncSection]).
mixin _Asks<T, W extends StatefulWidget> on State<W>, FollowsReading<W> {
  /// Not `const Loadable()`. A constant cannot be generic over this state's `T`, so Dart
  /// inferred `Loadable<Never>` — which is a subtype of `Loadable<T>`, so it compiled — and
  /// then `ready(value)` on it took a `Never` and threw for every value that ever arrived.
  /// Every screen built on AsyncView showed "something went wrong" over a perfectly good
  /// answer. The regression test is in test/async_view_test.dart.
  Loadable<T> _result = Loadable<T>();

  /// Which question is current. Bumped by every [refresh]; an answer carrying anything older
  /// is dropped.
  ///
  /// `if (!mounted)` was the only guard, and it answers a different question: it says the
  /// screen is still there, not that the answer belongs to it. Two refreshes overlap on the
  /// default path — the filter sheet's Apply fires one per mounted tab, and a reader who
  /// pulls to refresh while a filter change is in flight does it by hand — and whichever
  /// finished last was committed. The app bar's filter button repaints immediately, so the
  /// end state was the previous company's revenue under the new company's name.
  int _generation = 0;

  /// What the page narrows it by, and what it was narrowed by when it was last asked.
  Object? get narrowing => null;
  Object? _narrowed;

  /// What is on the screen answers the choice before the present one.
  bool _isEarlier = false;

  Future<T> ask();

  void answered(T value) {}

  /// What is on screen now, if anything. A screen that waits for a queued job to finish has
  /// to be able to ask whether it has.
  T? get value => _result.hasValue ? _result.value as T : null;

  @override
  void forgetAnswer() {
    _generation++;
    _result = Loadable<T>();
  }

  /// Asks again. The last answer stays on screen meanwhile where it answers the same question, and
  /// afterwards as well where [unless] holds by the time the new one is here.
  @override
  Future<void> refresh({bool Function()? unless}) async {
    final generation = ++_generation;
    final before = _result;
    final another = asksAnother();
    final narrowed = narrowing;
    setState(() {
      _result = (another ? Loadable<T>() : _result).loading();
      _isEarlier = _result.hasValue && (_isEarlier || narrowed != _narrowed);
      _narrowed = narrowed;
    });
    try {
      final value = await ask();
      if (!mounted || generation != _generation) return;
      if (_result.hasValue && !_isEarlier && (unless?.call() ?? false)) {
        setState(() => _result = before.isLoading ? before.ready(before.value as T) : before);
        return;
      }
      setState(() {
        _result = _result.ready(value);
        _isEarlier = false;
      });
      answered(value);
    } catch (cause) {
      if (!mounted || generation != _generation) return;
      _hasFailed(refusalIn(cause) ?? ApiException(status: 500, code: 'client', message: '$cause'));
    }
  }

  /// An answer to the same question is kept and marked. One to the choice before is not what was
  /// asked for, and goes.
  void _hasFailed(ApiException cause) => setState(() {
    _result = (_isEarlier ? Loadable<T>() : _result).failed(cause);
    _isEarlier = false;
  });
}

/// Loads something once and rebuilds through its states.
class AsyncView<T> extends StatefulWidget {
  const AsyncView({
    super.key,
    required this.load,
    required this.builder,
    this.skeleton,
    this.onLoaded,
    this.also,
  });

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value, LoadState state) builder;
  final Widget? skeleton;
  final void Function(T value)? onLoaded;

  /// What the page itself narrows the question by: `() => (_metric, _horizon)`. Another choice
  /// asks again, and the answer to the one before is seen to be waiting until the new one comes.
  final Object? Function()? also;

  @override
  State<AsyncView<T>> createState() => AsyncViewState<T>();
}

class AsyncViewState<T> extends State<AsyncView<T>>
    with FollowsReading<AsyncView<T>>, _Asks<T, AsyncView<T>> {
  @override
  void initState() {
    super.initState();
    refresh();
  }

  @override
  void didUpdateWidget(AsyncView<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (narrowing != _narrowed) refresh();
  }

  @override
  Object? get narrowing => widget.also?.call();

  @override
  Future<T> ask() => widget.load();

  @override
  void answered(T value) => widget.onLoaded?.call(value);

  @override
  Widget build(BuildContext context) {
    final result = _result;

    if (result.hasValue) {
      final built = widget.builder(context, result.value as T, result.state);
      final content = Opacity(opacity: _isEarlier ? 0.55 : 1, child: built);

      return RefreshIndicator(
        onRefresh: refresh,
        // The labelling half of `Loadable.failed`'s promise, drawn here rather than left to
        // each of the twenty-eight call sites — four of which did it and twenty-four of which
        // did not. A notice above the figures, never instead of them: the figures are real,
        // they are simply the previous answer.
        child: result.isStale
            ? Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  StaleNotice(
                    state: result.notRefreshed!,
                    onRetry: result.isLoading ? null : refresh,
                  ),
                  Flexible(child: content),
                ],
              )
            : content,
      );
    }

    if (result.isLoading || result.state == LoadState.idle) {
      // A skeleton in the shape of what is coming, not a spinner in the middle of nothing.
      // Seventeen of this app's nineteen loading screens passed no skeleton and so showed a
      // spinner over a blank page, which says only "wait" and then jumps the layout when the
      // answer lands (MOB-10). A screen whose shape is nothing like a panel over rows still
      // passes one of its own.
      return widget.skeleton ?? const PanelSkeleton();
    }

    return RefreshIndicator(
      onRefresh: refresh,
      child: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 60),
          StateBlock.of(result, onRetry: refresh),
        ],
      ),
    );
  }
}

/// A page whose regions load on their own. Pulling it down asks every one of them again.
///
/// A plain column and not a lazy list: a region scrolled out of a lazy list is thrown away, and
/// it would ask its question again each time the reader scrolled back to it.
class SectionedPage extends StatefulWidget {
  const SectionedPage({super.key, required Widget this.child, this.padding})
    : slivers = const [],
      controller = null;

  /// A page that is built as it is read. Its slivers keep their own room.
  const SectionedPage.long({super.key, required this.slivers, this.controller})
    : child = null,
      padding = null;

  final Widget? child;
  final List<Widget> slivers;
  final ScrollController? controller;

  /// The room of a page, unless something else is said.
  final EdgeInsetsGeometry? padding;

  /// Asks every region of the page around [context] again, after something on it was changed.
  static Future<void> refresh(BuildContext context) async =>
      context.findAncestorStateOfType<SectionedPageState>()?.refresh();

  @override
  State<SectionedPage> createState() => SectionedPageState();
}

class SectionedPageState extends State<SectionedPage> {
  final _sections = <AsyncSectionState<dynamic>>{};

  /// The part that says for every other that the phone reaches nobody: the first of them, where none of them has anything
  /// to show. Where one has, each says for itself which part is missing.
  final _speaks = ValueNotifier<AsyncSectionState<dynamic>?>(null);

  /// A part comes and goes while the page is being built, so they are asked once it stands.
  void _heard() => WidgetsBinding.instance.addPostFrameCallback((_) {
    if (!mounted) return;
    final parts = [
      for (final one in _sections)
        if (!one.widget.isFrame) one,
    ];
    _speaks.value = parts.length > 1 && parts.every((one) => one._isCutOff) ? parts.first : null;
  });

  @override
  void dispose() {
    _speaks.dispose();
    super.dispose();
  }

  Future<void> refresh() => Future.wait([
    for (final section in {..._sections}) section.refresh(),
  ]);

  @override
  Widget build(BuildContext context) {
    // A page shorter than the screen can still be pulled down.
    const always = AlwaysScrollableScrollPhysics();
    if (widget.child case final child?) {
      return RefreshIndicator(
        onRefresh: refresh,
        child: SingleChildScrollView(
          physics: always,
          padding: widget.padding ?? pageRoom(context),
          child: SizedBox(width: double.infinity, child: child),
        ),
      );
    }
    final page = CustomScrollView(
      controller: widget.controller,
      physics: always,
      slivers: widget.slivers,
    );

    // Inside an [AsyncView] it is that one which is pulled, and the regions beside its answer follow it.
    return context.findAncestorWidgetOfExactType<RefreshIndicator>() == null
        ? RefreshIndicator(onRefresh: refresh, child: page)
        : page;
  }
}

/// One region of a [SectionedPage]: its own question, its own skeleton, its own failure. Where the phone reaches nobody
/// and no region has anything to show, the first of them says it for the page.
///
/// The answer belongs to the question it was asked for. Whatever the question depends on goes in
/// the [key], so that a new question starts from nothing: figures left on screen while the next
/// ones are fetched stand, for that moment, under another company's name or another period.
///
/// ```dart
/// AsyncSection(
///   key: ValueKey(status),
///   load: () => repository.approvals(status: status),
///   builder: (context, payload) => …,
/// )
/// ```
class AsyncSection<T> extends StatefulWidget {
  const AsyncSection({
    super.key,
    required this.load,
    required this.builder,
    this.title,
    this.called,
    this.initial,
    this.rows = 3,
    this.panel = false,
    this.shape,
    this.beside,
    this.of,
    this.isFrame = false,
    this.grip,
    this.over,
  });

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value) builder;

  /// The answer it stands beside, where the page is one that is asked for as a whole. When another one is
  /// here this asks again as well, and what it said stays on the screen meanwhile.
  final Object? beside;

  /// What the question hangs on that the page itself is told: the company, the office, which of several lists. Where it is
  /// another one the answer goes and this asks again, whatever key it carries: a [GlobalKey] outlives every choice. A plain
  /// value, a text or a record, for it is told apart by `==`.
  final Object? of;

  /// For a part that is left out while there is nothing in it: what it is about. Nothing is drawn
  /// while it loads, and a failure says which part is missing.
  final String? title;

  /// Whether it is no part of the page but asks what its parts need first, whose they are, and holds them.
  final bool isFrame;

  /// What the part is called, where several stand on one page: it comes in its shape as every other, and
  /// a failure is one low piece that says which part is missing.
  final String? called;

  /// The corner that is out of it, where a [called] part is one of two that grip into each other: it keeps clear of the other one
  /// while it comes and where it fails as well.
  final Cuts? grip;

  /// What stands over it where it could not be read: what a register was narrowed by, for that may be why, and asking again would
  /// be answered the same way. Not where nothing can be reached, nor where it is closed to the reader.
  final Widget Function(BuildContext context)? over;

  /// An answer already in hand, drawn at once instead of asked for.
  final T? initial;

  /// The shape of what is coming: how many rows, and whether a large figure leads them.
  final int rows;
  final bool panel;

  /// The same, for a region that comes in another shape: a drawing, a lead.
  final Widget? shape;

  @override
  State<AsyncSection<T>> createState() => AsyncSectionState<T>();
}

class AsyncSectionState<T> extends State<AsyncSection<T>>
    with FollowsReading<AsyncSection<T>>, _Asks<T, AsyncSection<T>> {
  late final SectionedPageState? _page = context.findAncestorStateOfType<SectionedPageState>();

  @override
  void initState() {
    super.initState();
    _page?._sections.add(this);

    if (widget.initial case final known?) {
      _result = Loadable<T>().ready(known);
      // It was asked for by the page, for whoever is being read now.
      asksAnother();
    } else {
      refresh();
    }
  }

  @override
  void didUpdateWidget(AsyncSection<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.of != widget.of) {
      forgetAnswer();
      if (widget.initial case final known?) {
        _result = Loadable<T>().ready(known);
        asksAnother();
      } else {
        refresh();
      }
    } else if (!identical(oldWidget.beside, widget.beside)) {
      refresh();
    }
  }

  /// Nothing is here, for the phone reaches nobody.
  bool get _isCutOff => _result.state == LoadState.offline && !_result.hasValue;

  @override
  void setState(VoidCallback fn) {
    super.setState(fn);
    _page?._heard();
  }

  @override
  void dispose() {
    _page?._sections.remove(this);
    _page?._heard();
    super.dispose();
  }

  @override
  Future<T> ask() => widget.load();

  @override
  Widget build(BuildContext context) {
    final result = _result;

    // Where a question may be answered with nothing, that is an answer too, and no failure.
    if (result.hasValue || (result.state == LoadState.ready && null is T)) {
      // As high as what it says: a sheet that waits for its choices stands at the foot of the window, its act under the thumb.
      final old = result.isStale
          ? StaleNotice(
              state: result.notRefreshed!,
              onRetry: result.isLoading ? null : refresh,
              margin: EdgeInsets.zero,
            )
          : null;
      final isBelow = widget.grip?.topStart != null;

      return Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (old != null && !isBelow) ...[old, const SizedBox(height: 12)],
          widget.builder(context, result.value as T),
          if (old != null && isBelow) ...[const SizedBox(height: 12), old],
        ],
      );
    }

    if (result.isLoading || result.state == LoadState.idle) {
      return widget.title != null
          ? const SizedBox.shrink()
          : widget.shape ??
                (widget.grip == null
                    ? PanelSkeleton(rows: widget.rows, panel: widget.panel, scrollable: false)
                    : ExcludeSemantics(
                        child: _gripping(
                          const Skeleton(width: 120),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            spacing: Space.five,
                            children: [
                              for (var at = 0; at < widget.rows; at++)
                                Skeleton(width: at.isEven ? 220 : 160),
                            ],
                          ),
                        ),
                      ));
    }

    return switch (_page) {
      final page? => ValueListenableBuilder(
        valueListenable: page._speaks,
        builder: (context, speaks, _) => switch (speaks) {
          null => _failed(context),
          _ when speaks == this => _failed(context, forAll: page.refresh),
          _ => const SizedBox.shrink(),
        },
      ),
      null => _failed(context),
    };
  }

  /// One piece of a pair: the lower one has its name beside the foot that grips into it, the upper one keeps its own foot free.
  Widget _gripping(Widget name, Widget child) => Tile(
    grip: widget.grip,
    rank: widget.panel && _result.isLoading ? Rank.lead : Rank.usual,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        BesideGrip(widget.grip, child: name),
        child,
        AboveGrip(widget.grip),
      ],
    ),
  );

  /// What went wrong with this part, or with all of the page where it speaks for the others too.
  Widget _failed(BuildContext context, {Future<void> Function()? forAll}) {
    final result = _result;
    final hasOver = widget.over != null && result.state == LoadState.error;
    // What stands over it says whose it is.
    if ((forAll == null && !hasOver ? widget.called : null) case final name?) {
      final block = StateBlock.of(result, onRetry: refresh, isLine: true);

      return widget.grip == null
          ? Tile(title: name, child: block)
          : _gripping(Headline(name), block);
    }

    final said = Padding(
      padding: const EdgeInsets.symmetric(vertical: 28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 16,
        children: [
          if ((forAll == null ? widget.title : null) case final name?)
            Text(name, style: Theme.of(context).textTheme.titleMedium, textAlign: TextAlign.center),
          StateBlock.of(result, onRetry: forAll ?? refresh),
        ],
      ),
    );

    return switch (widget.over) {
      final over? when hasOver => Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [over(context), said],
      ),
      _ => said,
    };
  }
}

/// What a reader sees *above* data that is no longer the answer to the question on the label.
///
/// Distinct from [StateBlock], which replaces the content because there is no content: this
/// one sits over figures that are real and are the previous scope's. The sentence says which
/// of the two it is, because "not permitted" and "no connection" send a reader to look in
/// completely different places.
class StaleNotice extends StatelessWidget {
  const StaleNotice({
    super.key,
    required this.state,
    this.onRetry,
    this.margin = const EdgeInsets.fromLTRB(12, 4, 12, 4),
  });

  final LoadState state;
  final EdgeInsetsGeometry margin;

  /// Null for a refusal: asking again for something this account may not read is refused
  /// again, and a button that cannot work is worse than no button.
  final Future<void> Function()? onRetry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final (icon, body, news) = switch (state) {
      LoadState.forbidden => (Signs.lock, 'state.notRefreshedForbidden', News.calm),
      LoadState.off => (Signs.pause, 'state.offBody', News.calm),
      LoadState.offline => (Signs.wifiOff, 'state.notRefreshedOffline', News.watch),
      _ => (Signs.syncOff, 'state.notRefreshedError', News.critical),
    };

    return Padding(
      padding: margin,
      child: StateLine(
        [
          Caution(
            title: strings('state.notRefreshed'),
            body: strings(body),
            news: news,
            sign: icon,
          ),
        ],
        inFull: true,
        act: onRetry == null ? null : Again(strings('app.retry'), onPressed: onRetry),
      ),
    );
  }
}

/// What a reader sees instead of data, with the reason spelled out.
class StateBlock extends StatelessWidget {
  const StateBlock({
    super.key,
    required this.state,
    this.onRetry,
    this.title,
    this.body,
    this.missing,
    this.isLine = false,
    this.act,
  });

  /// What a question ended with, where it brought nothing to show.
  StateBlock.of(Loadable<Object?> result, {super.key, this.onRetry, this.isLine = false})
    : state = result.state,
      title = null,
      body = result.error?.whyClosed,
      missing = result.error?.saidOfNothing,
      act = null;

  /// What stands where a page that asks by itself had [thrown] instead of an answer: refused, without a connection, turned
  /// off or failed, each in its own words, and no name of the code. [title] says what did not come where it only failed.
  factory StateBlock.ofFailure(
    Object thrown, {
    String? title,
    required Future<void> Function() onRetry,
  }) {
    final cause =
        refusalIn(thrown) ?? ApiException(status: 500, code: 'client', message: '$thrown');
    final state = const Loadable<Object>().failed(cause).state;

    return StateBlock(
      state: state,
      title: state == LoadState.error ? title : null,
      body: cause.whyClosed,
      missing: cause.saidOfNothing,
      onRetry: onRetry,
    );
  }

  final LoadState state;
  final Future<void> Function()? onRetry;
  final String? title;
  final String? body;

  /// What the server says of a thing that is not there: it stands in place of both, and nothing is asked again.
  final String? missing;

  /// Whether it is one line in a piece that has its own name.
  final bool isLine;

  /// Where there is nothing: what would fill it.
  final Widget? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (icon, defaultTitle, defaultBody, retryable) = switch (state) {
      LoadState.offline => (Signs.wifiOff, 'state.offline', 'state.offlineBody', true),
      LoadState.forbidden => (Signs.lock, 'state.forbidden', 'state.forbiddenBody', false),
      LoadState.off => (Signs.pause, 'state.off', 'state.offBody', false),
      LoadState.empty => (Signs.inbox, 'state.empty', null, false),
      LoadState.unknown => (Signs.help, 'state.unknown', 'state.unknownBody', false),
      _ => (Signs.alert, 'state.error', 'state.errorBody', true),
    };

    if (missing case final said? when state == LoadState.error) {
      return Blank(
        sign: Signs.help,
        room: isLine ? Room.row : Room.tile,
        title: title ?? said,
        body: title == null ? null : said,
        act: act,
      );
    }

    return Blank(
      sign: icon,
      room: isLine ? Room.row : Room.tile,
      title: title ?? strings(defaultTitle),
      body: body ?? (defaultBody == null ? null : strings(defaultBody)),
      act: retryable && onRetry != null ? Again(strings('app.retry'), onPressed: onRetry) : act,
    );
  }
}

/// The shape of a page before its answer arrives: the tile that leads, and a sheet of rows.
///
/// Drawn at the sizes the real content uses, so the page does not move when it is replaced.
class PanelSkeleton extends StatelessWidget {
  const PanelSkeleton({super.key, this.rows = 4, this.panel = true, this.scrollable = true});

  /// How many list rows to draw under the panel.
  final int rows;

  /// Whether the screen leads with a large figure panel.
  final bool panel;

  /// False inside something that already scrolls — a sheet with its own controller, or one
  /// section of a page.
  final bool scrollable;

  @override
  Widget build(BuildContext context) {
    final children = [
      if (panel) const LeadShape(hasDrawing: false),
      if (rows > 0) Shape.rows(rows),
    ];
    final shapes = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: children,
    );

    return scrollable ? ListView(padding: pageRoom(context), children: [shapes]) : shapes;
  }
}

/// What stands beside a line while the server works on what was pressed in it: it confirms the press, where a page that
/// is waiting shows the shape of what will come. A button turns by itself (`Act(isUnderWay:)`). It has the ink of its
/// ground, is told to whoever hears the page, and stands still for whoever asks for less movement.
class PressedMark extends StatelessWidget {
  const PressedMark({super.key, this.size = 18});

  final double size;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    label: Strings.of(context)('app.loading'),
    child: ExcludeSemantics(
      child: SizedBox.square(
        dimension: size,
        child: CircularProgressIndicator(
          strokeWidth: 2,
          color: context.shades.text,
          value: MediaQuery.disableAnimationsOf(context) ? 0.7 : null,
        ),
      ),
    ),
  );
}

/// One piece of such a shape.
class Skeleton extends StatelessWidget {
  const Skeleton({super.key, this.height = 14, this.width, this.radius = Corner.mark});

  final double height;
  final double? width;
  final double radius;

  @override
  Widget build(BuildContext context) => Shape(height: height, width: width, radius: radius);
}
