/// Which countries this entity sold to, was paid from and paid into, what it did with the owner's
/// other legal entities, and beneath that what it sold and bought over the same days.
///
/// It leads with sales abroad. A customer with no country in Odoo may be anywhere, so where there
/// is one the figure is a span; and a payment nobody entered in Odoo is not in Odoo, so what was
/// paid is at least what is shown. Sales are cut once more by whom they went to and by state, with
/// whoever Odoo says too little about on a line of their own. Every row opens the documents it was
/// added up from.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart' show Decimal;
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../../widgets/choice_menu.dart' show showChoiceSheet;
import 'across_border.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'crossing_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'related_parties_screen.dart';
import 'tax_pieces.dart' show whyMissing;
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
    hasSides: true,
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
        called: _said('byCountry'),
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
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final parts = mapOf(data['parts']);
    final open = partsOpen(parts);
    final lead = open.where((part) => part != 'own_entities').firstOrNull;
    final books = rowsOf(meta['companies']);
    final countries = rowsOf(data['countries']);
    final own = rowsOf(data['own_entities']);
    final answered = [
      for (final part in open)
        if (mapOf(parts[part])['why'] == null) part,
    ];
    final movements = answered.where((part) => part != 'own_entities').toList();
    final isEmpty = movements.isNotEmpty && countries.isEmpty;
    final figures = _beside(strings, parts, lead);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (books.length > 1)
          ScopeLine([
            ScopePick(
              label: _said('books'),
              value:
                  books
                      .where((one) => idOf(one['id']) == _company)
                      .map((one) => named(one['name']))
                      .firstOrNull ??
                  _said('allBooks'),
              onTap: () => _chooseBooks(books),
            ),
          ]),
        Sides([
          if (lead == null)
            Tile(
              rank: Rank.lead,
              child: Builder(
                builder: (context) => ProseText(_said('closed'), style: context.type.titleMedium),
              ),
            )
          else
            ...gripped(
              context,
              above: (grip) => _lead(data, lead, movements, isEmpty: isEmpty, grip: grip),
              below: figures.isEmpty
                  ? null
                  : (grip) => isEmpty ? _nought(figures, grip) : _payments(figures, grip),
            ),
          if (countries.isNotEmpty && movements.isNotEmpty)
            _byCountry(data, meta, movements, countries)
          else if (_remarks(parts, own) case final remarks when remarks.isNotEmpty)
            Tile(child: SmallWords(remarks)),
          if (answered.contains('sales') && countries.any((row) => row['sales'] != null))
            Aside(_byCustomer(mapOf(parts['sales']))),
          if (answered.contains('own_entities')) Aside(_withOwn(mapOf(parts['own_entities']), own)),
        ]),
      ],
    );
  }

  String _said(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.crossBorder.dealing.$key', args);

  /// The entity's companies whose books are read: all of them, or one.
  Future<void> _chooseBooks(List<Json> books) async {
    const all = 0;
    final chosen = await showChoiceSheet<int>(
      context,
      title: _said('books'),
      value: _company ?? all,
      choices: [
        (all, _said('allBooks'), null),
        for (final one in books) (idOf(one['id']), named(one['name']), null),
      ],
    );
    if (chosen != null && mounted) setState(() => _company = chosen == all ? null : chosen);
  }

  /// What went over the border, out of all there was, and into which countries.
  Widget _lead(
    Json data,
    String lead,
    List<String> movements, {
    required bool isEmpty,
    required Cuts? grip,
  }) {
    final strings = Strings.of(context);
    final leading = mapOf(mapOf(data['parts'])[lead]);
    final abroad = mapOf(leading['abroad']);
    final home = labelOf(strings, data['home'], '');
    final hasFigure = leading['why'] == null;
    final amount = Metric.from(leading['why'] ?? abroad['amount']);
    final crossed = [
      if (hasFigure)
        for (final row in rowsOf(data['countries']))
          if (mapOrNull(row[lead]) case final cell?)
            Crossed(
              name: _countryOf(row),
              side: row['is_home'] == true
                  ? Lies.home
                  : row['country'] == null
                  ? Lies.unplaced
                  : Lies.abroad,
              amount: Metric.from(cell['amount']),
              counts: countedIn(strings, lead, cell),
              open: () => _records(row, movements, country: _codeOf(row), first: lead),
            ),
    ];

    return Tile(
      title: home.isEmpty ? _said('leadAbroad.$lead') : _said('lead.$lead', {'country': home}),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(amount, size: FigureSize.lead),
            if (AcrossBorder.tells(crossed)) AcrossBorder(crossed),
            if (isEmpty) ProseText(_said('nothing'), style: context.type.titleMedium),
            AboveGrip(
              grip,
              child: SmallWords([
                ...whyMissing(strings, [amount]),
                if (hasFigure) ...[
                  inLanguage(strings, leading['source'], leading['source_ar']),
                  if (abroad['at_least'] == true) labelOf(strings, abroad['because'], ''),
                ],
              ]),
            ),
          ],
        ),
      ),
    );
  }

  String _countryOf(Json row) => row['country'] == null
      ? _said('noCountry')
      : isolated(labelOf(Strings.of(context), row['country'], ''));

  String _codeOf(Json row) => '${mapOf(row['country'])['code'] ?? 'none'}';

  /// What was paid each way across a border, and the largest single payments.
  Widget _payments(List<_Beside> figures, Cuts? grip) {
    final strings = Strings.of(context);
    final first = figures.first;
    final rest = figures.skip(1);
    // Where it holds for all of them it is said once, under the first.
    final isLeast = figures.every((one) => one.isLeast || !one.metric.isAvailable);

    return Tile(
      block: (hues) => first.isPaid ? hues.coral : hues.azure,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(first.name)),
            Figure(first.metric, size: FigureSize.high),
            SmallWords([
              if (first.isLeast) _said('atLeast'),
              ...whyMissing(strings, [first.metric]),
            ]),
            ..._figureLines(rest, isLeastSaid: isLeast),
            SmallWords([
              ...whyMissing(strings, [
                for (final one in rest) one.metric,
              ]).where((why) => !whyMissing(strings, [first.metric]).contains(why)),
            ]),
          ],
        ),
      ),
    );
  }

  /// The same where the books hold nothing: one line for all of them.
  Widget _nought(List<_Beside> figures, Cuts? grip) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: const SizedBox(height: Space.four)),
          ..._figureLines(figures, isLeastSaid: false),
        ],
      ),
    ),
  );

  /// Each country with what went each way, those abroad first and held against each other. A country opens on the
  /// records behind each figure, on whom was sold to in it and in which of its states.
  Widget _byCountry(Json data, Json meta, List<String> movements, List<Json> countries) {
    final strings = Strings.of(context);
    final parts = mapOf(data['parts']);
    final states = mapOf(data['states']);
    final hasSales = countries.any((row) => row['sales'] != null) && movements.contains('sales');
    final rows = [
      for (final isHome in const [false, true])
        for (final row in countries)
          if ((row['is_home'] == true) == isHome) row,
    ];
    final most = [
      for (final row in rows)
        if (row['is_home'] != true)
          for (final part in movements) sizeOf(Metric.from(mapOf(row[part])['amount'])),
    ].fold(0.0, math.max);

    return RowPanel(
      title: _said('byCountry'),
      children: [
        for (final row in rows)
          FoldRow(
            name: _countryOf(row),
            about: row['is_home'] == true ? _said('home') : null,
            isBeneathKept: false,
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final part in movements)
                  if (mapOrNull(row[part]) case final cell?)
                    WayLane(
                      _called(strings, part),
                      Metric.from(cell['amount']),
                      // At home nothing crossed a border, so its lines are not held against those that did.
                      most: row['is_home'] == true ? 0 : most,
                      hue: _hueOf(part),
                    ),
              ],
            ),
            within: (context) => _inCountry(row, movements, countries, rowsOf(states['rows'])),
          ),
        AmongRows([
          ..._remarks(parts, [...countries, ...rowsOf(data['own_entities'])]),
          if (hasSales && rowsOf(states['rows']).isEmpty)
            states['why'] == null
                ? _said('noStates')
                : whyMissing(strings, [Metric.from(states['why'])]).firstOrNull,
        ]),
        HowFound([
          inLanguage(strings, meta['note'], meta['note_ar']),
          if (hasSales) ...[_said('toWhomNote'), _said('byStateNote')],
        ], name: strings('hint.workedOut')),
      ],
    );
  }

  /// What lies in a country, each line on its records.
  Widget _inCountry(Json row, List<String> movements, List<Json> countries, List<Json> states) {
    final strings = Strings.of(context);
    final country = _codeOf(row);
    final customers = mapOf(mapOf(row['sales'])['customers']);
    final sold = countries.where((one) => one['sales'] != null).length;
    final here = [
      if (movements.contains('sales') && row['country'] != null)
        for (final one in states)
          if (_codeOf(one) == country) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final part in movements)
          if (mapOrNull(row[part]) case final cell?) ...[
            EntryRow(
              name: _called(strings, part),
              about: countedIn(strings, part, cell),
              figure: Figure(Metric.from(cell['amount'])),
              goesOn: true,
              onTap: () => _records(row, movements, country: country, first: part),
            ),
            // Where one country bought it all, this is what stands under the country for all of them.
            if (part == 'sales' && sold > 1 && customers.isNotEmpty)
              _Within(
                children: [
                  for (final kind in customerKinds)
                    if (mapOrNull(customers[kind]) case final cell?)
                      EntryRow(
                        name: _called(strings, kind),
                        about: countedIn(strings, kind, cell),
                        figure: Figure(Metric.from(cell['amount'])),
                        goesOn: true,
                        onTap: () => _records(
                          customers,
                          customerKinds,
                          country: country,
                          first: kind,
                          title: _countryOf(row),
                        ),
                      ),
                ],
              ),
          ],
        if (here.isNotEmpty)
          _Within(
            title: _said('byState'),
            children: [
              for (final one in here)
                EntryRow(
                  name: one['state'] == null ? _said('noState') : isolated('${one['state']}'),
                  about: countedIn(strings, 'sales', one),
                  figure: Figure(Metric.from(one['amount'])),
                  goesOn: true,
                  onTap: () => _records(
                    {'sales': one},
                    const ['sales'],
                    country: country,
                    state: '${one['state'] ?? 'none'}',
                    title: one['state'] == null ? _said('noState') : isolated('${one['state']}'),
                  ),
                ),
            ],
          ),
      ],
    );
  }

  /// How much went to businesses and how much to individuals. Of whom Odoo does not say it is hatched, since it belongs
  /// to one of the other two.
  Widget _byCustomer(Json sales) {
    final strings = Strings.of(context);
    final customers = mapOf(sales['customers']);
    final unknown = (mapOf(customers['not_known'])['documents'] as num?)?.toInt() ?? 0;
    final most = [
      for (final kind in customerKinds) sizeOf(Metric.from(mapOf(customers[kind])['amount'])),
    ].fold(0.0, math.max);

    return RowPanel(
      title: _said('toWhom'),
      foot: unknown > 0
          ? AmongRows([strings.plural('legal.crossBorder.dealing.unknownCustomers', unknown)])
          : null,
      children: [
        for (final kind in customerKinds)
          if (mapOrNull(customers[kind]) case final cell?)
            EntryRow(
              name: _called(strings, kind),
              about: countedIn(strings, kind, cell),
              figure: Figure(Metric.from(cell['amount'])),
              beneath: kind == 'not_known'
                  ? sizeOf(Metric.from(cell['amount'])) > 0
                        ? Bullet(
                            value: sizeOf(Metric.from(cell['amount'])),
                            of: most,
                            color: context.hues.orchid.hue,
                            isNotYet: true,
                          )
                        : null
                  : laneOf(
                      context,
                      Metric.from(cell['amount']),
                      most,
                      (hues) => hues.orchid,
                      high: 12,
                    ),
              goesOn: true,
              onTap: () =>
                  _records(customers, customerKinds, first: kind, title: _said('everywhere')),
            ),
      ],
    );
  }

  /// What was sold to and bought from the owner's other entities.
  Widget _withOwn(Json part, List<Json> own) {
    final strings = Strings.of(context);
    const ways = ['sold', 'bought'];
    final most = [
      for (final row in own)
        for (final way in ways) sizeOf(Metric.from(mapOf(row[way])['amount'])),
    ].fold(0.0, math.max);

    return RowPanel(
      title: _said('withOwn'),
      children: [
        if (own.isEmpty) ...[
          AmongRows([_said('noneWithOwn')]),
          if (widget.auth.opensPage('legal.related-parties'))
            LeadsOn(
              _said('toRegister'),
              () => openAndReturn(
                context,
                RelatedPartiesScreen(auth: widget.auth, filters: widget.filters),
              ),
            ),
        ],
        for (final row in own) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: NameText(named(nameOf(strings, row['entity'])), style: context.type.titleSmall),
          ),
          for (final way in ways)
            if (mapOrNull(row[way]) case final cell?)
              EntryRow(
                name: _called(strings, way),
                about: countedIn(strings, way, cell),
                figure: Figure(Metric.from(cell['amount'])),
                beneath: laneOf(context, Metric.from(cell['amount']), most, _hueOf(way)),
                goesOn: true,
                onTap: () => _records(
                  row,
                  ways,
                  other: idOf(mapOf(row['entity'])['id']),
                  first: way,
                  title: named(nameOf(strings, row['entity'])),
                ),
              ),
        ],
        HowFound([
          inLanguage(strings, part['source'], part['source_ar']),
        ], name: strings('hint.workedOut')),
      ],
    );
  }

  /// The records behind a line, with those of its neighbours one press beside them.
  void _records(
    Json row,
    List<String> of, {
    String? country,
    String? state,
    int? other,
    String? first,
    String? title,
  }) => openAndReturn(
    context,
    DealingRecordsScreen(
      auth: widget.auth,
      entity: widget.entity,
      about: _about,
      title: title ?? _countryOf(row),
      of: [
        for (final part in of)
          if (row[part] != null) part,
      ],
      first: first,
      country: country,
      state: state,
      other: other,
    ),
  );

  /// What was paid each way across a border, and the largest single payments.
  List<_Beside> _beside(Strings strings, Json parts, String? lead) {
    final said = mapOf(mapOf(parts[lead])['why'])['detail'];
    final whys = {
      for (final part in const ['received', 'paid']) part: mapOrNull(mapOf(parts[part])['why']),
    };
    // Where the first figure has already said why there is none, the same reason is not said again.
    bool isOpen(String part) =>
        mapOf(parts[part])['is_open'] == true &&
        !(whys[part] != null && whys[part]!['detail'] == said);
    _Beside figure(String part, String key, String label) {
      final known = mapOf(mapOf(parts[part])[key]);
      final metric = Metric.from(whys[part] ?? known['amount']);

      return _Beside(
        strings('legal.crossBorder.dealing.strip.$label'),
        metric,
        isPaid: part == 'paid',
        isLeast: whys[part] == null && known['at_least'] == true && metric.isAvailable,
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

  /// A line for each that comes to something, and one for all that come to nought.
  List<Widget> _figureLines(Iterable<_Beside> figures, {required bool isLeastSaid}) {
    bool isNought(_Beside one) =>
        one.metric.isAvailable && (Decimal.tryParse('${one.metric.raw}')?.isZero ?? false);
    final nought = figures.where(isNought).toList();
    String? least(Iterable<_Beside> those) =>
        !isLeastSaid && those.every((one) => one.isLeast) ? _said('atLeast') : null;

    return [
      for (final one in figures)
        if (!isNought(one))
          EntryRow(name: one.name, about: least([one]), figure: Figure(one.metric)),
      if (nought.isNotEmpty)
        ComesToNought(
          [for (final one in nought) one.name],
          nought.first.metric,
          about: least(nought),
        ),
    ];
  }

  /// What the lines leave out: payments Odoo does not class, amounts with no rate, and what this
  /// reader's role does not open.
  List<String> _remarks(Json parts, List<Json> rows) {
    final strings = Strings.of(context);
    final unsorted = [
      for (final part in const ['received', 'paid'])
        (mapOf(parts[part])['unsorted'] as num?)?.toInt() ?? 0,
    ].fold(0, (sum, one) => sum + one);
    final closed = [
      for (final part in dealingParts)
        if (mapOf(parts[part])['is_open'] == false) strings('legal.crossBorder.dealing.part.$part'),
    ];
    final missing = whyMissing(strings, [
      for (final row in rows)
        for (final part in const ['sales', 'received', 'paid', 'sold', 'bought'])
          if (mapOrNull(row[part]) case final cell?)
            if (Metric.from(cell['amount']) case final amount
                when !amount.isAvailable && !amount.isRange)
              amount,
    ]);

    return [
      if (unsorted > 0) strings.plural('legal.crossBorder.dealing.unsorted', unsorted),
      ...missing,
      if (closed.isNotEmpty)
        strings('legal.crossBorder.dealing.withheld', {'names': together(strings, closed)}),
    ];
  }
}

/// A figure beside the first of the page.
class _Beside {
  const _Beside(this.name, this.metric, {required this.isPaid, required this.isLeast});

  final String name;
  final Metric metric;
  final bool isPaid;

  /// There may be more, since only what was entered in Odoo is counted.
  final bool isLeast;
}

/// Sold is violet, collected azure, paid out coral, on every line of the page.
HueStep Function(Spectrum hues) _hueOf(String way) => switch (way) {
  'received' => (hues) => hues.azure,
  'paid' || 'bought' => (hues) => hues.coral,
  _ => (hues) => hues.violet,
};

/// Lines that part the one above them, a step in from it.
class _Within extends StatelessWidget {
  const _Within({required this.children, this.title});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsetsDirectional.only(start: Space.four),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (title case final words?)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Text(
              words,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
        ...children,
      ],
    ),
  );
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
    this.first,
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

  /// Which of them the reader pressed; the first where nobody chose.
  final String? first;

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
          start: {'part': first ?? of.first},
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
