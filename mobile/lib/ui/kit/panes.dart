/// Two pages beside each other where there is room for them: what is chosen from, and what was chosen.
///
/// On a phone there is one page, and [Panes] is not there. In a window of [Panes.from] points and
/// more the shell draws it: what a page opens with [openPage] then stands beside that page and takes
/// the place of the last one, and what is opened from there goes on top of it.
library;

import 'dart:math' as math;

import 'package:flutter/scheduler.dart' show SchedulerBinding, SchedulerPhase;
import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'light.dart';

class Panes extends StatefulWidget {
  const Panes({super.key, required this.child});

  /// The page that is chosen from.
  final Widget child;

  /// How wide a window is that has a dock, and room for a second page.
  static const double from = 720;

  /// Opens [page] beside the one [context] stands in, where there is a beside. Null where there is
  /// none, or where [context] already stands in it.
  static Future<T?>? open<T>(BuildContext context, Widget page) =>
      context.getInheritedWidgetOfExactType<_ChosenFrom>()?.panes._open<T>(page);

  /// [builder] for something that lies over the whole window and was opened from [context]: what it opens in turn
  /// goes where a page opened from [context] goes.
  static WidgetBuilder along(BuildContext context, WidgetBuilder builder) =>
      switch (context.getInheritedWidgetOfExactType<_ChosenFrom>()) {
        final from? => (over) => _ChosenFrom(
          panes: from.panes,
          child: Builder(builder: builder),
        ),
        null => builder,
      };

  /// The navigator of the pages that are chosen from, for whoever stands outside of them and holds the
  /// context of the [Panes]. Null on a phone.
  static NavigatorState? fromOf(BuildContext? panes) => switch (panes) {
    StatefulElement(state: final _PanesState state) => state._from.currentState,
    _ => null,
  };

  /// Whether the page [context] stands in is the first of those beside the list, which is put away
  /// rather than gone back from.
  static bool isBeside(BuildContext context) =>
      ModalRoute.of(context)?.settings.name == _PanesState.first;

  @override
  State<Panes> createState() => _PanesState();
}

class _PanesState extends State<Panes> {
  static const first = 'beside';

  final _from = GlobalKey<NavigatorState>();
  final _beside = GlobalKey<NavigatorState>();

  /// Something stands beside the list, and there is a page of the list to go back to.
  bool _isOpen = false;
  bool _goesBack = false;

  Future<T?> _open<T>(Widget page) => _beside.currentState!.pushAndRemoveUntil<T>(
    PageRouteBuilder<T>(
      settings: const RouteSettings(name: first),
      transitionDuration: Time.base,
      reverseTransitionDuration: Time.quick,
      pageBuilder: (_, _, _) =>
          page is CenterLight ? page : CenterLight(HouseCenter.overview, child: page),
      transitionsBuilder: (_, coming, _, child) => FadeTransition(opacity: coming, child: child),
    ),
    (route) => route.isFirst,
  );

  /// The two are told of by their navigators, sometimes while the page is being laid out.
  void _told(VoidCallback change) {
    void now() {
      if (mounted) setState(change);
    }

    if (SchedulerBinding.instance.schedulerPhase == SchedulerPhase.persistentCallbacks) {
      SchedulerBinding.instance.addPostFrameCallback((_) => now());
    } else {
      now();
    }
  }

  /// What was opened last is what a press on back takes away: beside the list first.
  void _back() {
    final last = _isOpen ? _beside.currentState : _from.currentState;
    last?.maybePop();
  }

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: !_isOpen && !_goesBack,
    onPopInvokedWithResult: (gone, _) {
      if (!gone) _back();
    },
    child: LayoutBuilder(
      builder: (context, room) {
        final beside = (room.maxWidth * 0.5).clamp(340.0, 560.0);

        return Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: NotificationListener<NavigationNotification>(
                onNotification: (told) {
                  if (told.canHandlePop != _goesBack) _told(() => _goesBack = told.canHandlePop);

                  return true;
                },
                child: _ChosenFrom(
                  panes: this,
                  // Each of the two is a window of its own to what stands in it.
                  child: _Window(
                    wide: room.maxWidth - (_isOpen ? beside : 0),
                    child: Navigator(
                      key: _from,
                      pages: [MaterialPage<void>(key: const ValueKey('from'), child: widget.child)],
                      onDidRemovePage: (_) {},
                    ),
                  ),
                ),
              ),
            ),
            AnimatedContainer(
              duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.slow,
              curve: spring,
              width: _isOpen ? beside : 0,
              child: ClipRect(
                child: OverflowBox(
                  alignment: AlignmentDirectional.centerStart,
                  minWidth: beside,
                  maxWidth: beside,
                  child: ExcludeFocus(
                    excluding: !_isOpen,
                    child: ExcludeSemantics(
                      excluding: !_isOpen,
                      child: NotificationListener<NavigationNotification>(
                        onNotification: (told) {
                          final isOpen = _beside.currentState?.canPop() ?? false;
                          if (isOpen != _isOpen) _told(() => _isOpen = isOpen);

                          return true;
                        },
                        child: _Window(
                          wide: beside,
                          child: Navigator(
                            key: _beside,
                            onGenerateInitialRoutes: (_, _) => [
                              PageRouteBuilder<void>(pageBuilder: (_, _, _) => const SizedBox()),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        );
      },
    ),
  );
}

class _Window extends StatelessWidget {
  const _Window({required this.wide, required this.child});

  final double wide;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final whole = MediaQuery.of(context);

    return MediaQuery(
      data: whole.copyWith(size: Size(wide, whole.size.height)),
      // Whatever opens in a window silences what was drawn before it, as far as the next part that stands for itself:
      // without one here that was the rail, and the list whose record stands beside it.
      child: Semantics(container: true, explicitChildNodes: true, child: child),
    );
  }
}

/// The page that is chosen from, and what stands beside it.
class _ChosenFrom extends InheritedWidget {
  const _ChosenFrom({required this.panes, required super.child});

  final _PanesState panes;

  @override
  bool updateShouldNotify(_ChosenFrom old) => old.panes != panes;
}

/// The room around what a page holds: narrow at the sides of a phone, and in a window that is wider as
/// much as leaves lines that can be read. What floats over the foot of the page is scrolled past.
EdgeInsets pageRoom(
  BuildContext context, {
  double above = 4,
  double below = 28,
  bool hasSides = false,
}) {
  final widest = hasSides ? _widestOfTwo : _widest;
  final aside = math.max(12.0, (MediaQuery.sizeOf(context).width - widest) / 2);

  return EdgeInsets.fromLTRB(aside, above, aside, below + MediaQuery.paddingOf(context).bottom);
}

/// As wide as a page is read.
const double _widest = 760;

/// The same where the page has two sides.
const double _widestOfTwo = 1200;
