/// The cases a question found, by the day each has to be answered, and how far each has come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart' show caseKind, caseName, caseStages, heardBy, sideOf;
import 'each_company.dart';
import 'paper_pieces.dart' show Desk;
import 'searched_list.dart';

/// How far a case has come among the stages one can have: whole up to where it stands, and whole from end to end once it
/// is over. A case does not go back to an earlier stage. The stage itself is always said beside it.
class StageOfCase extends StatelessWidget {
  const StageOfCase(this.one, {super.key, this.high = 8});

  final Json one;
  final double high;

  @override
  Widget build(BuildContext context) {
    final open = caseStages.takeWhile((stage) => stage != 'decided').toList();
    final at = one['is_closed'] == true ? open.length + 1 : open.indexOf('${one['stage']}');

    return InHue(
      (hues) => hues.sky,
      child: WayMarks([
        for (var step = 0; step <= open.length; step++)
          step < at
              ? 'done'
              : step == at
              ? 'now'
              : 'open',
      ], high: high),
    );
  }
}

/// One case: its name, what it is and against whom, where it is heard and who has it, how far it has come, and its day.
class CaseFileRow extends StatelessWidget {
  const CaseFileRow(
    this.one, {
    super.key,
    required this.desk,
    required this.onOpen,
    this.isDaySaid = false,
  });

  final Json one;
  final Desk desk;
  final ValueChanged<Json> onOpen;

  /// Its day stands over it already.
  final bool isDaySaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final isOver = one['is_closed'] == true;
    final day = one[isOver ? 'decision_on' : 'action_deadline'];
    final hearing = isOver ? null : one['hearing_on'];

    return EntryRow(
      name: caseName(strings, one),
      about: [
        ?desk.whose(strings, one),
        together(strings, [caseKind(strings, one), amidLine(sideOf(strings, one))]),
        together(strings, [
          heardBy(strings, one),
          if (one['responsible'] case final name?) named(name),
        ]),
        if (hearing != null)
          strings('legal.case.hearingOn', {'date': isolated(formats.date('$hearing'))}),
      ].join('\n'),
      figure: isDaySaid
          ? null
          : day != null
          ? Text(isolated(formats.date('$day')), style: context.type.titleSmall)
          : isOver
          ? null
          : Text(strings('legal.case.noDeadline'), style: context.type.bodySmall),
      under: one['is_overdue'] == true && !isDaySaid ? strings('legal.risk.passed') : null,
      beneath: Row(
        spacing: Space.three,
        children: [
          Text(
            strings(
              one['is_proposal'] == true
                  ? 'legal.risk.proposed'
                  : 'legal.risk.caseStage.${one['stage']}',
            ),
            style: context.type.labelMedium,
          ),
          Expanded(child: StageOfCase(one)),
        ],
      ),
      goesOn: true,
      onTap: () => onOpen(one),
    );
  }
}

/// The first few, and all of them on request; those of several companies come a page at a time.
class CaseRows extends StatefulWidget {
  const CaseRows(
    this.answer, {
    super.key,
    required this.desk,
    required this.narrowed,
    required this.page,
    required this.onOpen,
    required this.onAll,
    this.above = const {},
  });

  final Json answer;
  final Desk desk;
  final bool narrowed;

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;
  final ValueChanged<Json> onOpen;

  /// Leads to those the list hides as it opens.
  final VoidCallback onAll;

  /// Those that stand whole over the list, and are not said again in it.
  final Set<Object?> above;

  @override
  State<CaseRows> createState() => _CaseRowsState();
}

class _CaseRowsState extends State<CaseRows> {
  static const _few = 8;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final found = rowsOf(widget.answer['data']);

    if (hiddenIn(widget.answer) > 0) {
      return HiddenByOpening(
        hiddenIn(widget.answer),
        opensWith: strings('legal.risk.show.open'),
        onAll: widget.onAll,
      );
    }

    if (found.isEmpty) {
      return Blank(
        room: Room.row,
        title: strings(
          widget.narrowed
              ? 'legal.case.noneMatch'
              : widget.desk.fromOutside
              ? 'legal.portal.assigned.none'
              : 'legal.case.noneRecorded',
        ),
      );
    }

    final rows = found.where((one) => !widget.above.contains(one['id'])).toList();
    final shown = _all ? rows : rows.take(_few).toList();
    Widget row(Json one) => CaseFileRow(one, desk: widget.desk, onOpen: widget.onOpen);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.desk.every)
          PagedRows(
            first: widget.answer,
            page: widget.page,
            line: (_) => const SizedBox.shrink(),
            row: (one) => widget.above.contains(one['id']) ? const SizedBox.shrink() : row(one),
          )
        else
          for (final one in shown) row(one),
        if (!widget.desk.every && shown.length < rows.length)
          LeadsOn.more(
            strings('legal.risk.showAll', {'n': formatsOf(context).count(rows.length)}),
            () => setState(() => _all = true),
          ),
        const SizedBox(height: Space.two),
        SmallWords([
          if (rows.length < found.length) strings('legal.case.lateAbove'),
          if (found.any((one) => one['responsible'] == null)) strings('legal.case.usual'),
          if (mapOf(widget.answer['meta'])['may_read_parties'] == false)
            strings('legal.risk.partiesWithheld'),
        ]),
      ],
    );
  }
}
