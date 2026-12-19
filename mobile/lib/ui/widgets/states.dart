/// The states a panel can be in, and what each one says.
///
/// Seven, not two. Loading, ready, empty, error, offline and forbidden all look different to a
/// reader and mean different things to the business — and `idle` is the seventh, the state
/// before anything has been asked for, which is why a screen that has not fetched yet draws
/// nothing rather than an empty table. Collapsing them into a spinner and a blank is how a
/// dashboard ends up implying a figure is zero when it is simply missing.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';

enum LoadState { idle, loading, ready, empty, error, offline, forbidden }

/// Holds one request's result and the state it ended in.
class Loadable<T> {
  const Loadable({this.state = LoadState.idle, this.value, this.error});

  final LoadState state;
  final T? value;
  final ApiException? error;

  bool get isLoading => state == LoadState.loading;
  bool get isReady => state == LoadState.ready && value != null;
  bool get hasValue => value != null;

  Loadable<T> loading() => Loadable(state: LoadState.loading, value: value);

  Loadable<T> ready(T next) => Loadable(state: LoadState.ready, value: next);

  /// Keeps whatever was already loaded. A failed refresh should not wipe the figures a
  /// reader is looking at; it should say the refresh failed.
  Loadable<T> failed(ApiException cause) => Loadable(
    state: switch (cause) {
      _ when cause.isForbidden => LoadState.forbidden,
      _ when cause.isOffline => LoadState.offline,
      _ => LoadState.error,
    },
    value: value,
    error: cause,
  );
}

/// Loads something once and rebuilds through its states.
class AsyncView<T> extends StatefulWidget {
  const AsyncView({
    super.key,
    required this.load,
    required this.builder,
    this.skeleton,
    this.onLoaded,
  });

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value, LoadState state) builder;
  final Widget? skeleton;
  final void Function(T value)? onLoaded;

  @override
  State<AsyncView<T>> createState() => AsyncViewState<T>();
}

class AsyncViewState<T> extends State<AsyncView<T>> {
  /// Not `const Loadable()`. A constant cannot be generic over this state's `T`, so Dart
  /// inferred `Loadable<Never>` — which is a subtype of `Loadable<T>`, so it compiled — and
  /// then `ready(value)` on it took a `Never` and threw for every value that ever arrived.
  /// Every screen built on AsyncView showed "something went wrong" over a perfectly good
  /// answer. The regression test is in test/async_view_test.dart.
  Loadable<T> _result = Loadable<T>();

  @override
  void initState() {
    super.initState();
    refresh();
  }

  /// What is on screen now, if anything. A screen that waits for a queued job to finish has
  /// to be able to ask whether it has.
  T? get value => _result.hasValue ? _result.value as T : null;

  Future<void> refresh() async {
    setState(() => _result = _result.loading());
    try {
      final value = await widget.load();
      if (!mounted) return;
      setState(() => _result = _result.ready(value));
      widget.onLoaded?.call(value);
    } on ApiException catch (cause) {
      if (!mounted) return;
      setState(() => _result = _result.failed(cause));
    } catch (cause) {
      if (!mounted) return;
      setState(
        () =>
            _result = _result.failed(ApiException(status: 500, code: 'client', message: '$cause')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final result = _result;

    if (result.hasValue) {
      return RefreshIndicator(
        onRefresh: refresh,
        child: widget.builder(context, result.value as T, result.state),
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
          StateBlock(state: result.state, onRetry: refresh),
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
      LoadState.empty => (Icons.inbox_outlined, 'state.empty', null, false),
      _ => (Icons.error_outline_rounded, 'state.error', 'state.errorBody', true),
    };

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 34, color: colors.subtle),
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
