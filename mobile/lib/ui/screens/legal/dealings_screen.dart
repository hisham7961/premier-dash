/// Which countries this entity sold to, was paid from and paid into, what it did with the owner's
/// other legal entities, and beneath that what it sold and bought over the same days.
///
/// It leads with sales abroad. A customer with no country in Odoo may be anywhere, so where there
/// is one the figure is a span; and a payment nobody entered in Odoo is not in Odoo, so what was
/// paid is at least what is shown. Sales are cut once more by whom they went to and by state, with
/// whoever Odoo says too little about on a line of their own. Every row opens the documents it was
/// added up from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'crossing_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'what_is_traded.dart';

class DealingsScreen extends StatelessWidget {
  const DealingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.by-country',
    title: Strings.of(context)('legal.crossBorder.tabs.dealings'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    regions: (context, subject) => [
      _Dealings(auth: auth, filters: filters, entity: subject.entityId, period: subject.period),
    ],
  );
}

class _Dealings extends StatefulWidget {
  const _Dealings({
    required this.auth,
    required this.filters,
    required this.entity,
    required this.period,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final FilingPeriod period;

  @override
  State<_Dealings> createState() => _DealingsState();
}

class _DealingsState extends State<_Dealings> {
  /// One company's books, or null for all of the entity's.
  int? _company;

  Json get _about => {...widget.period.span, 'company': ?_company};

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      AsyncSection<Json>(
        key: ValueKey(_company),
        load: () => CrossBorderRepository(widget.auth.api, widget.entity).dealings(_about),
        panel: true,
        rows: 6,
        builder: _shown,
      ),
      WhatIsTraded(
        key: ValueKey(('traded', _company)),
        auth: widget.auth,
        filters: widget.filters,
        entity: widget.entity,
        about: _about,
      ),
    ],
  );

