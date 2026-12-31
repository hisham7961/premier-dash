/// One case: both sides, what accounts for the difference, what would close it, what rests on it, and every step.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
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
    regions: (context, subject) {
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 6,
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
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final closes = saidBy(strings, one['closes']);
    final request = mapOrNull(one['request']);
    final side = mapOrNull(one['side']);
    final accepted = mapOrNull(one['accepted']);
    final may = mapOf(one['may'])['decide'] == true && request == null;
    final version = one['tolerance_version'];
    Widget amount(Object? told) => MetricText(Metric.from(told));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: caseName(context, mapOf(one['about'])),
          note: titleIn(strings, one['kind']),
          head: [
            caseChip(strings, one['state']),
            ProseText(titleIn(strings, one['reason'])),
            FactRow(t('expected'), child: amountOr(strings, one['expected'])),
            FactRow(t('observed'), child: amountOr(strings, one['observed'])),
            FactRow(t('difference'), child: amount(one['difference'])),
            for (final part in rowsOf(one['parts']))
              FactRow(titleIn(strings, part), child: amount(part['amount'])),
            FactRow(
              t(version == null ? 'tolerated' : 'toleratedBy', {'version': version}),
              quiet: true,
              child: amount(one['tolerance']),
            ),
            ProseText(
              [
                strings.plural('enterprise.ties.openSince', idOf(one['days'])),
                if (one['due_on'] != null)
                  t('dueOn', {'day': isolated(formats.date('${one['due_on']}'))}),
              ].join(' '),
            ),
          ],
          foot: [
            if (closes != null && may)
              ActBar(others: [acts.accept(one, caseName(context, mapOf(one['about'])))]),
          ],
        ),
        if (request != null) WaitingCard(request, acts: acts),
        if (closes != null)
          RowsCard(
            title: t('wouldClose'),
            head: [
              ProseText(closes),
              for (final note in rowsOf(one['notes'])) ProseText(saidBy(strings, note) ?? ''),
            ],
          ),
        if (accepted != null)
          RowsCard(
            title: t('acceptedTitle'),
            head: [
              ProseText(
                '${t('saidBy', {'name': isolated('${accepted['by'] ?? t('somebody')}')})} ${isolated('${accepted['why']}')}',
              ),
            ],
          ),
        if (side != null)
          RowsCard(
            title: t('itself'),
            rows: [SideTile(side, onTap: opens(side))],
          ),
        if (rowsOf(one['way']) case final way when way.isNotEmpty)
          RowsCard(
            title: t('wayTitle'),
            note: t('lessOf'),
            head: [
              if (one['gross'] != null) FactRow(t('gross'), child: amount(one['gross'])),
              for (final part in way)
                FactRow(titleIn(strings, part), child: amount(part['amount'])),
            ],
          ),
        if (side != null)
          RowsCard(
            title: t('tiedTo'),
            empty: t('nothingTied'),
            rows: [
              for (final tie in rowsOf(one['ties']))
                TieTile(tie, about: side, opens: opens, acts: may ? acts : null),
            ],
            foot: [if (one['more_ties'] == true) ProseText(t('moreTies'))],
          ),
        if (side != null && may && rowsOf(one['choices']).isNotEmpty)
          RowsCard(
            title: t('couldBe'),
            note: t('couldBeNote'),
            rows: [
              for (final (at, choice) in rowsOf(one['choices']).indexed)
                SideTile(choice, acts: [acts.tie(side, choice)], isOpen: at == 0),
            ],
          ),
        if (rowsOf(one['rests']) case final rests when rests.isNotEmpty)
          RowsCard(
            title: t('rests'),
            head: [for (final rest in rests) ProseText(saidBy(strings, rest) ?? '')],
          ),
        RowsCard(
          title: t('stepsTitle'),
          rows: [
            for (final step in rowsOf(one['steps']))
              RowTile(
                title: titleIn(strings, step['what']),
                lines: [
                  isolated(formats.dateTime('${step['at']}')),
                  if (step['reason'] != null) titleIn(strings, step['reason']),
                  if (step['by'] != null) t('by', {'name': isolated('${step['by']}')}),
                  if (step['why'] != null) isolated('${step['why']}'),
                ],
                children: [
                  if (step['expected'] != null)
                    FactRow(t('expected'), quiet: true, child: amount(step['expected'])),
                  if (step['observed'] != null)
                    FactRow(t('observed'), quiet: true, child: amount(step['observed'])),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
