/// From an order to its money and back: what reaches the company over every station of the way, what is asked or does not
/// agree on it, one sale by its words, and why each record belongs to the next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'case_parts.dart' show AskedTie, FirstRows;
import 'money_parts.dart';
import 'way_parts.dart';

class WayScreen extends StatelessWidget {
  const WayScreen({
    super.key,
    required this.kind,
    required this.origin,
    required this.number,
    required this.auth,
    required this.filters,
  });

  final String kind;
  final String origin;

  /// The key of the record where it stands.
  final String number;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.money.way',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      VoidCallback? opens(String? address) =>
          enterpriseLink(context, address, auth: auth, filters: filters);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$kind$origin$number'),
          rows: 6,
          panel: true,
          load: () => money.way(kind, origin, number),
          builder: (context, told) => _Way(
            told,
            acts: MoneyActs(Strings.of(context), money),
            side: (side) => opens(wayOf(side, entity)),
            one: (one) => opens('/enterprise/cases/${one['id']}?entity=$entity'),
          ),
        ),
      ];
    },
  );
}

class _Way extends StatelessWidget {
  const _Way(this.way, {required this.acts, required this.side, required this.one});

  final Json way;
  final MoneyActs acts;
  final OpensSide side;
  final VoidCallback? Function(Json one) one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final start = mapOf(way['start']);
    final sale = mapOrNull(way['sale']);
    final cases = rowsOf(way['cases']);
    final ties = rowsOf(way['ties']);
    final may = mapOf(way['may'])['decide'] == true;
    bool isHidden(Json tie, String side) => mapOf(tie[side])['hidden'] == true;
    // The first tie that is only asked is answered beside the way; the others stand in the list.
    final asked = askedFirst(way);
    final standing = [
      for (final tie in ties)
        if (asked == null || tie['id'] != asked['id']) tie,
    ];
    // By what all of them are tied is said once.
    final how = {for (final tie in standing) mapOf(tie['how'])['key']};
    final usual = standing.length > 1 && how.length == 1 ? how.single : null;
    final (Widget Function(Cuts? grip)? next, bool isCase) = asked != null
        ? (
            (grip) => _question(
              context,
              asked,
              grip,
              mayAnswer: may && !isHidden(asked, 'from') && !isHidden(asked, 'to'),
            ),
            false,
          )
        : cases.isNotEmpty
        ? ((grip) => WayDisagrees(cases, opens: one, grip: grip), true)
        : (null, false);

    return Sides.led([
      if (next == null)
        _lead(context, null)
      else if (Gripping.isFor(context))
        Gripping(above: (grip) => _lead(context, grip), below: next)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_lead(context, null), next(null)],
        ),
      if (cases.isNotEmpty && !isCase) WayDisagrees(cases, opens: one),
      if (sale != null)
        Tile(
          title: t('oneSale'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              SaleWords(rowsOf(sale['words'])),
              ProseText(
                [
                  t('oneSaleNote'),
                  if (sale['same'] case final int same when same > 0)
                    strings.plural('enterprise.ties.sameSale', same),
                ].join('\n'),
              ),
            ],
          ),
        ),
      if (standing.isNotEmpty || ties.isEmpty)
        RowPanel(
          title: t('whyTied'),
          about: usual == null ? null : titleIn(strings, standing.first['how']),
          foot: ties.isEmpty ? Text(t('nothingTied')) : null,
          children: [
            if (standing.isNotEmpty)
              FirstRows([
                for (final tie in standing)
                  TieTile(
                    tie,
                    about: start,
                    opens: side,
                    acts: may ? acts : null,
                    isOnTheWay: true,
                    usual: usual,
                  ),
              ]),
          ],
        ),
    ]);
  }

  /// What reaches the company of a sale, or the amount of any other record, over everywhere it has been.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final start = mapOf(way['start']);
    final reaches = reachesOf(way);
    final amounts = reaches != null
        ? rowsOf(reaches['amounts'])
        : [if (start['amount'] != null) mapOf(start['amount'])];
    // Where nothing is asked, what is known of the money at the bank is the end of the way.
    final isAsked = askedFirst(way) != null || askedOn(way).isNotEmpty;
    final ends = reaches == null || isAsked
        ? null
        : (says: stateSaid(strings, reaches), isThere: mapOf(reaches['state'])['key'] == 'seen');
    final isOnIt = [
      ...askedOn(way),
      for (final level in rowsOf(way['levels'])) ...rowsOf(level['sides']),
    ].any((side) => isSameRecord(side, start));

    return Tile(
      title: sideName(strings, start),
      about: isOnIt
          ? null
          : together(strings, [
              ...heldBackOf(strings, start),
              placeAndDay(context, start),
              if (reaches != null && start['amount'] != null) amountSaid(strings, start['amount']),
            ]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (reaches != null) Text(titleIn(strings, reaches), style: context.type.bodySmall),
            for (final amount in amounts) Figure(Metric.from(amount), size: FigureSize.lead),
            if (reaches != null && ends == null) Text(stateSaid(strings, reaches)),
            const SizedBox(height: Space.three),
            WayStations(
              way,
              opens: side,
              leads: reaches == null ? start['amount'] : null,
              ends: ends,
              grip: grip,
            ),
          ],
        ),
      ),
    );
  }

  /// Two records that may be one: asked of whoever may answer, and told to everybody else.
  Widget _question(BuildContext context, Json tie, Cuts? grip, {required bool mayAnswer}) {
    final strings = Strings.of(context);
    final start = mapOf(way['start']);
    final (from, to) = (mapOf(tie['from']), mapOf(tie['to']));

    return Tile(
      rank: mayAnswer ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(titleIn(strings, tie['state']), style: context.type.titleSmall),
            ),
            AskedTie(
              tie,
              about: isSameRecord(from, start) || isSameRecord(to, start) ? start : from,
              difference: start['amount'],
            ),
            if (mayAnswer) ActBar(first: acts.confirm(tie), others: [acts.undo(tie)], isEven: true),
          ],
        ),
      ),
    );
  }
}
