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
import '../../theme/app_theme.dart';
import 'primitives.dart' show UprightIcon;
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
          StateBlock(state: result.state, body: result.error?.whyClosed, onRetry: refresh),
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
  const SectionedPage({super.key, required this.child, this.padding = pagePadding});

  static const pagePadding = EdgeInsets.fromLTRB(16, 12, 16, 28);

  final Widget child;
  final EdgeInsetsGeometry padding;

  /// Asks every region of the page around [context] again, after something on it was changed.
  static Future<void> refresh(BuildContext context) async =>
      context.findAncestorStateOfType<SectionedPageState>()?.refresh();

  @override
  State<SectionedPage> createState() => SectionedPageState();
}

class SectionedPageState extends State<SectionedPage> {
  final _sections = <AsyncSectionState<dynamic>>{};

  Future<void> refresh() => Future.wait([
    for (final section in {..._sections}) section.refresh(),
  ]);

  @override
  Widget build(BuildContext context) => RefreshIndicator(
    onRefresh: refresh,
    child: SingleChildScrollView(
      // A page shorter than the screen can still be pulled down.
      physics: const AlwaysScrollableScrollPhysics(),
      padding: widget.padding,
      child: SizedBox(width: double.infinity, child: widget.child),
    ),
  );
}

/// One region of a [SectionedPage]: its own question, its own skeleton, its own failure.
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
    this.initial,
    this.rows = 3,
    this.panel = false,
    this.beside,
  });

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value) builder;

  /// The answer it stands beside, where the page is one that is asked for as a whole. When another one is
  /// here this asks again as well, and what it said stays on the screen meanwhile.
  final Object? beside;

  /// For a part that is left out while there is nothing in it: what it is about. Nothing is drawn
  /// while it loads, and a failure says which part is missing.
  final String? title;

  /// An answer already in hand, drawn at once instead of asked for.
  final T? initial;

  /// The shape of what is coming: how many rows, and whether a large figure leads them.
  final int rows;
  final bool panel;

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
    if (!identical(oldWidget.beside, widget.beside)) refresh();
  }

  @override
  void dispose() {
    _page?._sections.remove(this);
    super.dispose();
  }

  @override
  Future<T> ask() => widget.load();

  @override
  Widget build(BuildContext context) {
    final result = _result;

    // Where a question may be answered with nothing, that is an answer too, and no failure.
    if (result.hasValue || (result.state == LoadState.ready && null is T)) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (result.isStale) ...[
            StaleNotice(
              state: result.notRefreshed!,
              onRetry: result.isLoading ? null : refresh,
              margin: EdgeInsets.zero,
            ),
            const SizedBox(height: 12),
          ],
          widget.builder(context, result.value as T),
        ],
      );
    }

    if (result.isLoading || result.state == LoadState.idle) {
      return widget.title != null
          ? const SizedBox.shrink()
          : PanelSkeleton(rows: widget.rows, panel: widget.panel, scrollable: false);
    }

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 28),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 16,
        children: [
          if (widget.title case final name?)
            Text(name, style: Theme.of(context).textTheme.titleMedium, textAlign: TextAlign.center),
          StateBlock(state: result.state, body: result.error?.whyClosed, onRetry: refresh),
        ],
      ),
    );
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
    this.margin = const EdgeInsets.fromLTRB(16, 10, 16, 0),
  });

  final LoadState state;
  final EdgeInsetsGeometry margin;

  /// Null for a refusal: asking again for something this account may not read is refused
  /// again, and a button that cannot work is worse than no button.
  final Future<void> Function()? onRetry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    final (icon, body, tone) = switch (state) {
      LoadState.forbidden => (
        Icons.lock_outline_rounded,
        'state.notRefreshedForbidden',
        colors.muted,
      ),
      LoadState.off => (Icons.pause_circle_outline_rounded, 'state.offBody', colors.muted),
      LoadState.offline => (Icons.wifi_off_rounded, 'state.notRefreshedOffline', colors.warning),
      _ => (Icons.sync_problem_rounded, 'state.notRefreshedError', colors.negative),
    };

    return Container(
      margin: margin,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: tone.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: tone.withValues(alpha: 0.32)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          UprightIcon(icon, size: 18, color: tone),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings('state.notRefreshed'),
                  style: TextStyle(color: tone, fontSize: 13.5, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 2),
                Text(strings(body), style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ),
          if (onRetry != null) ...[
            const SizedBox(width: 8),
            TextButton(
              onPressed: onRetry,
              style: TextButton.styleFrom(
                padding: const EdgeInsetsDirectional.symmetric(horizontal: 10),
                minimumSize: const Size(0, 32),
                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              child: Text(strings('app.retry')),
            ),
          ],
        ],
      ),
    );
  }
}

