/// What is put back into the profit of a period or left out of it before the tax on it is worked
/// out, and what nobody has settled yet.
///
/// An adjustment counts for its own period only, so the page says where there are others. Where more
/// than one place taxes the profit, each has its own part of it, and that is settled here too.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, Rights, StandingLead, quantityOf;
import 'paper_pieces.dart';
import 'places_of_profit.dart';
import 'register_at_rest.dart' show restsFor;

const _directions = ['added_back', 'left_out'];

class FilingAdjustmentsScreen extends StatelessWidget {
  const FilingAdjustmentsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.filings,
    page: 'legal.filing.adjustments',
    title: Strings.of(context)('legal.filing.tabs.adjustments'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    regions: (context, subject) {
      final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
      final book = bookInUse(desk);
      if (book == null) {
        return [
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              body: withoutBooks(Strings.of(context), desk, 'legal.filing.adjustments.noBooks'),
            ),
          ),
        ];
      }

      return [
        BookChoice(desk),
        AsyncSection<Json>(
          key: ValueKey(book.key),
          panel: true,
          rows: 5,
          load: () => desk.filings.adjustments(desk.entityId, {
            'company_id': book.id,
            'from': subject.period.from,
            'to': subject.period.to,
          }),
          builder: (context, found) =>
              _Adjustments(found, desk: desk, book: book, period: subject.period),
        ),
      ];
    },
  );
}

/// An adjustment, or an approved rule nobody has answered for the period: that there was nothing
/// has to be said too.
typedef _Entry = ({Json? row, Json? rule});

class _Adjustments extends StatelessWidget {
  const _Adjustments(this.found, {required this.desk, required this.book, required this.period});

  final Json found;
  final Desk desk;
  final Book book;
  final FilingPeriod period;

  List<Json> _rules(String direction) => rowsOf(mapOf(found['rules'])[direction]);

  static bool _under(Json rule, Json row) =>
      rule['key'] == row['rule_key'] && rule['jurisdiction_id'] == row['jurisdiction_id'];

  static bool _same(Json rule, Json other) =>
      rule['key'] == other['key'] && rule['jurisdiction_id'] == other['jurisdiction_id'];

  List<_Entry> _entries(String direction) {
    final rules = _rules(direction);
    final rows = [
      for (final row in rowsOf(found['adjustments']))
        if (row['direction'] == direction) row,
    ];

    return [
      for (final row in rows)
        (row: row, rule: rules.where((rule) => _under(rule, row)).firstOrNull),
      for (final rule in rules)
        if (!rows.any((row) => _under(rule, row))) (row: null, rule: rule),
    ];
  }

  static bool _settled(_Entry one) =>
      one.row != null && one.rule != null && one.rule!['why'] == null && one.row!['amount'] != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    // Turned off, what is on record is read and nothing is put on it or taken off.
    final mayRecord =
        !restsFor(desk.entity, LegalModule.filings) && desk.auth.may('tax.prepare_calculations');
    final parts = {for (final direction in _directions) direction: _entries(direction)};
    final all = [for (final entries in parts.values) ...entries];
    final open = all.where((one) => !_settled(one)).length;
    String said(String key) => strings('legal.filing.adjustments.$key');

    // Where the profit is taxed in more than one place. A business in one place has none of it.
    final places = rowsOf(found['places']);

