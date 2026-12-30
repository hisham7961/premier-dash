/// Having a brief written of days that are over. A worker writes it, so this asks after it until it is
/// there, has failed, or takes longer than anybody would wait for.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/states.dart' show SectionedPage;
import '../../legal/act_sheet.dart';
import '../look/look_words.dart' show WhileUnderWay;
import 'office_parts.dart';

const rhythms = ['daily', 'weekly', 'monthly', 'quarterly', 'annual'];

class WriteBrief extends StatefulWidget {
  const WriteBrief({
    super.key,
    required this.desk,
    this.every = const Duration(milliseconds: 2500),
    this.onWritten,
  });

  final OfficeDesk desk;
  final Duration every;

  /// What comes of it besides reading the page again.
  final Future<void> Function()? onWritten;

  @override
  State<WriteBrief> createState() => _WriteBriefState();
}

enum _Stage { waiting, ready, failed, long }

class _WriteBriefState extends State<WriteBrief> with WidgetsBindingObserver {
  /// Two minutes at the most.
  static const _most = 48;

  _Stage? _stage;
  Json? _made;
  Timer? _timer;

  /// Which asking this is. What comes back for one before it is dropped.
  int _turn = 0;

  /// What is asked next, kept while the app is away: nobody is looking, and it begins anew when somebody is back.
  VoidCallback? _next;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) => _wait();

  void _wait() {
    _timer?.cancel();
    if (_next case final next? when !WhileUnderWay.isAway) {
      _timer = Timer(widget.every, () {
        _next = null;
        next();
      });
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _ask() async {
    final answer = await openSheet<Json>(
      context,
      title: say(context, 'write.title'),
      about: say(context, 'write.body'),
      fits: true,
      builder: (_) => _Which(widget.desk),
    );
    if (answer == null || !mounted) return;
    _timer?.cancel();
    _next = null;
    setState(() {
      _turn += 1;
      _stage = _Stage.waiting;
      _made = null;
    });
    unawaited(_look(answer, _turn, _most));
  }

  Future<void> _look(Json asked, int turn, int left) async {
    Json? answer;
    try {
      answer = await widget.desk.repository.written(asked['kind'], asked['slot']);
    } on ApiException {
      // It goes on being written. What failed is only the asking, and it is asked again.
    }
    if (!mounted || turn != _turn) return;

    final state = mapOf(answer?['meta'])['asked'];
    final made = rowsOf(answer?['data']).firstOrNull;
    if (state == 'failed') {
      setState(() => _stage = _Stage.failed);
    } else if (answer != null && state != 'waiting' && made != null) {
      setState(() {
        _stage = _Stage.ready;
        _made = made;
      });
      await (widget.onWritten ?? () => SectionedPage.refresh(context))();
    } else if (left <= 1) {
      setState(() => _stage = _Stage.long);
    } else {
      _next = () => _look(asked, turn, left - 1);
      _wait();
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.desk.mayPrepare) return const SizedBox.shrink();

    // One that is on its way is not asked for a second time.
    final asks = _stage == _Stage.waiting
        ? null
        : Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(say(context, 'write.open'), onPressed: _ask),
          );

    return switch (_stage) {
      null => asks!,
      final stage => Semantics(
        liveRegion: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (stage == _Stage.waiting)
              UnderWay(say(context, 'write.waiting'))
            else
              StateLine(
                [
                  Caution(
                    title: say(context, 'write.${stage.name}'),
                    news: switch (stage) {
                      _Stage.failed => News.critical,
                      _Stage.ready => News.good,
                      _ => News.watch,
                    },
                  ),
                ],
                act: switch (widget.desk.tap(context, _made?['link'] as String?)) {
                  final open? => WordLink.on(say(context, 'write.openIt'), onPressed: open),
                  null => null,
                },
              ),
            ?asks,
          ],
        ),
      ),
    };
  }
}

/// Which brief is to be written, and as of what day. The day is today unless it is changed; the press on a kind has it
/// written.
class _Which extends StatefulWidget {
  const _Which(this.desk);

  final OfficeDesk desk;

  @override
  State<_Which> createState() => _WhichState();
}

class _WhichState extends State<_Which> with Acts {
  DateTime? _on;

  static String _sent(DateTime day) => day.toIso8601String().substring(0, 10);

  Future<void> _day() async {
    final now = DateTime.now();
    final day = await pickDay(
      context,
      opensOn: _on ?? now,
      first: DateTime(now.year - 10),
      last: now,
      title: say(context, 'write.on'),
    );
    if (day != null && mounted) setState(() => _on = day);
  }

  Future<void> _write(String kind) => act(() async {
    final on = _on;
    final asked = await widget.desk.repository.write(kind, on == null ? null : _sent(on));
    if (mounted) Navigator.of(context).pop(asked);
  });

  @override
  Widget build(BuildContext context) {
    final on = _on;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: ScopePick(
            label: say(context, 'write.on'),
            value: Strings.of(context)('strategy.parts.says', {
              'name': say(context, 'write.on'),
              'value': on == null
                  ? Strings.of(context)('strategy.phone.brief.today')
                  : formatsOf(context).date(_sent(on)),
            }),
            sign: Signs.calendar,
            onTap: _day,
            onClear: on == null ? null : () => setState(() => _on = null),
          ),
        ),
        const SizedBox(height: Space.two),
        for (final kind in rhythms)
          EntryRow(
            name: say(context, 'kinds.$kind'),
            goesOn: true,
            onTap: busy ? null : () => _write(kind),
          ),
        RefusalNote(refusals),
      ],
    );
  }
}