/// What a reader sees instead of data, with the reason spelled out.
class StateBlock extends StatelessWidget {
  const StateBlock({super.key, required this.state, this.onRetry, this.title, this.body});

  final LoadState state;
  final Future<void> Function()? onRetry;
  final String? title;
  final String? body;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    final (icon, defaultTitle, defaultBody, retryable) = switch (state) {
      LoadState.offline => (Icons.wifi_off_rounded, 'state.offline', 'state.offlineBody', true),
      LoadState.forbidden => (
        Icons.lock_outline_rounded,
        'state.forbidden',
        'state.forbiddenBody',
        false,
      ),
      LoadState.off => (Icons.pause_circle_outline_rounded, 'state.off', 'state.offBody', false),
      LoadState.empty => (Icons.inbox_outlined, 'state.empty', null, false),
      LoadState.unknown => (
        Icons.help_outline_rounded,
        'state.unknown',
        'state.unknownBody',
        false,
      ),
      _ => (Icons.error_outline_rounded, 'state.error', 'state.errorBody', true),
    };

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        UprightIcon(icon, size: 34, color: colors.subtle),
        const SizedBox(height: 12),
        Text(
          title ?? strings(defaultTitle),
          style: Theme.of(context).textTheme.titleMedium,
          textAlign: TextAlign.center,
        ),
        if (body != null || defaultBody != null) ...[
          const SizedBox(height: 6),
          Text(
            body ?? strings(defaultBody!),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            textAlign: TextAlign.center,
          ),
        ],
        if (retryable && onRetry != null) ...[
          const SizedBox(height: 16),
          OutlinedButton(onPressed: onRetry, child: Text(strings('app.retry'))),
        ],
      ],
    );
  }
}

/// A grey block the shape of the thing being loaded, so the page does not jump when the
/// real content lands.
/// The shape of a Premier screen before its answer arrives: a heading, a panel, some rows.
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
    final children = <Widget>[
      const Skeleton(height: 12, width: 120),
      const SizedBox(height: 14),
      if (panel) ...[const Skeleton(height: 120, radius: 16), const SizedBox(height: 14)],
      for (var i = 0; i < rows; i++) ...[
        const Skeleton(height: 68, radius: 14),
        const SizedBox(height: 10),
      ],
    ];

    if (!scrollable) {
      return Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: children,
      );
    }

    return ListView(padding: const EdgeInsets.fromLTRB(16, 14, 16, 28), children: children);
  }
}

/// What stands in a button while the server works on what it asked for: it confirms the press, where
/// a page that is waiting shows the shape of what will come.
class PressedMark extends StatelessWidget {
  const PressedMark({super.key, this.size = 18});

  final double size;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: size,
    height: size,
    child: const CircularProgressIndicator.adaptive(strokeWidth: 2),
  );
}

class Skeleton extends StatelessWidget {
  const Skeleton({super.key, this.height = 14, this.width, this.radius = 6});

  final double height;
  final double? width;
  final double radius;

  @override
  Widget build(BuildContext context) => Container(
    height: height,
    width: width,
    decoration: BoxDecoration(
      color: PremierColors.of(context).subtle.withValues(alpha: 0.18),
      borderRadius: BorderRadius.circular(radius),
    ),
  );
}
