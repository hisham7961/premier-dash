/// Having a brief written of days that are over. A worker writes it, so this asks after it until it is
/// there, has failed, or takes longer than anybody would wait for.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/states.dart' show SectionedPage;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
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

  Future<void> _ask(BuildContext context) async {
    final answer = await showSheet<Json>(
      context,
      FormSheet(
        title: say(context, 'write.title'),
        body: say(context, 'write.body'),
        action: say(context, 'write.action'),
        asks: (_) => [
          FormAsk.choice('kind', say(context, 'write.kind'), required: true, [
            for (final kind in rhythms) (kind, say(context, 'kinds.$kind'), null),
          ]),
          FormAsk.day('on', say(context, 'write.on'), hint: say(context, 'write.onHint')),
        ],
        send: (answers) => widget.desk.repository.write('${answers['kind']}', answers['on']),
      ),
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        // One that is on its way is not asked for a second time.
        if (_stage != _Stage.waiting)
          ActBar(firm: false, first: PageAct.asking(say(context, 'write.open'), _ask)),
        if (_stage case final stage?)
          Semantics(
            liveRegion: true,
            child: stage == _Stage.waiting
                ? UnderWay(say(context, 'write.waiting'))
                : NoteBox(
                    tone: stage == _Stage.failed ? Urgency.danger : null,
                    lines: [say(context, 'write.${stage.name}')],
                    action: switch (widget.desk.tap(context, _made?['link'] as String?)) {
                      final open? => LinkLine(say(context, 'write.openIt'), open),
                      null => null,
                    },
                  ),
          ),
      ],
    );
  }
}
