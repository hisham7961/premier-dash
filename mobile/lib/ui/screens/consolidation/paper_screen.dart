/// One version of a group's structure, policy or accounts, or one of its entries: how it stands,
/// what it says, and what may be done with it.
///
/// It counts for nothing until somebody other than whoever wrote it has approved it, and what was
/// read is what is approved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/form_asks.dart' show saidOf;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show ReachBar, RecordAct;
import 'chart_body.dart';
import 'drafting.dart';
import 'entries_screen.dart';
import 'entry_body.dart';
import 'group_pieces.dart';
import 'policy_body.dart';
import 'structure_body.dart';

/// What a paper is called: "Structure, version 3", "Group entry 2".
String paperNamed(BuildContext context, GroupPart kind, Json paper) => Strings.of(context)(
  'consolidation.paper.names.${kind.name}',
  {'n': isolated(formatsOf(context).count(countOf(paper['number'])))},
);

/// What a paper says. [editable] where it is a draft this reader may change.
List<Widget> paperBody(GroupDesk desk, GroupPart kind, Json paper, {bool editable = false}) => [
  switch (kind) {
    GroupPart.structures => StructureBody(desk, paper, editable: editable),
    GroupPart.policies => PolicyFacts(paper),
    GroupPart.charts => ChartBody(desk, paper, editable: editable),
    _ => EntryBody(paper),
  },
  // Where the accounts of each company stand is read beside the accounts they stand on.
  if (kind == GroupPart.charts && Placings.has(paper))
    Aside(Placings(desk, paper, editable: editable)),
];

class PaperScreen extends StatefulWidget {
  const PaperScreen({super.key, required this.desk, required this.kind, required this.paper});

  final GroupDesk desk;
  final GroupPart kind;
  final int paper;

  @override
  State<PaperScreen> createState() => _PaperScreenState();
}

class _PaperScreenState extends State<PaperScreen> {
  final _page = GlobalKey<SectionedPageState>();

  /// What is on the page, which the acts at its foot are about.
  final _shown = ValueNotifier<Json?>(null);

  @override
  void dispose() {
    _shown.dispose();
    super.dispose();
  }

  GroupRepository get _papers => widget.desk.repository;

