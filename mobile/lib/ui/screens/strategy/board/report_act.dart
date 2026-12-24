/// What the research found in some days, as a file with its sources. It is kept where the reader's other
/// files are, and closes with their right to it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';

/// Null where the reader may not take data out of the center.
PageAct? researchReport(
  BuildContext context, {
  required AuthController auth,
  required FiltersController filters,
  required StrategySubject subject,
}) {
  final words = BoardWords(context);
  final desk = BoardDesk(auth: auth, filters: filters, subject: subject);
  if (!desk.can('strategy.export') || !desk.can('reports.export')) return null;
  String word(String key) => words('report.$key');

  return asksAbout(
    word('title'),
    body: word('note'),
    action: word('make'),
    said: word('made'),
    held: const {'format': 'xlsx'},
    asks: (_) => [
      FormAsk.day('from', word('from'), required: true),
      FormAsk.day('to', word('to'), required: true),
      FormAsk.choice('format', word('format'), [
        for (final one in const ['xlsx', 'csv', 'pdf']) (one, word(one), null),
      ], required: true),
    ],
    send: (sent) async {
      final made = await desk.repository.report(sent);
      final token = Uri.parse('${made['download_url']}').pathSegments.lastOrNull;
      if (context.mounted) {
        await shareDownload(
          context,
          auth,
          '/exports/download/$token',
          'research-${sent['from']}-${sent['to']}.${sent['format']}',
        );
      }

      return made;
    },
    then: (page, made) {
      if (made['some_are_withheld'] == true) sayDone(page, word('withheld'));
    },
  );
}
