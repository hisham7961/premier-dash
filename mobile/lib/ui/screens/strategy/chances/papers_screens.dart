/// The feasibility papers of a company, and one of them: what it lacks and whether what was asked is met
/// first, then the ways beside one another, the money of one of them, and everything it takes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../parts/compare.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/listing.dart';
import '../parts/project.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard;
import '../parts/statement.dart' show EvidenceList;
import '../strategy_page.dart';
import 'chance_desk.dart';

/// Every paper of the company, whatever it is about. One that lacks something recommends nothing.
class PapersScreen extends StatelessWidget {
  const PapersScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.papers',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = ChanceDesk(
        strings: Strings.of(context),
        auth: auth,
        filters: filters,
        repository: ChancesRepository(subject.desk),
      );
      String t(String key) => desk.t('papers.$key');

      return [
        ProseText(t('subtitle')),
        CenterList(
          title: t('title'),
          start: start,
          filters: [
            FormAsk.choice('state', t('state'), [
              for (final state in const ['draft', 'waiting', 'approved'])
                (state, t('states.$state'), null),
            ]),
          ],
          ask: desk.repository.papers,
          none: (_, {required isNarrowed}) =>
              nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: t('none')),
          notes: (answer) => [
            if (mapOf(answer['meta'])['withheld'] == true)
              desk.strings('strategy.parts.region.withheld'),
          ],
          row: (one) => PaperRow(desk, one),
        ),
        if (desk.tap(context, '/strategy/pipeline') case final open?)
          LinkLine(t('toPipeline'), open),
      ];
    },
  );
}

class PaperScreen extends StatelessWidget {
  const PaperScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.version,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// An earlier version somebody opened. The newest otherwise.
  final int? version;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.paper',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = ChancesRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.paper(id, version),
          builder: (context, one) => _Paper(
            ChanceDesk(
              strings: Strings.of(context),
              auth: auth,
              filters: filters,
              repository: repository,
            ),
            one,
          ),
        ),
      ];
    },
  );
}

class _Paper extends StatelessWidget {
  const _Paper(this.desk, this.one);

  final ChanceDesk desk;
  final Json one;

  Json get _shown => mapOf(one['shown']);
  Json get _content => mapOf(_shown['content']);
  Json get _worked => mapOf(mapOf(_shown['figures'])['alternatives']);
  List<Json> get _ways => rowsOf(_content['alternatives']);
  List<Json> get _versions => rowsOf(one['versions']);

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  /// The name of somebody the paper gives something to. Null where nobody has it.
  String? _person(Object? id) => id == null
      ? null
      : switch (rowsOf(_shown['people']).where((one) => '${one['id']}' == '$id').firstOrNull) {
          final person? => named(person['name']),
          // One who is not among the people of the paper is not known, and is not nobody.
          null => desk.notKnown,
        };

