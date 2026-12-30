/// The texts one rule rests on, with what may be done about them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'choosing.dart' show AskSheet;
import 'common_asks.dart' show Asking;
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'source_screen.dart';

class RuleTexts extends StatelessWidget {
  const RuleTexts({super.key, required this.desk, required this.sheet, required this.mayWrite});

  final Desk desk;
  final Json sheet;
  final bool mayWrite;

  /// A text is named for what the rule says. The page of the rule offers it too, where that is its next step.
  RecordAct cite(BuildContext context, {bool primary = false}) =>
      RecordAct.asking(Strings.of(context)('legal.law.cite'), () {
        final strings = Strings.of(context);
        final asking = Asking(context, desk.auth);

        return AskSheet(
          title: strings('legal.law.cite'),
          action: strings('legal.law.cite'),
          asks: (_) => [
            asking.acceptedText('legal_source_version_id', required: true),
            FormAsk.words(
              'article_note',
              strings('legal.law.passage'),
              hint: strings('legal.law.passageHint'),
            ),
          ],
          send: (body) => desk.rules.actOnRule(sheet, 'citations', body).then((_) => true),
        );
      }, primary: primary);

  RecordAct _uncite(Strings strings, Json source) => RecordAct.asking(
    strings('legal.place.remove'),
    () => FormSheet(
      title: strings('legal.law.unciteOf', {'name': named(nameOf(strings, source))}),
      action: strings('legal.place.remove'),
      danger: true,
      send: (_) => desk.rules.uncite(sheet, idOf(source['version_id'])).then((_) => true),
    ),
    quiet: true,
  );

  /// Whether somebody held a text beside the original. One nobody has cannot carry a rule into force.
  String? _checked(BuildContext context, Strings strings, Json source) =>
      source['verification_state'] != 'human_verified' || source['compared_on'] == null
      ? saidOf(strings, source['verification'])
      : strings(
          source['compared_with'] == null
              ? 'legal.source.comparedThenItself'
              : 'legal.source.comparedThen',
          {
            'what': named(source['compared_with']),
            'date': isolated(formatsOf(context).date(source['compared_on'] as String?)),
          },
        );

  /// The words a model said it took the rule from, where they stand in [source].
  Json? _taken(Json source) => switch (mapOrNull(sheet['stands_on'])) {
    final stands? when stands['source_version_id'] == source['version_id'] => stands,
    _ => null,
  };

  /// The texts it rests on: the passage, whether somebody held it beside the original, and when it was last read there.
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sources = rowsOf(mapOf(sheet['trust'])['sources']);
    final invented = mapOf(sheet['pack'])['test_only'] == true;

    return RowPanel(
      title: strings('legal.law.whereItSays'),
      foot: mayWrite ? ActRow([cite(context)]) : null,
      children: [
        if (sources.isEmpty)
          Blank(
            room: Room.row,
            title: strings('legal.law.${invented ? 'inventedCitesNothing' : 'citesNothing'}'),
          ),
        for (final source in sources) ...[
          _source(context, strings, source),
          if (mayWrite) ActRow([_uncite(strings, source)]),
        ],
      ],
    );
  }

  Widget _source(BuildContext context, Strings strings, Json source) {
    final taken = _taken(source);
    final change = source['undecided_change_id'];

    return EntryRow(
      name: isolated(nameOf(strings, source) ?? ''),
      about: together(strings, [
        if (source['article'] != null) named(source['article']),
        named(source['version_label']),
      ]).ifAny,
      state: source['is_stale'] == true
          ? NewsMark(saidOf(strings, source['health']) ?? '', news: News.watch)
          : change != null
          ? NewsMark(strings('legal.law.textChanged'), news: News.watch)
          : null,
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          ProseText(
            [
              ?_checked(context, strings, source),
              source['last_read_at'] == null
                  ? strings('legal.law.neverRead')
                  : strings('legal.place.readOn', {
                      'date': isolated(formatsOf(context).date(source['last_read_at'] as String?)),
                    }),
              if (source['is_stale'] == true && change != null) strings('legal.law.textChanged'),
              if (taken != null) ...[
                ?toCompare(strings, taken),
                ...daysToSettle(strings, taken),
                strings('legal.drafting.took'),
              ],
            ].join('\n'),
            style: context.type.bodySmall,
          ),
          if (taken != null) QuoteText('${taken['passage']}'),
        ],
      ),
      goesOn: true,
      onTap: change == null
          ? desk.intoRecord(
              'legal.source',
              source['id'],
              () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
            )
          : desk.intoRecord(
              'legal.change',
              change,
              () => openPage<void>(context, ChangeScreen(desk: desk, id: idOf(change))),
            ),
    );
  }
}