  Widget _shown(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final parts = mapOf(data['parts']);
    final open = partsOpen(parts);
    final lead = open.where((part) => part != 'own_entities').firstOrNull;
    final leading = mapOf(parts[lead]);
    final abroad = mapOf(leading['abroad']);
    final home = labelOf(strings, data['home'], '');
    final books = rowsOf(meta['companies']);
    final figures = _beside(strings, parts, lead);
    final countries = rowsOf(data['countries']);
    final own = rowsOf(data['own_entities']);
    final answered = [
      for (final part in open)
        if (mapOf(parts[part])['why'] == null) part,
    ];
    final movements = answered.where((part) => part != 'own_entities').toList();
    final sold = [
      if (answered.contains('sales'))
        for (final row in countries)
          if (row['sales'] != null) row,
    ];
    String said(String key, [Map<String, Object?>? args]) =>
        strings('legal.crossBorder.dealing.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (books.length > 1)
          ChoiceMenu<int?>(
            label: said('books'),
            value: _company,
            choices: [
              (null, said('allBooks')),
              for (final one in books) (idOf(one['id']), named(one['name'])),
            ],
            onChanged: (id) => setState(() => _company = id),
          ),
        if (lead == null)
          Panel(
            title: strings('legal.crossBorder.tabs.dealings'),
            rows: [NothingYet(said('closed'))],
          )
        else
          LeadFigure(
            label: home.isEmpty ? said('leadAbroad.$lead') : said('lead.$lead', {'country': home}),
            metric: Metric.from(leading['why'] ?? abroad['amount']),
            scope: [
              if (formatsOf(context).range('${meta['from']}', '${meta['to']}') case final days?)
                ProseText(days, style: small),
              if (leading['why'] == null)
                ProseText(
                  inLanguage(strings, leading['source'], leading['source_ar']) ?? '',
                  style: small,
                ),
              if (leading['why'] == null && abroad['at_least'] == true)
                if (labelOf(strings, abroad['because'], '') case final why when why.isNotEmpty)
                  ProseText(why, style: small),
            ],
          ),
        if (figures.isNotEmpty) FigureStrip(figures: figures),
        if (movements.isNotEmpty)
          Panel(
            title: said('byCountry'),
            note: inLanguage(strings, meta['note'], meta['note_ar']),
            rows: [
              if (countries.isEmpty) NothingYet(said('nothing')),
              for (final row in countries)
                _line(
                  title: row['country'] == null
                      ? said('noCountry')
                      : isolated(labelOf(strings, row['country'], '')),
                  under: row['is_home'] == true ? said('home') : null,
                  row: row,
                  of: movements,
                  country: '${mapOf(row['country'])['code'] ?? 'none'}',
                ),
              for (final note in _notes(strings, parts, [...countries, ...own]))
                PanelRow(children: [ProseText(note, style: small)]),
            ],
          ),
        if (sold.isNotEmpty) ...[_byCustomer(parts, sold), _byState(mapOf(data['states']))],
        if (answered.contains('own_entities'))
          Panel(
            title: said('withOwn'),
            note: inLanguage(
              strings,
              mapOf(parts['own_entities'])['source'],
              mapOf(parts['own_entities'])['source_ar'],
            ),
            rows: [
              if (own.isEmpty) NothingYet(said('noneWithOwn')),
              for (final row in own)
                _line(
                  title: named(nameOf(strings, row['entity'])),
                  row: row,
                  of: const ['sold', 'bought'],
                  other: idOf(mapOf(row['entity'])['id']),
                ),
            ],
          ),
      ],
    );
  }

  /// How much went to businesses and how much to individuals, in all and in each country.
  Widget _byCustomer(Json parts, List<Json> countries) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.dealing.$key');
    final all = mapOf(parts['sales']);
    final unknown =
        (mapOf(mapOf(all['customers'])['not_known'])['documents'] as num?)?.toInt() ?? 0;
    Widget line(String title, Json sales, [String? country]) =>
        _line(title: title, row: mapOf(sales['customers']), of: customerKinds, country: country);

    return Panel(
      title: said('toWhom'),
      note: said('toWhomNote'),
      rows: [
        if (countries.length > 1) line(said('everywhere'), all),
        for (final row in countries)
          line(
            row['country'] == null
                ? said('noCountry')
                : isolated(labelOf(strings, row['country'], '')),
            mapOf(row['sales']),
            '${mapOf(row['country'])['code'] ?? 'none'}',
          ),
        if (unknown > 0)
          PanelRow(
            children: [
              ProseText(
                strings.plural('legal.crossBorder.dealing.unknownCustomers', unknown),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }

  /// The same sales by the state on the customer's address.
  Widget _byState(Json states) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.dealing.$key');
    final why = states['why'] == null
        ? null
        : Metric.from(states['why'])
              .refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
    final rows = rowsOf(states['rows']);

    return Panel(
      title: said('byState'),
      note: said('byStateNote'),
      rows: [
        if (rows.isEmpty) NothingYet(why ?? said('noStates')),
        for (final row in rows)
          _line(
            title: row['state'] == null ? said('noState') : isolated('${row['state']}'),
            under: labelOf(strings, row['country'], ''),
            row: {'sales': row},
            of: const ['sales'],
            country: '${mapOf(row['country'])['code']}',
            state: '${row['state'] ?? 'none'}',
          ),
      ],
    );
  }

  /// One country, state or entity: what was done each way, and the records behind it.
  Widget _line({
    required String title,
    String? under,
    required Json row,
    required List<String> of,
    String? country,
    String? state,
    int? other,
  }) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final done = [
      for (final part in of)
        if (row[part] != null) part,
    ];

    return RecordRow(
      title: title,
      lines: [under],
      onTap: done.isEmpty
          ? null
          : () => openAndReturn(
              context,
              DealingRecordsScreen(
                auth: widget.auth,
                entity: widget.entity,
                about: _about,
                title: title,
                of: done,
                country: country,
                state: state,
                other: other,
              ),
            ),
      children: [
        for (final part in done)
          FigureRow(
            start: Text(
              '${_called(strings, part)} (${countedIn(strings, part, mapOf(row[part]))})',
              style: small,
            ),
            end: MetricText(Metric.from(mapOf(row[part])['amount'])),
          ),
      ],
    );
  }

  /// What was paid each way across a border, and the largest single payments.
  List<StripFigure> _beside(Strings strings, Json parts, String? lead) {
    final said = mapOf(mapOf(parts[lead])['why'])['detail'];
    final whys = {
      for (final part in const ['received', 'paid']) part: mapOrNull(mapOf(parts[part])['why']),
    };
    // Where the first figure has already said why there is none, the same reason is not said again.
    bool isOpen(String part) =>
        mapOf(parts[part])['is_open'] == true &&
        !(whys[part] != null && whys[part]!['detail'] == said);
    StripFigure figure(String part, String key, String label) {
      final known = mapOf(mapOf(parts[part])[key]);
      final metric = Metric.from(whys[part] ?? known['amount']);

      return StripFigure(
        strings('legal.crossBorder.dealing.strip.$label'),
        metric,
        note: whys[part] == null && known['at_least'] == true && metric.isAvailable
            ? strings('legal.crossBorder.dealing.atLeast')
            : null,
      );
    }

    return [
      if (isOpen('received') && lead != 'received') figure('received', 'abroad', 'receivedAbroad'),
      if (isOpen('paid') && lead != 'paid') figure('paid', 'abroad', 'paidAbroad'),
      // One reason holds for every figure of a part, so where there is one the first says it.
      if (isOpen('received') && whys['received'] == null) ...[
        figure('received', 'largest', 'largestReceived'),
        figure('received', 'largest_in_cash', 'largestInCash'),
      ],
      if (isOpen('paid') && whys['paid'] == null) figure('paid', 'largest', 'largestPaid'),
    ];
  }

  /// What the lines leave out: payments Odoo does not class, amounts with no rate, and what this
  /// reader's role does not open.
  List<String> _notes(Strings strings, Json parts, List<Json> rows) {
    final unsorted = [
      for (final part in const ['received', 'paid'])
        (mapOf(parts[part])['unsorted'] as num?)?.toInt() ?? 0,
    ].fold(0, (sum, one) => sum + one);
    final closed = [
      for (final part in dealingParts)
        if (mapOf(parts[part])['is_open'] == false) strings('legal.crossBorder.dealing.part.$part'),
    ];
    final missing = {
      for (final row in rows)
        for (final part in const ['sales', 'received', 'paid', 'sold', 'bought'])
          if (mapOrNull(row[part]) case final cell?)
            if (Metric.from(cell['amount']) case final amount
                when !amount.isAvailable && !amount.isRange)
              amount.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
    };

    return [
      if (unsorted > 0) strings.plural('legal.crossBorder.dealing.unsorted', unsorted),
      ...missing.nonNulls,
      if (closed.isNotEmpty)
        strings('legal.crossBorder.dealing.withheld', {'names': together(strings, closed)}),
    ];
  }
}

/// What was done, or whom it was sold to.
String _called(Strings strings, String part) =>
    strings('legal.crossBorder.dealing.${customerKinds.contains(part) ? 'customers.' : ''}$part');

/// The documents or payments one line was added up from, one way at a time.
class DealingRecordsScreen extends StatelessWidget {
  const DealingRecordsScreen({
    super.key,
    required this.auth,
    required this.entity,
    required this.about,
    required this.title,
    required this.of,
    this.country,
    this.state,
    this.other,
  });

  final AuthController auth;
  final int entity;

  /// Over which days, and out of whose books.
  final Json about;

  /// The country's name, or the other entity's.
  final String title;

  /// What was done: `sales`, `received` and `paid`, or `sold` and `bought`; or whom it was sold to,
  /// as [customerKinds] has them.
  final List<String> of;

  /// Two letters, or `none` where the other party's country is not recorded.
  final String? country;

  /// As Odoo names it, or `none` where the customer's address has no state.
  final String? state;
  final int? other;

  Json _asked(String part) => switch (part) {
    'sales' => {'of': 'sales', 'country': ?country, 'state': ?state},
    _ when customerKinds.contains(part) => {'of': 'sales', 'customer': part, 'country': ?country},
    'received' || 'paid' => {'of': 'payments', 'side': part, 'country': ?country},
    _ => {'of': 'own_entities', 'side': part, 'other': ?other},
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.crossBorder.dealing.$key');

    return Scaffold(
      appBar: HeadBar(title: Text(title)),
      body: SectionedPage(
        child: FindList(
          segments: of.length > 1
              ? ('part', [for (final part in of) (part, _called(strings, part))])
              : null,
          start: {'part': of.first},
          ask: (query) {
            final part = '${query['part']}';

            return CrossBorderRepository(auth.api, entity).dealingRecords({
              ...about,
              ..._asked(part),
              for (final MapEntry(:key, :value) in query.entries)
                if (key != 'part') key: value,
            });
          },
          none: (_) => said('noRecords'),
          whyNone: (meta) => withoutBooks(meta) == null ? null : ofItsBooks(strings, meta),
          notes: (meta) => [
            if (withoutBooks(meta) == null) ?ofItsBooks(strings, meta),
            if (meta['names_withheld'] == true && other == null)
              strings('legal.shared.namesWithheld'),
          ],
          row: (row, meta) => RecordRow(
            title: isolated('${row['name']}'),
            end: MetricText(Metric.from(row['amount'])),
            lines: [
              if (meta['names_withheld'] != true && other == null)
                row['party'] == null ? strings('legal.shared.notRecorded') : named(row['party']),
              together(strings, [
                if (state == null && row['state'] != null) isolated('${row['state']}'),
                if (country == null && row['country'] != null) labelOf(strings, row['country'], ''),
                if (row['customer'] != null && !customerKinds.any(of.contains))
                  said('customer.${row['customer']}'),
              ]),
              inTurn([
                together(strings, [
                  formats.date('${row['on']}'),
                  if (row['reference'] != null) isolated('${row['reference']}'),
                ]),
                if (row['reverses'] == true) strings('legal.crossBorder.party.reverses'),
              ]),
            ],
            // A payment is not a supply, so nothing crossed a border with it.
            onTap: row['what'] != 'document'
                ? null
                : () => openAndReturn(
                    context,
                    CrossingScreen(
                      auth: auth,
                      entity: entity,
                      about: 'documents',
                      id: idOf(row['id']),
                    ),
                  ),
          ),
        ),
      ),
    );
  }
}