  @override
  Widget build(BuildContext context) {
    final opportunity = mapOrNull(one['opportunity']);
    final isNewest = _versions.isEmpty || _shown['version'] == _versions.first['version'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (one['out_of_date'] != null)
          NoteBox(tone: Urgency.warning, lines: [?sentenceOf(desk.strings, one['out_of_date'])]),
        if (!isNewest)
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                ProseText(_t('older', {'n': desk.count(_shown['version'])})),
                if (desk.tap(context, '/strategy/papers/${one['id']}') case final open?)
                  LinkLine(_t('toNewest'), open),
              ],
            ),
          ),
        _outcome(context, opportunity),
        _criteria(),
        _beside(),
        if (_ways.where((way) => _worked[way['key']] != null).toList() case final ways)
          if (ways.isEmpty)
            SectionCard(title: _t('money'), child: ProseText(_t('noMoney')))
          else
            _Money(desk, ways, _worked),
        _capacity(),
        ..._law(context),
        _steps(),
        ..._risks(),
        _measures(),
        EvidenceList(mapOrNull(_shown['evidence'])),
        _versionsOf(context),
        if (desk.mayPrepare) _Quiet(desk.t('phone.papersOnTheWeb')),
      ],
    );
  }

  /// What it lacks stands before anything else: while something is lacking nothing is recommended.
  Widget _outcome(BuildContext context, Json? opportunity) {
    final (verdict, gaps) = (mapOf(_shown['verdict']), mapOf(_shown['gaps']));
    final facts = <(String, String?)>[
      ('budget', desk.sum(_content['budget'])),
      ('responsible', _person(_content['responsible_id'])),
      ('until', _content['until'] == null ? null : desk.day(_content['until'])),
    ];

    return SectionCard(
      title: isolated('${one['name']}'),
      subtitle: opportunity == null ? null : isolated(desk.title(opportunity)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          SaidLines(gaps['rows'], title: _t('lacks'), isInTheWay: true),
          if (gaps['withheld'] == true || verdict['withheld'] == true)
            const RegionNotes(isWithheld: true),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              desk.chip(verdict),
              if (_shown['review'] != null) desk.chip(_shown['review']),
            ],
          ),
          SaidLines(verdict['because']),
          if (_content['summary'] case final String summary) ProseText(isolated(summary)),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(
                _t('needed'),
                value: desk.sum(mapOf(_shown['figures'])['needed']) ?? _t('notWorkedOut'),
              ),
              ProseText(_t('neededNote'), style: Theme.of(context).textTheme.bodySmall),
              for (final (label, value) in facts)
                if (value != null) FactRow(_t(label), value: value),
            ],
          ),
          SaidLines(_shown['about'], isQuiet: true),
          if (opportunity != null)
            if (desk.tap(context, '/strategy/pipeline/${opportunity['id']}?tab=money')
                case final open?)
              LinkLine(_t('toOpportunity'), open),
        ],
      ),
    );
  }

  /// What was asked of it, each in its own measure, and whether it is met by the figures of the chosen way.
  Widget _criteria() {
    final chosen = _ways.where((way) => way['is_chosen'] == true).firstOrNull;
    final currency = mapOf(_worked[chosen?['key']])['currency'];
    final rows = rowsOf(_shown['criteria']);
    if (rows.isEmpty) return const SizedBox.shrink();

    return RowsCard(
      title: _t('criteria.measure'),
      rows: [
        for (final its in rows)
          RowTile(
            title: sentenceOf(desk.strings, its['label']) ?? '',
            chips: [
              switch (its['is_met']) {
                true => StateChip(_t('isMet'), Signal.positive),
                false => StateChip(_t('isNotMet'), Signal.danger),
                _ => StateChip(_t('metUnknown'), Signal.none),
              },
            ],
            children: [
              FactRow(
                _t('criteria.asked'),
                value: desk.formats.facts([
                  for (final bound in const ['at_least', 'at_most'])
                    if (desk.comesTo(its['measure'], its[bound], currency) case final value?)
                      _t(bound, {'value': value}),
                ]),
              ),
              FactRow(
                _t('criteria.came'),
                value:
                    desk.comesTo(its['measure'], its['came_to'], currency) ??
                    _t(switch (its['is_met']) {
                      null => 'notWorkedOut',
                      true => 'neverOut',
                      _ => 'never',
                    }),
                quiet: its['came_to'] == null,
              ),
            ],
          ),
      ],
    );
  }

  /// Every way beside the others, doing nothing among them. None is put before another: which was chosen is
  /// said, and by which figures.
  Widget _beside() {
    const figures = [
      ('net_cash', MetricKind.money),
      ('lowest_cash', MetricKind.money),
      ('payback_months', MetricKind.count),
      ('npv', MetricKind.money),
      ('irr', MetricKind.percent),
      ('roi', MetricKind.percent),
      ('profit', MetricKind.money),
    ];
    Json figuresOf(Json way) =>
        mapOf(mapOf(mapOf(mapOf(_worked[way['key']])['cases'])['base'])['figures']);
    final has = _ways.any((way) => figuresOf(way)['net_cash'] != null);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        _Title(_t('ways'), note: _t(has ? 'waysNote' : 'waysNoFigures')),
        CompareCards(
          items: [
            for (final way in _ways)
              Compared(
                title: '${way['title']}',
                subtitle: way['is_chosen'] == true ? _t('chosen') : null,
                lines: [
                  ComparedLine(_t('what'), value: ProseText(named(way['what']))),
                  if (has)
                    ComparedLine(_t('terms'), value: ProseText(_terms(way) ?? _t('noFigures'))),
                  if (_worked[way['key']] != null)
                    for (final (key, kind) in figures)
                      ComparedLine(
                        desk.strings('strategy.parts.project.figures.$key'),
                        value: MetricText(Metric.from(figuresOf(way)[key]), kind: kind),
                        note: figureNotes([
                          (key, Metric.from(figuresOf(way)[key])),
                        ], desk.strings).firstOrNull?.text,
                      ),
                ],
              ),
          ],
        ),
      ],
    );
  }

  /// Over which months and in which currency a way is told: two that differ in them are not alike.
  String? _terms(Json way) {
    final its = mapOrNull(_worked[way['key']]);
    if (its == null) return null;
    final months = (its['months'] as num?)?.toInt() ?? 0;

    return desk.many('paper.overMonths', months, {
      'from': desk.day(its['starts_on']),
      'currency': named(its['currency']),
    });
  }

  Widget _capacity() => RowsCard(
    title: _t('capacity.title'),
    empty: _t('capacity.none'),
    rows: [
      for (final its in rowsOf(_content['capacity']))
        RowTile(
          title: isolated('${its['what']}'),
          chips: [
            switch (its['is_enough']) {
              true => StateChip(_t('capacity.enough'), Signal.positive),
              false => StateChip(_t('capacity.short'), Signal.danger),
              _ => StateChip(_t('capacity.notKnown'), Signal.none),
            },
          ],
          lines: [
            for (final key in const ['needs', 'has'])
              desk.says(_t('capacity.$key'), its[key] == null ? desk.notKnown : named(its[key])),
          ],
        ),
    ],
  );

  List<Widget> _law(BuildContext context) {
    final (law, tax) = (mapOf(_shown['law']), mapOrNull(_content['tax']));

    return [
      if (law['withheld'] == true)
        SectionCard(title: _t('law'), child: ProseText(_t('lawWithheld')))
      else
        LawCard(
          law,
          title: law['country'] == null
              ? _t('law')
              : desk.t('basis.lawOf', {'country': desk.country(law['country'])}),
          opens: (link) => link == null ? null : desk.tap(context, link),
        ),
      _Quiet(_t('lawNote')),
      SectionCard(
        title: _t('tax'),
        child: tax == null
            ? ProseText(_t('noTax'))
            : Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 8,
                children: [
                  switch (tax['is_settled']) {
                    true => StateChip(_t('taxSettled'), Signal.positive),
                    false => StateChip(_t('taxOpen'), Signal.warning),
                    _ => StateChip(_t('taxUnknown'), Signal.warning),
                  },
                  if (tax['text'] case final String text) ProseText(isolated(text)),
                ],
              ),
      ),
    ];
  }

  Widget _steps() => RowsCard(
    title: _t('roadmap.title'),
    empty: _t('roadmap.none'),
    rows: [
      for (final its in rowsOf(_content['roadmap']))
        RowTile(
          title: isolated('${its['what']}'),
          lines: [
            if ((its['starts_on'], its['ends_on']) case (final start?, final end?))
              daysNamed(desk.strings, {'start': start, 'end': end})
            else if ((its['starts_on'] ?? its['ends_on']) case final day?)
              desk.day(day),
            _person(its['person_id']) ?? _t('roadmap.nobody'),
            if (its['done_when'] case final done?) desk.says(_t('roadmap.done'), named(done)),
          ],
        ),
    ],
  );

  List<Widget> _risks() => [
    RowsCard(
      title: _t('risks'),
      empty: _t('noRisks'),
      rows: [
        for (final risk in rowsOf(_content['risks']))
          RowTile(
            title: isolated('${risk['what']}'),
            chips: [
              StateChip(desk.t('says.risk.${risk['level']}'), switch (risk['level']) {
                'high' => Signal.danger,
                'medium' => Signal.warning,
                _ => Signal.none,
              }),
            ],
            lines: [
              risk['answer'] == null
                  ? _t('noAnswer')
                  : _t('answer', {'what': named(risk['answer'])}),
            ],
          ),
      ],
    ),
    SectionCard(
      title: _t('stops'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          if (listOf(_content['stops']).isEmpty) ProseText(_t('noStops')),
          for (final stop in listOf(_content['stops'])) ProseText(isolated('$stop')),
        ],
      ),
    ),
  ];

  Widget _measures() => RowsCard(
    title: _t('measures'),
    note: _t('measuresNote'),
    empty: _t('noMeasures'),
    rows: [
      for (final its in rowsOf(_content['measures']))
        RowTile(
          title: isolated('${its['name']}'),
          lines: [
            desk.many(
              'work.${its['metric'] == null ? 'byHand' : 'byItself'}',
              int.tryParse('${its['over_days']}') ?? 0,
            ),
            for (final point in rowsOf(its['checkpoints']))
              _t('checkpoint', {
                'day': desk.day(point['on']),
                for (final key in const ['expected', 'low', 'high'])
                  key: desk.measured(point[key], its['currency']) ?? desk.notKnown,
              }),
          ],
        ),
    ],
  );

  Widget _versionsOf(BuildContext context) {
    final mayTake = desk.may('strategy.export') && desk.may('reports.export');
    final version = _shown['version'];

    return RowsCard(
      title: _t('versions.title'),
      note: _t('versions.note'),
      most: 5,
      rows: [
        for (final its in _versions)
          RowTile(
            title: _t('versions.one', {'n': desk.count(its['version'])}),
            chips: [if (its['review'] != null) desk.chip(its['review'])],
            lines: [
              its['by'] == null
                  ? desk.time(its['written_on'])
                  : _t('versions.by', {
                      'name': named(its['by']),
                      'when': desk.time(its['written_on']),
                    }),
              if (its['version'] == version) _t('versions.shown'),
            ],
            onTap: its['version'] == version
                ? null
                : desk.tap(context, '/strategy/papers/${one['id']}?version=${its['version']}'),
          ),
      ],
      foot: [
        if (mayTake)
          ActBar(
            firm: false,
            others: [
              for (final format in const ['pdf', 'xlsx'])
                PageAct(_t('versions.as.$format'), (page) => _take(page, version, format)),
            ],
          ),
      ],
    );
  }

  /// Made by the server from what this reader is shown, and handed to the phone to open or keep.
  Future<String?> _take(BuildContext page, Object? version, String format) async {
    final made = await desk.repository.makeFile(idOf(one['id']), idOf(version), format);
    if (page.mounted) {
      await shareDownload(
        page,
        desk.auth,
        '/exports/download/${Uri.parse('${made['download_url']}').pathSegments.lastOrNull}',
        '${one['name']}.$format',
      );
    }

    return null;
  }
}

