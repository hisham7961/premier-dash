import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/budget_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import 'spend_words.dart';

/// Research goes on, with one press.
PageAct goOnAct(String label, Future<void> Function() send) => PageAct(label, (context) async {
  final done = told(context, 'still.goesOn');
  await send();

  return done;
});

/// What should stand still, and why.
PageAct pauseAct(
  String label, {
  required String title,
  required Future<void> Function(String what, String because) send,
}) => PageAct.asking(label, (context) async {
  final done = await showSheet<bool>(
    context,
    FormSheet(
      title: title,
      body: told(context, 'still.pauseBody'),
      action: told(context, 'still.pause'),
      held: const {'what': 'research'},
      asks: (_) => [
        FormAsk.choice('what', told(context, 'still.what'), [
          for (final what in const ['research', 'reading'])
            (what, told(context, 'still.whats.$what'), null),
        ], required: true),
        FormAsk.words('because', told(context, 'still.because'), required: true, lines: 3),
      ],
      send: (answers) async {
        await send('${answers['what']}', '${answers['because']}'.trim());

        return true;
      },
    ),
  );
  if (done == true && context.mounted) await settledOn(context, told(context, 'still.paused'));
});

/// Whose research stands still, since when and why, and the press that lets it go on.
class PausesPart extends StatelessWidget {
  const PausesPart(this.pauses, {super.key, required this.repository, required this.mayManage});

  /// `{everywhere, company, used_up}`.
  final Json pauses;
  final BudgetRepository repository;
  final bool mayManage;

  @override
  Widget build(BuildContext context) {
    final usedUp = rowsOf(pauses['used_up']);
    final (everywhere, company) = (pauses['everywhere'], pauses['company']);
    // What is paused for every company is ended by whoever minds all of them, further down.
    final mayEnd = company != null || usedUp.isNotEmpty;
    final pause = pauseAct(
      told(context, 'still.pause'),
      title: told(context, 'still.pauseTitle'),
      send: (what, because) => repository.pause(what, because: because),
    );
    final parts = [
      if (everywhere != null) _held(context, mapOf(everywhere), 'everywhere'),
      if (company != null) _held(context, mapOf(company), 'company'),
      for (final one in usedUp)
        NoteBox(
          title: told(context, one['cause'] == 'asks' ? 'still.asks' : 'still.usedUp', {
            'work': isolated(nameHere(context, one['work'])),
          }),
          lines: [if (one['watchlist'] != null) isolated(nameHere(context, one['watchlist']))],
        ),
      if (mayManage)
        ActBar(
          firm: mayEnd,
          first: mayEnd
              ? goOnAct(told(context, 'still.goOn'), () => repository.pause(null))
              : pause,
          others: [if (mayEnd && company == null) pause],
        ),
    ];

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 10, children: parts);
  }

  Widget _held(BuildContext context, Json one, String whose) => NoteBox(
    title: told(context, 'still.$whose${one['what'] == 'reading' ? 'Reading' : ''}'),
    lines: [
      if ((one['since'], one['by']) case (final String since, final String by))
        told(context, 'still.since', {
          'date': formatsOf(context).date(since),
          'name': isolated(by),
        }),
      if (one['because'] case final String because) isolated(because),
      told(context, 'still.internal'),
    ],
  );
}