  String _word(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('consolidation.paper.$key', args);

  Future<Json> _ask() async {
    Json? read;
    try {
      return read = await _papers.paper(widget.kind, widget.paper);
    } finally {
      if (mounted) _shown.value = read;
    }
  }

  // ─── What came of an act ───

  Future<void> _done(Object answer) async {
    if (answer case final String words) toast(context, words);
    await _page.currentState?.refresh();
  }

  /// What was dropped stays on record, and nobody has anything left to do on its page.
  Future<void> _leave(Object answer) async {
    toast(context, '$answer');
    Navigator.of(context).pop();
  }

  // ─── The acts ───

  /// Asks for a note, and does one thing to the paper as it was read.
  FormSheet _asking(
    String act,
    Json paper, {
    required String done,
    required String note,
    required Future<Object?> Function(Json note) send,
    String? body,
    bool needsNote = false,
    bool danger = false,
  }) => FormSheet(
    title: _word('${act}Title', {'what': paperNamed(context, widget.kind, paper)}),
    body: body ?? _word('${act}Body'),
    action: _word(act),
    danger: danger,
    asks: (_) => [FormAsk.words('note', _word(note), lines: 3, required: needsNote)],
    send: (answers) async {
      await send(saidOf(answers, const ['note']));

      return _word(done);
    },
    // What was read is no longer what is there, so it has to be read before anybody decides on it.
    offer: (context, cause, _) =>
        cause.problems.any(const {'digest_mismatch', 'state_moved', 'not_pending'}.contains)
        ? Act(_word('readAgain'), onPressed: () => Navigator.of(context).pop(true))
        : null,
  );

  RecordAct _putUp(Json paper) => RecordAct.asking(
    _word('putUp'),
    () => _asking(
      'putUp',
      paper,
      note: 'noteToDecider',
      done: 'isPutUp',
      send: (note) => _papers.putUp(widget.kind, widget.paper, note),
    ),
    primary: true,
  );

  RecordAct _takeBack(Json paper) => RecordAct.asking(
    _word('takeBack'),
    () => _asking(
      'takeBack',
      paper,
      note: 'noteWhy',
      done: 'isTakenBack',
      send: (note) => _papers.takeBack(widget.kind, widget.paper, note),
    ),
  );

  RecordAct _approve(Json paper) => RecordAct.asking(
    _word('approve'),
    () => _asking(
      'approve',
      paper,
      body: _word(widget.kind == GroupPart.entries ? 'approveEntryBody' : 'approveBody', {
        'from': isolated(formatsOf(context).date('${paper['effective_from']}')),
      }),
      note: 'decisionNote',
      done: 'isApproved',
      send: (note) => _decide(paper, note, approve: true),
    ),
    primary: true,
  );

  RecordAct _refuse(Json paper) => RecordAct.asking(
    _word('refuse'),
    () => _asking(
      'refuse',
      paper,
      note: 'refusalNote',
      needsNote: true,
      danger: true,
      done: 'isRefused',
      send: (note) => _decide(paper, note, approve: false),
    ),
  );

  Future<Json> _decide(Json paper, Json note, {required bool approve}) => _papers.decide(
    widget.kind,
    widget.paper,
    approve: approve,
    seen: mapOf(paper['approval'])['digest'],
    note: note['note'] as String?,
  );

  RecordAct _drop(Json paper) => RecordAct.asking(
    _word('drop'),
    () => FormSheet(
      title: _word('dropTitle', {'what': paperNamed(context, widget.kind, paper)}),
      body: _word('dropBody'),
      action: _word('drop'),
      danger: true,
      send: (_) async {
        await _papers.drop(widget.kind, widget.paper);

        return _word('isDropped');
      },
    ),
    quiet: true,
  );

  /// The one thing the paper waits for from this reader, kept within reach of a thumb.
  List<RecordAct> _next(Json paper) {
    final may = mapOf(paper['may']);

    return [
      if (may['put_up'] == true && rowsOf(paper['still_missing']).isEmpty) _putUp(paper),
      if (may['decide'] == true) ...[_approve(paper), _refuse(paper)],
    ];
  }

  @override
  Widget build(BuildContext context) => GroupPage(
    desk: widget.desk,
    title: Strings.of(context)('consolidation.tabs.${widget.kind.name}'),
    figures: widget.kind == GroupPart.entries,
    whole: true,
    page: _page,
    bar: ValueListenableBuilder(
      valueListenable: _shown,
      builder: (context, paper, _) => switch (paper == null ? const <RecordAct>[] : _next(paper)) {
        [] => const SizedBox.shrink(),
        final acts => ReachBar(
          hasSides: true,
          child: GroupActs(acts, fill: acts.length == 1, done: _done),
        ),
      },
    ),
    regions: (context, desk) => [
      GroupRecord(load: _ask, regions: (context, paper) => _regions(desk, paper)),
    ],
  );

  List<Widget> _regions(GroupDesk desk, Json paper) {
    final strings = Strings.of(context);
    final may = mapOf(paper['may']);
    final lacks = rowsOf(paper['still_missing']);
    final status = codeOf(paper['status']);
    final others = undoneBy(context, paper);
    final changes = [
      if (may['change'] == true)
        RecordAct.asking(
          _word(
            widget.kind == GroupPart.policies || widget.kind == GroupPart.entries
                ? 'change'
                : 'changeDay',
          ),
          () => changing(strings, desk, widget.kind, paper),
        ),
      if (may['take_back'] == true) _takeBack(paper),
    ];

    return [
      GroupLead(
        name: paperNamed(context, widget.kind, paper),
        about: desk.nameIn(strings),
        // What a paper stands as is what its page is opened for, whatever it is.
        state: statusOf(strings, paper['status']),
        metric: widget.kind == GroupPart.entries ? Metric.from(paper['total']) : null,
        since: widget.kind == GroupPart.entries || paper['effective_from'] == null
            ? null
            : (_word('from'), isolated(formatsOf(context).date('${paper['effective_from']}'))),
        reading: paper['decided_by_another'] == null
            ? _word('means.$status')
            : said(strings, paper['decided_by_another']),
        under: [
          if (lacks.isNotEmpty)
            Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(_word('lacks'), style: context.type.labelLarge),
                  Reasons(desk, lacks),
                ],
              ),
            ),
          if (others.isNotEmpty)
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final (other, link) in others)
                  Act(
                    link,
                    after: Signs.onward,
                    onPressed: () => openAndReturn(
                      context,
                      PaperScreen(desk: desk, kind: widget.kind, paper: other),
                    ),
                  ),
              ],
            ),
          if (changes.isNotEmpty) GroupActs(changes, done: _done),
          if (widget.kind == GroupPart.entries &&
              desk.prepares &&
              status == 'approved' &&
              others.isEmpty)
            GroupActs(
              [RecordAct.asking(_word('reverse'), () => reversing(strings, desk, paper))],
              done: (begun) async {
                await showBegun(context, desk, widget.kind, begun as Json);
                await _page.currentState?.refresh();
              },
            ),
        ],
      ),
      ...paperBody(desk, widget.kind, paper, editable: may['change'] == true),
      Aside(_facts(paper, status)),
      if (may['drop'] == true) Aside(GroupActs([_drop(paper)], done: _leave)),
    ];
  }

  /// Who did what to it and said what, and the day of an entry.
  Widget _facts(Json paper, String status) {
    final approval = mapOrNull(paper['approval']);
    String by(Object? name, Object? at, Object? note) =>
        [byOn(context, name, at), if (note != null) isolated('$note')].join('\n');

    return Tile(
      child: Pairs([
        // The day of a structure, a policy or the accounts leads the page.
        if (widget.kind == GroupPart.entries || paper['effective_from'] == null)
          (
            _word(widget.kind == GroupPart.entries ? 'on' : 'from'),
            isolated(formatsOf(context).date('${paper['effective_from']}')),
          ),
        (_word('prepared'), by(paper['prepared_by'], paper['prepared_at'], paper['note'])),
        if (approval != null)
          (_word('asked'), by(approval['asked_by'], approval['asked_at'], approval['note'])),
        if (const {'approved', 'refused'}.contains(status))
          (
            _word(status == 'refused' ? 'refusedBy' : 'approvedBy'),
            by(paper['decided_by'], paper['decided_at'], paper['decision_note']),
          ),
      ]),
    );
  }
}
