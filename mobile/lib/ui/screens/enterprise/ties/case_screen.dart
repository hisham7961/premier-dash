/// One case: its two sides against each other with the difference leading, what can be done about it gripping in, and
/// under that what was kept back, what is tied to it, what it could be and what happened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../ui/widgets/primitives.dart';
import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'case_parts.dart';
import 'money_parts.dart';

class CaseScreen extends StatelessWidget {
  const CaseScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.case',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 6,
          panel: true,
          load: () => money.one(id),
          builder: (context, told) => _Case(
            told,
            acts: MoneyActs(Strings.of(context), money),
            opens: (side) =>
                enterpriseLink(context, wayOf(side, entity), auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Case extends StatelessWidget {
  const _Case(this.one, {required this.acts, required this.opens});

  final Json one;
  final MoneyActs acts;
  final VoidCallback? Function(Json side) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final request = mapOrNull(one['request']);
    final side = mapOrNull(one['side']);
    final may = mapOf(one['may'])['decide'] == true && request == null;
    final ties = rowsOf(one['ties']);
    // The first tie that is only asked is answered beside the two sides; the others stand in the list.
    final asked = side == null || one['closes'] == null || request != null
        ? null
        : ties
              .where(
                (tie) =>
                    mapOf(tie['state'])['key'] == 'proposed' &&
                    mapOf(tie['from'])['hidden'] != true &&
                    mapOf(tie['to'])['hidden'] != true,
              )
              .firstOrNull;
    final standing = [
      for (final tie in ties)
        if (!identical(tie, asked)) tie,
    ];
    final choices = [
      if (may && side != null)
        for (final choice in rowsOf(one['choices']))
          if (asked == null || !isSameRecord(otherOf(asked, side), choice)) choice,
    ];
    final steps = rowsOf(one['steps']);
    Widget decision(Cuts? grip) =>
        CaseDecision(one, acts: acts, may: may, asked: asked, opens: opens, grip: grip);

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _gap(context, grip), below: decision)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_gap(context, null), decision(null)],
        ),
      if (rowsOf(one['way']).isNotEmpty) KeptBack(one),
      if (standing.isNotEmpty)
        RowPanel(
          title: t('tiedTo'),
          foot: one['more_ties'] == true ? Text(t('moreTies')) : null,
          children: [
            FirstRows([
              for (final tie in standing)
                TieTile(tie, about: side, opens: opens, acts: may ? acts : null),
            ]),
          ],
        ),
      if (choices.isNotEmpty)
        RowPanel(
          title: t('couldBe'),
          about: t('couldBeNote'),
          children: [
            FirstRows([
              // What to do with one of them is in sight at the first, unless a question stands above already.
              for (final (at, choice) in choices.indexed)
                SideTile(
                  choice,
                  onTap: opens(choice),
                  acts: [acts.tie(side!, choice)],
                  isOpen: at == 0 && asked == null,
                ),
            ]),
          ],
        ),
      RowPanel(
        children: [
          FoldRow(
            name: t('stepsTitle'),
            about: steps.isEmpty
                ? null
                : strings.plural('enterprise.ties.stepsOf', steps.length, {
                    'day': isolated(formatsOf(context).date('${steps.first['at']}')),
                  }),
            isAboutKept: false,
            within: (context) => CaseSteps(steps),
          ),
        ],
      ),
    ]);
  }

  /// How much does not agree, on which side it is missing, and what rests on it. The record it is about leads to its way.
  Widget _gap(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final formats = formatsOf(context);
    final about = mapOf(one['about']);
    final side = mapOrNull(one['side']);
    final way = side == null ? null : opens(side);
    final difference = Metric.from(one['difference']);
    final version = one['tolerance_version'];
    // Its own amount, where that is not the one a side says already.
    final own = side?['amount'] == null ? null : amountSaid(strings, side!['amount']);
    final isSaid =
        own == null ||
        [
          one['expected'],
          one['observed'],
        ].any((amount) => amount != null && amountSaid(strings, amount) == own);

    return Tile(
      title: caseName(context, about),
      about: together(strings, [
        titleIn(strings, one['kind']),
        if (side != null) ...heldBackOf(strings, side).map(amidLine),
        placeAndDay(context, about['key'] == null ? {'place': about['place']} : about),
      ]),
      rank: Rank.lead,
      grip: grip,
      openSays: t('pages.way'),
      onOpen: way == null ? null : (_) => way(),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(t('difference'), style: context.type.bodySmall),
                    if (one['closes'] != null || one['request'] != null)
                      ?caseMark(strings, one['state']),
                  ],
                ),
                Figure(difference, size: FigureSize.lead),
                // How much may pass belongs to how much it is.
                Text(
                  together(strings, [
                    titleIn(strings, one['reason']),
                    amidLine(
                      '${t(version == null ? 'tolerated' : 'toleratedBy', {'version': version})} ${amountSaid(strings, one['tolerance'])}',
                    ),
                  ]),
                ),
              ],
            ),
            BothSides(one),
            if (rowsOf(one['parts']) case final parts when parts.isNotEmpty)
              Column(
                spacing: Space.one,
                children: [
                  for (final part in parts)
                    Row(
                      children: [
                        Expanded(child: Text(titleIn(strings, part))),
                        Figure(Metric.from(part['amount'])),
                      ],
                    ),
                ],
              ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if (rowsOf(one['rests']) case final rests when rests.isNotEmpty)
                  Text([for (final rest in rests) saidBy(strings, rest) ?? ''].join(' ')),
                if (side != null && rowsOf(one['ties']).isEmpty) Text(t('nothingTied')),
                if (!isSaid)
                  Text('${sideName(strings, side!)}: $own', style: context.type.bodySmall),
                AboveGrip(
                  grip,
                  child: Text(
                    [
                      strings.plural('enterprise.ties.openSince', idOf(one['days'])),
                      if (one['due_on'] != null)
                        t('dueOn', {'day': isolated(formats.dayInList('${one['due_on']}'))}),
                    ].join(' '),
                    style: context.type.bodySmall,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
