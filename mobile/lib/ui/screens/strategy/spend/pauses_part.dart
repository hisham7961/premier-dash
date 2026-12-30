import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/budget_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../office/brief_points.dart' show LargeSentence;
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
  const PausesPart(
    this.pauses, {
    super.key,
    required this.repository,
    required this.mayManage,
    this.grip,
  });

  /// `{everywhere, company, used_up}`.
  final Json pauses;
  final BudgetRepository repository;
  final bool mayManage;
  final Cuts? grip;

  static bool isAny(Json pauses) =>
      pauses['everywhere'] != null ||
      pauses['company'] != null ||
      rowsOf(pauses['used_up']).isNotEmpty;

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
    final reasons = [
      for (final (one, whose) in [(everywhere, 'everywhere'), (company, 'company')])
        if (one != null) (_says(context, mapOf(one), whose), _why(context, mapOf(one))),
      for (final one in usedUp)
        (
          told(context, one['cause'] == 'asks' ? 'still.asks' : 'still.usedUp', {
            'work': isolated(nameHere(context, one['work'])),
          }),
          [if (one['watchlist'] != null) isolated(nameHere(context, one['watchlist']))],
        ),
    ];

    return Tile(
      rank: mayManage && mayEnd ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(told(context, 'beside.paused'), style: context.type.titleMedium),
            ),
            for (final (says, why) in reasons)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  LargeSentence(says, style: context.type.titleLarge),
                  for (final line in why) ProseText(line),
                ],
              ),
            if (mayManage)
              ActBar(
                firm: mayEnd,
                first: mayEnd
                    ? goOnAct(told(context, 'still.goOn'), () => repository.pause(null))
                    : pause,
                others: [if (mayEnd && company == null) pause],
              ),
          ],
        ),
      ),
    );
  }

  String _says(BuildContext context, Json one, String whose) =>
      told(context, 'still.$whose${one['what'] == 'reading' ? 'Reading' : ''}');

  List<String> _why(BuildContext context, Json one) => [
    if ((one['since'], one['by']) case (final String since, final String by))
      told(context, 'still.since', {'date': formatsOf(context).date(since), 'name': isolated(by)}),
    if (one['because'] case final String because) isolated(because),
    told(context, 'still.internal'),
  ];
}
