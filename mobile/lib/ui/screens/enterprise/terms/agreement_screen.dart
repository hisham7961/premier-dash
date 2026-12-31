/// One term beside the passage it rests on: what it says, what it came to, what happened beside it, and what was
/// credited for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/terms_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/market_pieces.dart' show quantityOf;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'term_form.dart';
import 'term_words.dart';

const termSignals = {'verified': Signal.positive, 'asked': Signal.warning, 'draft': Signal.info};

class AgreementScreen extends StatelessWidget {
  const AgreementScreen(this.term, {super.key, required this.auth, required this.filters});

  final int term;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.agreement',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final terms = TermsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$term'),
          rows: 8,
          load: () => terms.term(term),
          builder: (context, one) => _whole(context, one, terms),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, Json one, TermsRepository terms) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final (kind, state) = ('${mapOf(one['kind'])['value']}', '${mapOf(one['state'])['value']}');
    final form = one['may_keep'] == true ? TermForm(strings, terms) : null;
    final passage = mapOf(one['passage']);
    final unsaid = isolated((one['not_in_passage'] as List? ?? const []).join(', '));
    final reckoning = mapOrNull(one['reckoning']);
    final (beside, gaps, credits) = (
      rowsOf(one['beside']),
      rowsOf(one['gaps']),
      rowsOf(one['credits']),
    );
    final mayCredit =
        form != null &&
        const {'rebate', 'bonus', 'credit'}.contains(kind) &&
        !const {'draft', 'asked', 'dropped'}.contains(state);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: nameOfTerm(strings, one),
          head: [
            StateChip(wordOf(strings, one['state']), termSignals[state] ?? Signal.none),
            if (state == 'asked')
              ProseText(t('waits').trim())
            else if (state == 'draft')
              ProseText(
                rowsOf(one['lacks']).isEmpty
                    ? t('draftMeans')
                    : t('lacks', {'names': namesOf(strings, one['lacks'])}),
              ),
          ],
          foot: [
            if (form != null)
              switch (state) {
                'draft' => ActBar(
                  first: rowsOf(one['lacks']).isEmpty && one['not_in_passage'] != null
                      ? form.ask(one)
                      : form.change(one),
                  others: [if (rowsOf(one['lacks']).isEmpty) form.change(one), form.drop(one)],
                ),
                'dropped' => ActBar(others: [form.takeUp(one)]),
                'verified' => ActBar(others: [form.end(one)], firm: false),
                _ => const SizedBox.shrink(),
              },
          ],
        ),
        RowsCard(
          title: t('passage'),
          head: [
            ProseText(
              passage['words'] == null ? t('passageGone') : isolated('${passage['words']}'),
              style: const TextStyle(fontSize: TypeStep.three, height: 1.7),
            ),
            ProseText(
              [
                if (mapOrNull(one['paper']) case final paper?) isolated('${paper['title']}'),
                if (passage['section'] != null) isolated('${passage['section']}'),
                if (passage['page'] != null) t('page', {'n': '${passage['page']}'}),
                if (passage['line'] != null) t('line', {'n': '${passage['line']}'}),
              ].join(strings.isArabic ? '، ' : ', '),
            ),
            if (one['not_in_passage'] == null)
              StateChip(t('numbersNotHeld'), Signal.warning)
            else if ((one['not_in_passage'] as List).isNotEmpty)
              StateChip(t('notInPassage', {'numbers': unsaid}), Signal.warning),
          ],
        ),
        RowsCard(
          title: t('inNumbers'),
          head: [
            for (final (name, said) in inNumbers(context, one, rowsOf(one['fields'])))
              FactRow(name, value: said.join('\n')),
            if (rowsOf(one['open']).isNotEmpty)
              ProseText(t('leftOpen', {'names': namesOf(strings, one['open'])})),
          ],
        ),
        if (reckoning != null) ...[
          RowsCard(
            title: t('reckoning'),
            note: t('reckoningMeans'),
            empty: reckoning['why'] == null ? null : wordOf(strings, reckoning['why']),
            rows: [
              for (final its in rowsOf(reckoning['periods'])) _Period(its, link: _link(context)),
            ],
          ),
        ],
        if (beside.isNotEmpty || gaps.isNotEmpty)
          RowsCard(
            title: t('beside'),
            note: t('besideMeans'),
            rows: [
              for (final its in beside)
                RowTile(
                  title: saidBy(strings, its['said']) ?? '',
                  figure: its['worth'] == null ? null : MetricText(Metric.from(its['worth'])),
                  onTap: _link(context)(its['link']),
                  chips: [StateChip(wordOf(strings, its['kind']), Signal.warning)],
                  lines: [
                    saidBy(strings, its['could_ask']),
                    if (mapOrNull(its['follows_from']) case final clause?)
                      t('followsFrom', {'title': isolated('${clause['title']}')}),
                    its['ask_until'] == null
                        ? t('noDayToAsk')
                        : t('askUntil', {'day': dayIn(strings, its['ask_until'])}),
                  ],
                ),
            ],
            foot: [for (final gap in gaps) ProseText(saidBy(strings, gap) ?? '')],
          ),
        if (mayCredit || credits.isNotEmpty)
          RowsCard(
            title: t('credits'),
            note: t('creditsMean'),
            empty: t('noCredits'),
            head: [
              if (mayCredit)
                ActBar(
                  others: [
                    if (rowsOf(one['credit_notes']).isNotEmpty) form.creditNote(one),
                    form.credit(one),
                  ],
                ),
            ],
            rows: [
              for (final its in credits)
                RowTile(
                  title: isolated('${its['number']}'),
                  figure: MetricText(Metric.from(its['amount'])),
                  lines: [
                    t('creditedOn', {
                      'on': dayIn(strings, its['on']),
                      'for': dayIn(strings, its['for']),
                    }),
                    if (its['is_of_the_books'] == true) t('ofTheBooks'),
                  ],
                  acts: [if (mayCredit) form.takeBack(one, its)],
                ),
            ],
          ),
        RowsCard(
          title: t('about'),
          head: [
            for (final (name, value) in [
              ('service', one['service']),
              ('owes', one['owes'] == null ? null : wordOf(strings, one['owes'])),
              ('from', dayIn(strings, one['from'])),
              ('to', dayIn(strings, one['last_day'])),
              ('noticeDays', one['notice_days']),
              ('claimDays', one['claim_days']),
              ('prices', one['prices']),
              ('readHow', wordOf(strings, one['read_how'])),
              ('readBy', one['read_by']),
              ('verifiedBy', one['verified_by']),
            ])
              if ('${value ?? ''}'.isNotEmpty) FactRow(t(name), value: isolated('$value')),
          ],
        ),
      ],
    );
  }

  Future<void> Function()? Function(Object? to) _link(BuildContext context) =>
      (to) => to == null ? null : enterpriseLink(context, '$to', auth: auth, filters: filters);
}