    final (standing, why, signal) = switch (all) {
      _ when open == 0 && places.any((place) => place['is_open'] == true) => (
        said('places.unsettled'),
        said('places.unsettledWhy'),
        Signal.warning,
      ),
      [] => (said('none'), said('noneWhy'), Signal.none),
      _ when open == 0 => (said('settled'), said('settledWhy'), Signal.positive),
      _ => (
        strings.plural('legal.filing.adjustments.unsettled', open),
        said('unsettledWhy'),
        Signal.warning,
      ),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: standing,
          why: why,
          signal: signal,
          facts: [
            Fact(
              strings('legal.filing.period'),
              isolated(
                inLanguage(
                      strings,
                      mapOf(found['period'])['name'],
                      mapOf(found['period'])['name_ar'],
                    ) ??
                    '',
              ),
            ),
            Fact(strings('legal.filing.books'), isolated(book.called(strings))),
            ..._elsewhere(context, strings),
          ],
        ),
        for (final MapEntry(key: direction, value: entries) in parts.entries)
          Panel(
            title: said('$direction.title'),
            note: said('$direction.body'),
            rows: [
              if (entries.isEmpty) NothingYet(said('$direction.none')),
              for (final one in entries)
                one.row == null
                    ? _unanswered(context, strings, direction, one.rule!, mayRecord)
                    : _recorded(context, strings, one.row!, one.rule, mayRecord),
            ],
            foot: mayRecord
                ? ActRow([_record(strings, direction)], done: (_) => SectionedPage.refresh(context))
                : null,
          ),
        if (places.isNotEmpty)
          PlacesOfProfit(
            places,
            measures: rowsOf(found['measures']),
            desk: desk,
            of: {'company_id': book.id, 'period_from': period.from, 'period_to': period.to},
            currency: book.currency ?? '',
            mayRecord: mayRecord,
          ),
        if (desk.auth.opensPage('reports')) ...[
          ProseText(said('workedOut'), style: small),
          LinkText(
            said('openReport'),
            onTap: () => openReport(
              context,
              desk,
              'corporate_tax',
              company: book.id,
              from: period.from,
              to: period.to,
            ),
          ),
        ],
      ],
    );
  }

  /// The other periods with adjustments of their own, and the way to those this page can show.
  List<Widget> _elsewhere(BuildContext context, Strings strings) {
    final others = rowsOf(found['elsewhere']);
    if (others.isEmpty) return const [];
    final offered = FilingPeriod.around(Formats.toBusiness(DateTime.now()));

    return [
      ProseText(
        strings('legal.filing.adjustments.elsewhere'),
        style: Theme.of(context).textTheme.bodySmall,
      ),
      for (final other in others)
        switch (offered
            .where((one) => one.from == other['from'] && one.to == other['to'])
            .firstOrNull) {
          final period? => LinkText(
            inLanguage(strings, other['name'], other['name_ar']) ?? '',
            onTap: () => desk.filters.legal.choosePeriod(period.key),
          ),
          null => Text(isolated(inLanguage(strings, other['name'], other['name_ar']) ?? '')),
        },
    ];
  }

  Widget _recorded(BuildContext context, Strings strings, Json row, Json? rule, bool mayRecord) {
    final formats = formatsOf(context);
    final ruleName = rule == null ? null : inLanguage(strings, rule['title'], rule['title_ar']);
    final why = rule == null ? null : inLanguage(strings, rule['why'], rule['why_ar']);
    String said(String key, [Json? args]) => strings('legal.filing.adjustments.$key', args);

    return RecordRow(
      title: isolated('${row['name']}'),
      end: row['amount'] == null
          ? null
          : MoneyText(row['amount'], currency: row['currency'] as String?),
      lines: [
        if (rule != null && why != null) said('under', {'rule': named(ruleName)}),
        if (rule != null && why == null)
          said('counts', {
            'rule': named(ruleName),
            'share': isolated('${quantityOf(formats, rule['rate'])}%'),
          }),
        said('by', {
          'name': named(row['recorded_by']),
          'date': isolated(formats.date('${row['recorded_at'] ?? ''}')),
        }),
      ],
      children: [
        for (final late in [
          if (rule == null) said(row['rule_key'] == null ? 'noRule' : 'notInForce'),
          ?why,
          if (row['amount'] == null) said('noAmount'),
        ])
          SaidText((text: late, tone: Urgency.danger)),
        if (row['basis'] case final basis?) QuoteText('$basis'),
        if (mayRecord)
          ActRow([
            RecordAct.asking(
              said('takeOut'),
              () => FormSheet(
                title: said('takeOut'),
                action: said('takeOut'),
                body: said('takeOutBody'),
                danger: true,
                asks: (_) => [
                  FormAsk.words('reason', said('why'), hint: said('whyHint'), required: true),
                ],
                send: (answers) =>
                    desk.filings.takeOutAdjustment(idOf(row['id']), '${answers['reason']}'.trim()),
              ),
              quiet: true,
            ),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }

  Widget _unanswered(
    BuildContext context,
    Strings strings,
    String direction,
    Json rule,
    bool mayRecord,
  ) {
    final why = inLanguage(strings, rule['why'], rule['why_ar']);

    return RecordRow(
      title: isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
      end: StateChip(strings('legal.filing.adjustments.open'), Signal.warning),
      children: [
        SaidText((
          text: why ?? strings('legal.filing.adjustments.unanswered'),
          tone: why == null ? null : Urgency.danger,
        )),
        if (mayRecord)
          ActRow([
            _record(strings, direction, rule: rule),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }

  RecordAct _record(Strings strings, String direction, {Json? rule}) {
    final rules = _rules(direction);
    final places = {for (final one in rules) one['jurisdiction_id']}.length > 1;
    String said(String key) => strings('legal.filing.adjustments.$key');
    String? title(Json? one) =>
        one == null ? null : inLanguage(strings, one['title'], one['title_ar']);

    return RecordAct.asking(
      said(rule == null ? '$direction.record' : 'record'),
      () => FormSheet(
        title: said('$direction.record'),
        action: said('record'),
        body: rules.isEmpty ? said('noRulesYet') : null,
        held: {
          'name': title(rule),
          if (rule != null) 'rule': '${rules.indexWhere((one) => _same(one, rule))}',
        },
        asks: (_) => [
          FormAsk.words('name', said('what'), required: true),
          if (rules.isNotEmpty)
            FormAsk.choice('rule', said('rule'), [
              for (final (index, one) in rules.indexed)
                (
                  '$index',
                  isolated(title(one) ?? ''),
                  places ? inLanguage(strings, one['place'], one['place_ar']) : null,
                ),
            ], hint: said('ruleUnknown')),
          FormAsk.words(
            'amount',
            switch (book.currency) {
              final currency? => '${said('amount')} (${isolated(currency)})',
              null => said('amount'),
            },
            hint: said('amountHint'),
            number: true,
          ),
          FormAsk.words('basis', said('basis'), hint: said('basisHint'), required: true, lines: 3),
        ],
        send: (answers) {
          final chosen = switch (int.tryParse('${answers['rule']}')) {
            final index? => rules[index],
            null => null,
          };
          final amount = figureTyped(answers['amount']);

          return desk.filings.recordAdjustment(desk.entityId, {
            'company_id': book.id,
            'period_from': period.from,
            'period_to': period.to,
            'direction': direction,
            'name': '${answers['name']}'.trim(),
            'basis': '${answers['basis']}'.trim(),
            if (amount.isNotEmpty) 'amount': amount,
            if (chosen != null) ...{
              'rule_key': chosen['key'],
              'jurisdiction_id': ?chosen['jurisdiction_id'],
            },
          });
        },
      ),
    );
  }
}
