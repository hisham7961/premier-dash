/// Whose records are on the screen, for everything that loads some.
///
/// The companies chosen at the top, the reader who is signed in and what they may see now belong to every
/// question a page asks. [ReadingScope] stands above the whole application and [FollowsReading] is what loads
/// under it: when either changes, what stood there goes before the next frame is drawn, an answer
/// on its way is dropped, and the same thing is asked again. No page has to remember to.
library;

import 'package:flutter/scheduler.dart' show SchedulerBinding, SchedulerPhase;
import 'package:material_ui/material_ui.dart';

import '../../state/app_state.dart';

/// Whose records are read, and the days, the currency and the tax the figures are read in.
typedef Reading = ({bool byNobody, String whose, String which});

/// Stands above every page, in `app.dart`.
class ReadingScope extends StatefulWidget {
  const ReadingScope({super.key, required this.auth, required this.filters, required this.child});

  final AuthController auth;
  final FiltersController filters;
  final Widget child;

  /// Read as a question is put, without being told of what changes later.
  static Reading? at(BuildContext context) =>
      context.getInheritedWidgetOfExactType<_ReadingNow>()?.live();

  static Reading? follow(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_ReadingNow>()?.live();

  @override
  State<ReadingScope> createState() => _ReadingScopeState();
}

class _ReadingScopeState extends State<ReadingScope> {
  late Reading _now = _read();

  Reading _read() {
    final filters = widget.filters;
    final companies = filters.companyIds.toList()..sort();
    final query = {...filters.analyticsQuery}..remove('companies');

    return (
      byNobody: widget.auth.user == null,
      whose: '${widget.auth.user?.id}|${widget.auth.user?.authority}|${companies.join(',')}',
      which: '$query',
    );
  }

  @override
  void initState() {
    super.initState();
    widget.auth.addListener(_changed);
    widget.filters.addListener(_changed);
  }

  @override
  void dispose() {
    widget.auth.removeListener(_changed);
    widget.filters.removeListener(_changed);
    super.dispose();
  }

  void _changed() {
    if (!mounted || _read().whose == _now.whose) return;

    // A page may settle the companies while it is being built, and is then told after it.
    if (SchedulerBinding.instance.schedulerPhase == SchedulerPhase.persistentCallbacks) {
      SchedulerBinding.instance.addPostFrameCallback((_) => _changed());
      SchedulerBinding.instance.ensureVisualUpdate();
    } else {
      setState(() => _now = _read());
    }
  }

  @override
  Widget build(BuildContext context) =>
      _ReadingNow(live: _read, whose: _now.whose, child: widget.child);
}

class _ReadingNow extends InheritedWidget {
  const _ReadingNow({required this.live, required this.whose, required super.child});

  final Reading Function() live;
  final String whose;

  @override
  bool updateShouldNotify(_ReadingNow oldWidget) => whose != oldWidget.whose;
}

/// For the state of whatever holds an answer of the server.
mixin FollowsReading<W extends StatefulWidget> on State<W> {
  Reading? _reading;
  bool _hasAsked = false;

  /// Puts the question again. It says so with [asksAnother].
  Future<void> refresh();

  /// Lets go of the answer on the screen and of the one on its way.
  void forgetAnswer();

  /// To be called as a question is put. True where the answer on the screen belongs to another
  /// one: of other companies, another reader or other days. It goes before this one is asked.
  bool asksAnother() {
    final now = ReadingScope.at(context);
    final another = _hasAsked && (now?.whose != _reading?.whose || now?.which != _reading?.which);
    _reading = now;
    _hasAsked = true;

    return another;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final now = ReadingScope.follow(context);
    // The days do not concern every answer, so a page that follows them asks for itself.
    if (!_hasAsked || now == null || now.whose == _reading?.whose) return;

    forgetAnswer();
    if (now.byNobody) {
      _reading = now;
    } else {
      refresh();
    }
  }
}
