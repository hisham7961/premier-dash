/// The rules of every place: what somebody is preparing and what it waits for, and what is on
/// record, in force or not.
///
/// They are read here and written at a computer: a rule is built out of conditions, texts and cases
/// that have to be seen side by side, and no telephone has the room.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile, RowsCard;
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;

class RulesScreen extends StatelessWidget {
  const RulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.rules,
      title: Strings.of(context)('legal.law.title'),
      auth: auth,
      filters: filters,
      follows: const {ViewPart.place},
      regions: (context, subject) => [
        AsyncSection<(Json, Json)>(
          rows: 6,
          panel: true,
          load: () => bothOf(desk.rules.inHand(subject.view), desk.rules.subjects(subject.view)),
          builder: (context, answers) => _Rules(
            desk: desk,
            inHand: answers.$1,
            subjects: rowsOf(answers.$2['data']),
            viewed: subject.viewed,
          ),
        ),
      ],
    );
  }
}

class _Rules extends StatelessWidget {
  const _Rules({
    required this.desk,
    required this.inHand,
    required this.subjects,
    required this.viewed,
  });

  final Desk desk;
  final Json inHand;
  final List<Json> subjects;

  /// Only one place's rules are asked for.
  final bool viewed;

  Future<void> _open(BuildContext context, Object? subject, {Object? version}) async {
    await openSubject(context, desk, subject, version: version);
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final hand = rowsOf(inHand['data']);
    final total = (mapOf(inHand['meta'])['total'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: strings('legal.law.inHand'),
          metric: counted(total),
          kind: MetricKind.count,
          scope: [ProseText(strings('legal.law.inHandMeans'), style: small)],
        ),
        RowsCard(
          title: strings('legal.law.whatWaits'),
          empty: strings(viewed ? 'legal.view.nothing' : 'legal.law.nothingInHand'),
          rows: [for (final row in hand) _waits(context, strings, row)],
          foot: [
            if (total > hand.length)
              ProseText(strings.plural('legal.law.moreInHand', total - hand.length), style: small),
            ProseText(strings('legal.law.atADesk'), style: small),
          ],
        ),
        FirstFew(
          count: subjects.length,
          most: 14,
          builder: (context, shown, more) => RowsCard(
            title: strings('legal.law.onRecord'),
            empty: strings(viewed ? 'legal.view.nothing' : 'legal.law.nothingOnRecord'),
            rows: [
              for (final row in subjects.take(shown))
                RowTile(
                  title: isolated(titleIn(strings, row) ?? ''),
                  chips: [
                    StatusChip(
                      saidOf(strings, row['standing']) ?? '',
                      tone: standingTone(context, mapOf(row['standing'])['code']),
                    ),
                    if (row['test_only'] == true) StatusChip(strings('legal.law.invented')),
                  ],
                  lines: [
                    nameOf(strings, row['jurisdiction']),
                    if (mapOrNull(row['version']) case final version?)
                      versionLine(strings, version),
                  ],
                  onTap: () => _open(context, row['id']),
                ),
            ],
            foot: [
              ...more,
              LinkLine(
                strings('legal.law.toPlaces'),
                () => openPage<void>(
                  context,
                  LegalModule.jurisdictions.screen(desk.auth, desk.filters),
                ),
              ),
            ],
          ),
        ),
        ExplainNotes([
          strings('legal.law.howShips'),
          strings('legal.law.howApproved'),
          strings('legal.law.howModel'),
        ], title: strings('legal.law.howTitle')),
      ],
    );
  }

  /// One version being prepared: how many of its rules are ready, and what the rest wait for.
  Widget _waits(BuildContext context, Strings strings, Json row) {
    final (pack, version) = (mapOf(row['pack']), mapOf(row['version']));
    final waiting = rowsOf(row['waiting']);
    final byModel = (row['proposed_by_a_model'] as num?)?.toInt() ?? 0;
    final rules = (row['rules'] as num?)?.toInt() ?? 0;
    String count(Object? number) => formatsOf(context).count((number as num?)?.toInt() ?? 0);

    return RowTile(
      title: isolated(titleIn(strings, pack) ?? ''),
      chips: [
        StatusChip(
          saidOf(strings, version['worded']) ?? '',
          tone: standingTone(context, version['status']),
        ),
        if (pack['test_only'] == true) StatusChip(strings('legal.law.invented')),
      ],
      lines: [
        together(strings, [nameOf(strings, row['place']), named(version['version_label'])]),
        '${strings('legal.law.ready')}: ${rules == 0 ? strings('legal.place.noRules') : strings('legal.source.comparedOf', {'n': count(row['rules_done']), 'total': count(rules)})}',
        if (byModel > 0) strings.plural('legal.place.byModel', byModel),
        for (final one in waiting)
          strings('legal.law.waitsTimes', {
            'what': saidOf(strings, one),
            'rules': strings.plural('legal.law.rules', (one['count'] as num?)?.toInt() ?? 0),
          }),
        if (waiting.isEmpty) saidOf(strings, row['next']),
      ],
      onTap: () => _open(context, pack['id'], version: version['id']),
    );
  }
}