/// What is said beside something and is not the thing itself.
class _Quiet extends StatelessWidget {
  const _Quiet(this.words);

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}

class _Title extends StatelessWidget {
  const _Title(this.title, {this.note});

  final String title;
  final String? note;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 2,
    children: [
      Semantics(
        header: true,
        child: ProseText(title, style: Theme.of(context).textTheme.titleMedium),
      ),
      if (note case final words?) ProseText(words, style: Theme.of(context).textTheme.bodySmall),
    ],
  );
}

/// The money of one way: three cases, the cash month by month, and every line it is made of. A month in
/// which an amount is not known has no sum, and that is no nought.
class _Money extends StatefulWidget {
  const _Money(this.desk, this.ways, this.worked);

  final ChanceDesk desk;

  /// Those that have figures.
  final List<Json> ways;
  final Json worked;

  @override
  State<_Money> createState() => _MoneyState();
}

class _MoneyState extends State<_Money> {
  Object? _picked;

  ChanceDesk get _desk => widget.desk;

  Json get _way =>
      widget.ways.where((way) => way['key'] == _picked).firstOrNull ??
      widget.ways.where((way) => way['is_chosen'] == true).firstOrNull ??
      widget.ways.first;

  String _t(String key, [Map<String, Object?>? args]) => _desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final way = _way;
    final figures = mapOf(widget.worked[way['key']]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Title(_t('money'), note: _t('moneyNote')),
        if (widget.ways.length > 1)
          CenterTabs(
            tabs: [for (final one in widget.ways) ('${one['key']}', isolated('${one['title']}'))],
            value: '${way['key']}',
            onChanged: (key) => setState(() => _picked = key),
          ),
        ProjectFigures(figures, key: ValueKey(way['key'])),
        ProjectCash(figures, title: _t('cashTitle'), how: [_t('cashHow'), _t('cashEstimate')]),
        SectionCard(child: _months(figures)),
        RowsCard(
          title: _t('lines.title'),
          most: 15,
          rows: [
            for (final line in rowsOf(mapOf(way['plan'])['lines']))
              RowTile(
                title: isolated('${line['name']}'),
                chips: [
                  StateChip(
                    _desk.strings('strategy.parts.project.bases.${line['basis']}'),
                    switch (line['basis']) {
                      'verified' => Signal.positive,
                      'assumed' => Signal.warning,
                      _ => Signal.info,
                    },
                  ),
                ],
                lines: [
                  _desk.strings('strategy.parts.project.kinds.${line['kind']}'),
                  spanOf(_desk, line),
                  line['source'] == null
                      ? _t('lines.noSource')
                      : _desk.says(_t('lines.source'), named(line['source'])),
                ],
              ),
          ],
        ),
      ],
    );
  }

  Widget _months(Json figures) {
    final months = rowsOf(mapOf(mapOf(figures['cases'])['base'])['months']);
    String said(Object? amount) => _desk.amount(amount, figures['currency']) ?? _desk.notKnown;
    // Costs that hold one unknown amount have no sum.
    String? costs(Json month) => added(month['variable_cost'], month['fixed_cost']);

    return Folded(
      title: _t('months.title'),
      bare: true,
      children: [
        ProseText(_t('months.note'), style: Theme.of(context).textTheme.bodySmall),
        for (final month in months) ...[
          const Divider(),
          ProseText(
            month['month'] == null
                ? _t('months.begin')
                : isolated(_desk.formats.bucket(month['month'] as String?, 'month')),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          for (final key in const ['revenue', 'costs', 'profit', 'cash', 'cash_so_far'])
            FactRow(_t('months.$key'), value: said(key == 'costs' ? costs(month) : month[key])),
        ],
      ],
    );
  }
}

