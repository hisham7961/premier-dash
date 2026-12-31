/// Everything that was written in a company's record, the latest first: what each particular says now
/// and what it said before, who wrote it down, why, and the paper it was read from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_day_screen.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_screen.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows;

/// Where a change leads: the decision it came of, and the company as it stood until then.
List<RecordAct> waysFrom(
  BuildContext context,
  CompanyDesk desk,
  Json change, {
  required Future<void> Function() onWritten,
}) {
  final strings = Strings.of(context);
  final act = change['caused_by_act_id'];
  final on = change['effective_on'];
  final until = !desk.auth.fromOutside && on is String && on.compareTo(todayHere()) <= 0
      ? dayBefore(on)
      : null;

  Future<Object?> open(Widget page) async {
    await openPage<void>(context, page);

    return null;
  }

  return [
    if (act != null && desk.auth.opensPage('legal.decision'))
      RecordAct(
        strings('legal.changes.decision'),
        () => open(DecisionScreen(desk: desk, id: idOf(act), onWritten: onWritten)),
        quiet: true,
      ),
    if (until != null)
      RecordAct(
        strings('legal.changes.dayBefore', {'on': dayIn(strings, until)}),
        () => open(CompanyDayScreen(desk: desk, day: until)),
        quiet: true,
      ),
  ];
}

class ChangesPanel extends StatefulWidget {
  const ChangesPanel(this.desk, {super.key, required this.onWritten});

  final CompanyDesk desk;

  /// Asks the page around it again, once a decision opened from here was taken further.
  final Future<void> Function() onWritten;

  @override
  State<ChangesPanel> createState() => _ChangesPanelState();
}

class _ChangesPanelState extends State<ChangesPanel> {
  /// The part of the record it is narrowed to, or nothing for all of it.
  String _subject = '';

  Future<Json> _ask(int page) => widget.desk.record.changes(subject: _subject, page: page);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return AsyncSection<Json>(
      key: ValueKey(_subject),
      load: () => _ask(1),
      builder: (context, answer) {
        final parts = rowsOf(mapOf(answer['meta'])['subjects']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ProseText(
              strings('legal.changes.body'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
            if (parts.length > 1)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  ChoiceMenu<String>(
                    label: strings('legal.changes.part'),
                    value: _subject,
                    choices: [
                      ('', strings('legal.changes.every')),
                      for (final part in parts)
                        (
                          '${part['key']}',
                          isolated(
                            '${nameOf(strings, part)} (${formats.count(part['count'] as num)})',
                          ),
                        ),
                    ],
                    onChanged: (part) => setState(() => _subject = part ?? ''),
                  ),
                ],
              ),
            PagedRows(
              first: answer,
              page: _ask,
              row: (row) => RecordFold(
                changeRow(strings, row),
                acts: waysFrom(context, widget.desk, row, onWritten: widget.onWritten),
              ),
              empty: ProseText(
                strings('legal.changes.none'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ),
          ],
        );
      },
    );
  }
}
