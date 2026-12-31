/// The risks a question found, the gravest first, each severity named once over those that have it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'each_company.dart';
import 'paper_pieces.dart' show Desk;
import 'risk_words.dart';
import 'searched_list.dart';

/// The first few, and all of them on request; those of several companies come a page at a time.
class RiskRows extends StatefulWidget {
  const RiskRows(
    this.answer, {
    super.key,
    required this.desk,
    required this.narrowed,
    required this.page,
    required this.onOpen,
    required this.onAll,
  });

  final Json answer;
  final Desk desk;
  final bool narrowed;
  final Future<Json> Function(int page) page;

  /// Leads to those the list hides as it opens.
  final VoidCallback onAll;
  final ValueChanged<Json> onOpen;

  @override
  State<RiskRows> createState() => _RiskRowsState();
}

class _RiskRowsState extends State<RiskRows> {
  static const _few = 8;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(widget.answer['data']);

    if (hiddenIn(widget.answer) > 0) {
      return HiddenByOpening(
        hiddenIn(widget.answer),
        opensWith: strings('legal.risk.show.open'),
        onAll: widget.onAll,
      );
    }

    if (rows.isEmpty) {
      return Blank(
        room: Room.row,
        title: strings(
          widget.narrowed
              ? 'legal.risk.noneMatch'
              : widget.desk.fromOutside
              ? 'legal.portal.assigned.none'
              : 'legal.risk.noneRecorded',
        ),
      );
    }

    final shown = _all ? rows : rows.take(_few).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mapOf(widget.answer['meta'])['may_read_parties'] == false)
          SmallWords([strings('legal.risk.partiesWithheld')]),
        if (widget.desk.every)
          PagedRows(
            first: widget.answer,
            page: widget.page,
            line: (_) => const SizedBox.shrink(),
            row: (risk) => _row(risk, saysSeverity: true),
          )
        else
          for (final (at, risk) in shown.indexed) ...[
            if (at == 0 || shown[at - 1]['severity'] != risk['severity'])
              if (risk['severity'] case final severity?)
                _Severity('$severity', rows.where((one) => one['severity'] == severity).length),
            _row(risk),
          ],
        if (!widget.desk.every && !_all && rows.length > _few)
          LeadsOn.more(
            strings('legal.risk.showAll', {'n': formatsOf(context).count(rows.length)}),
            () => setState(() => _all = true),
          ),
        if (rows.any(_isUsual))
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: SmallWords([strings('legal.risk.usual')]),
          ),
      ],
    );
  }

  /// Nothing is said of it but what is said of most of them, once under the list.
  bool _isUsual(Json risk) =>
      risk['responsible'] == null ||
      risk['remediation_state'] == 'open' ||
      risk['determination'] == 'possible';

  Widget _row(Json risk, {bool saysSeverity = false}) {
    final strings = Strings.of(context);
    final amount = penaltyOf(risk);

    return EntryRow(
      name: riskTitle(strings, risk),
      about: [
        ?widget.desk.whose(strings, risk),
        together(strings, [
          if (saysSeverity && risk['severity'] != null)
            strings('legal.risk.severity.${risk['severity']}'),
          if (risk['is_proposal'] == true)
            strings('legal.risk.proposed')
          else if (risk['determination'] case final standing? when standing != 'possible')
            strings('legal.risk.determination.$standing'),
          if (risk['remediation_state'] != 'open')
            strings('legal.risk.remediation.${risk['remediation_state']}'),
          if (risk['responsible'] case final name?) named(name),
        ]),
        whereAndWhen(strings, risk),
        if (risk['is_overdue'] != true) ?deadlineWords(strings, risk),
      ].nonNulls.where((line) => line.isNotEmpty).join('\n'),
      state: risk['is_overdue'] == true
          ? NewsMark(
              deadlineWords(strings, risk) ?? strings('legal.risk.passed'),
              news: News.critical,
            )
          : null,
      figure: amount == null
          ? risk['exposure_withheld'] == true
                ? null
                : Text(strings('legal.risk.noAmount'), style: context.type.bodySmall)
          : Figure(amount),
      under: amount == null ? null : basisWords(strings, risk),
      onTap: () => widget.onOpen(risk),
    );
  }
}

/// How grave those under it are, in a word beside its mark, and how many there are.
class _Severity extends StatelessWidget {
  const _Severity(this.severity, this.count);

  final String severity;
  final int count;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: Space.three),
    child: Semantics(
      header: true,
      child: Row(
        spacing: Space.two,
        children: [
          SizedBox.square(
            dimension: 10,
            child: DecoratedBox(
              decoration: bead(context, switch (severity) {
                'critical' => context.hues.coral.hue,
                'high' => context.hues.amber.hue,
                'medium' => context.hues.sky.hue,
                _ => context.hues.mute.hue,
              }),
            ),
          ),
          Text(
            Strings.of(context)('legal.risk.severity.$severity'),
            style: context.type.titleSmall,
          ),
          Text(formatsOf(context).count(count), style: context.type.bodySmall),
        ],
      ),
    ),
  );
}