/// What it came to in some days, with every order under it.
class _Period extends StatelessWidget {
  const _Period(this.its, {required this.link});

  final Json its;
  final Future<void> Function()? Function(Object? to) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    String pieces(Object? n) => t('pieces', {'n': quantityOf(formats, n)});
    final byMoney = its['measure'] == 'amount' && its['amount'] != null;
    final (missing, inPieces) = (
      its['missing'] ?? its['short'],
      its['missing_pieces'] ?? its['short_pieces'],
    );
    Widget money(Object? metric) => MetricText(Metric.from(metric));
    final beyond = mapOrNull(its['beyond']);

    return RowTile(
      title: t('days', {'from': dayIn(strings, its['from']), 'to': dayIn(strings, its['to'])}),
      children: [
        for (final (name, metric) in [
          ('workedOut', its['worked_out']),
          ('credited', its['credited']),
          ('open', its['open']),
          if ((num.tryParse('${beyond?['value']}') ?? 0) > 0) ('beyond', beyond),
          if (byMoney) ('counted', its['amount']),
          if (missing != null) (its['least'] == null ? 'missingToStep' : 'missingToLeast', missing),
          ('then', its['then']),
        ])
          if (metric != null) FactRow(t(name), child: money(metric)),
        if (!byMoney) FactRow(t('counted'), value: pieces(its['pieces'])),
        if (missing == null && inPieces != null)
          FactRow(
            t(its['least'] == null ? 'missingToStep' : 'missingToLeast'),
            value: pieces(inPieces),
          ),
        for (final why in rowsOf(its['because'])) ProseText(saidBy(strings, why) ?? ''),
        Folded(
          title: t('restsOn', {'n': formats.count(idOf(its['rests_number']))}),
          flush: true,
          bare: true,
          children: [
            for (final line in rowsOf(its['rests']))
              _line(
                strings,
                line,
                figure: line['amount'] == null ? null : money(line['amount']),
                more: [
                  if (line['pieces'] != null) pieces(line['pieces']),
                  if (line['is_back'] == true) t('wentBack'),
                ],
              ),
            if (idOf(its['rests_number']) > rowsOf(its['rests']).length)
              ProseText(t('firstOf', {'n': '${rowsOf(its['rests']).length}'})),
          ],
        ),
        for (final group in rowsOf(its['out']))
          Folded(
            title: t('leftOut', {
              'why': wordOf(strings, group['why']),
              'n': formats.count(idOf(group['number'])),
            }),
            flush: true,
            bare: true,
            children: [for (final line in rowsOf(group['lines'])) _line(strings, line)],
          ),
      ],
    );
  }

  Widget _line(Strings strings, Json line, {Widget? figure, List<String> more = const []}) =>
      RowTile(
        title: isolated('${line['number']}'),
        figure: figure,
        onTap: link(line['link']),
        lines: [
          [
            dayIn(strings, line['on']) ?? '',
            if (line['name'] != null) isolated('${line['name']}'),
            ...more,
          ].join(strings.isArabic ? '، ' : ', '),
        ],
      );
}
