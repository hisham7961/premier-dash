/// The rules of every place: what somebody is preparing and what it waits for, and what is on
/// record, in force or not.
///
/// A version is brought in here from a file. It is written on the page of its subject, and a rule a step
/// at a time on a page of its own.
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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'bring_pack.dart';
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile, RowsCard;
import 'jurisdiction_screen.dart' show RulesInForce;
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'report_line.dart';
import 'searched_list.dart' show bothOf;
import 'source_pieces.dart' show SourceRights;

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
      // An adviser from outside reads the law of the place of whoever engaged them.
      entity: auth.fromOutside,
      regions: (context, subject) => auth.fromOutside
          ? _forAnAdviser(context, desk, subject)
          : [
              AsyncSection<(Json, Json)>(
                rows: 6,
                panel: true,
                load: () =>
                    bothOf(desk.rules.inHand(subject.view), desk.rules.subjects(subject.view)),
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

  /// The rules in force first, and then what is on record of any place. What is still being prepared
  /// is with those who prepare it.
  List<Widget> _forAnAdviser(BuildContext context, Desk desk, LegalSubject subject) {
    final strings = Strings.of(context);
    final place = mapOrNull(subject.entity['jurisdiction']);

    return [
      if (place != null)
        RulesInForce(
          desk: desk,
          place: idOf(place['id']),
          more: LinkLine(
            isolated(nameOf(strings, place) ?? ''),
            () => openPlace(context, desk, place['id']),
          ),
        ),
      AsyncSection<Json>(
        rows: 6,
        panel: true,
        load: () => desk.rules.subjects(subject.view),
        builder: (context, answer) => _OnRecord(
          desk: desk,
          subjects: rowsOf(answer['data']),
          empty: strings('legal.law.nothingOnRecord'),
        ),
      ),
      ExplainNotes([
        strings('legal.law.howShips'),
        strings('legal.law.howApproved'),
      ], title: strings('legal.law.howTitle')),
    ];
  }
}

/// The subjects somebody wrote law for, wherever they apply.
class _OnRecord extends StatelessWidget {
  const _OnRecord({
    required this.desk,
    required this.subjects,
    required this.empty,
    this.onOpen,
    this.more,
  });

  final Desk desk;
  final List<Json> subjects;

  /// Said where there is none.
  final String empty;

  /// Opens one of them. Null where its page is not this reader's.
  final void Function(Object? subject)? onOpen;

  /// The way on from here, where there is one.
  final Widget? more;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return FirstFew(
      count: subjects.length,
      most: 14,
      builder: (context, shown, rest) => RowsCard(
        title: strings('legal.law.onRecord'),
        empty: empty,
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
                if (mapOrNull(row['version']) case final version?) versionLine(strings, version),
              ],
              onTap: onOpen == null ? null : () => onOpen!(row['id']),
            ),
        ],
        foot: [...rest, ?more],
      ),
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

  Future<void> _brought(BuildContext context, Object made) async {
    if (made is! Json) return;
    await _open(context, mapOf(made['pack'])['id'], version: mapOf(made['version'])['id']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final hand = rowsOf(inHand['data']);
    final total = (mapOf(inHand['meta'])['total'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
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
            if (desk.keepsSources)
              ActRow([
                RecordAct.asking(strings('legal.law.bringIn'), () => BringPack(desk: desk)),
              ], done: (made) => _brought(context, made)),
          ],
        ),
        _OnRecord(
          desk: desk,
          subjects: subjects,
          empty: strings(viewed ? 'legal.view.nothing' : 'legal.law.nothingOnRecord'),
          onOpen: (subject) => _open(context, subject),
          more: LinkLine(
            strings('legal.law.toPlaces'),
            () =>
                openPage<void>(context, LegalModule.jurisdictions.screen(desk.auth, desk.filters)),
          ),
        ),
        ?reportLine(context, 'legal_rules', auth: desk.auth, filters: desk.filters),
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