/// Two amounts together, exactly as they are written. Null where one of them is not known.
String? added(Object? one, Object? other) {
  if (Decimal.tryParse('$one') == null || Decimal.tryParse('$other') == null) return null;

  final places = [placesOf(one), placesOf(other)].reduce((a, b) => a > b ? a : b);
  BigInt whole(Object? amount) =>
      BigInt.parse('$amount'.replaceFirst('.', '') + '0' * (places - placesOf(amount)));
  final sum = whole(one) + whole(other);
  final digits = '${sum.abs()}'.padLeft(places + 1, '0');
  final at = digits.length - places;

  return '${sum.isNegative ? '-' : ''}${digits.substring(0, at)}'
      '${places == 0 ? '' : '.${digits.substring(at)}'}';
}

/// The months of a line of a plan in one sentence: once, each alike, or as many as there are. They are
/// written one by one (`amounts`, a list from month nought on or by the number of the month) or as one
/// `amount` `from` one month `to` another, which can change on the way.
String spanOf(ChanceDesk desk, Json line) {
  String t(String key, [Map<String, Object?>? args]) => desk.t('paper.lines.$key', args);
  String said(Object? amount) => desk.amount(amount, line['currency']) ?? desk.notKnown;
  final all = line['amounts'];
  if (all == null) {
    final (from, to) = (int.tryParse('${line['from']}'), int.tryParse('${line['to']}'));
    final sum = said(line['amount']);
    if (from == null || (from == 0 && to == 0)) return t('atOnce', {'sum': sum});
    if (to == null || from == to) return t('once', {'sum': sum, 'n': desk.count(from)});
    final each = t('each', {'sum': sum, 'from': desk.count(from), 'to': desk.count(to)});
    if ((num.tryParse('${line['change_percent']}') ?? 0) == 0) return each;
    final every = int.tryParse('${line['change_every'] ?? 1}') ?? 1;

    return '$each. ${desk.many('paper.lines.changes', every, {'percent': desk.count(line['change_percent'])})}';
  }
  final months = {
    if (all is List)
      for (final (index, amount) in all.indexed) index: amount
    else
      for (final MapEntry(:key, :value) in mapOf(all).entries) int.parse(key): value,
  };
  bool isKnown(Object? amount) => amount != null && '$amount'.isNotEmpty;
  // A month that is written as nought has nothing in it; one that is empty is not known.
  final told = [
    for (final at in months.keys.toList()..sort())
      if ('${months[at]}' != '0') at,
  ];
  if (told.isEmpty) return said(months.isEmpty ? null : '0');
  final (first, last) = (told.first, told.last);
  final isOne =
      last - first + 1 == told.length && {for (final at in told) '${months[at]}'}.length == 1;
  if (!isOne) {
    final reach = months.keys;
    final low = reach.reduce((one, other) => one < other ? one : other);
    final high = reach.reduce((one, other) => one > other ? one : other);
    final unknown = high - low + 1 - months.values.where(isKnown).length;

    return [
      desk.many('paper.lines.differs', told.length),
      if (unknown > 0) desk.many('paper.lines.unknown', unknown),
    ].join('. ');
  }
  final sum = said(isKnown(months[first]) ? months[first] : null);
  if (first == 0 && last == 0) return t('atOnce', {'sum': sum});

  return first == last
      ? t('once', {'sum': sum, 'n': desk.count(first)})
      : t('each', {'sum': sum, 'from': desk.count(first), 'to': desk.count(last)});
}
