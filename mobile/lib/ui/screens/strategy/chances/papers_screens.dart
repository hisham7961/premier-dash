/// The feasibility papers of a company, and one of them: what it lacks and whether what was asked is met
/// first, then the ways beside one another, the money of one of them, and everything it takes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../parts/coded.dart';
import '../parts/listing.dart';
import '../parts/nothing_yet.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'chance_desk.dart';
import 'paper_lead.dart';
import 'paper_parts.dart';
import 'papers_lead.dart';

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

      return [
        AsyncSection<Json>(
          shape: const LeadShape(),
          load: () => desk.repository.papers(const {}, 1),
          builder: (context, answer) => _Papers(desk, answer, start: start),
        ),
      ];
    },
  );
}

class _Papers extends StatelessWidget {
  const _Papers(this.desk, this.answer, {required this.start});

  final ChanceDesk desk;

  /// The first page of all of them, as nothing narrows it: what leads is made of it, and the list begins with it.
  final Json answer;
  final Map<String, String> start;

  String _t(String key) => desk.t('papers.$key');

  @override
  Widget build(BuildContext context) {
    final papers = rowsOf(answer['data']);
    final first = firstPaper(papers);
    final waiting = papers.where((one) => wordOf(one['review']) == 'waiting').length;
    final toPipeline = desk.tap(context, '/strategy/pipeline');
    // What is held back from this reader is said by the list; a register without a line has nothing to list.
    if (papers.isEmpty && mapOf(answer['meta'])['withheld'] != true) {
      return NothingYet(
        _t('none'),
        act: toPipeline == null
            ? null
            : Act(_t('toPipeline'), kind: ActKind.main, onPressed: toPipeline),
      );
    }
    Widget lead(Cuts? grip) => PapersInTime(papers, desk: desk, first: first, grip: grip);
    Widget next(Cuts? grip) =>
        PaperToRead(first!, desk: desk, others: waiting > 1 ? waiting - 1 : 0, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (papers.isNotEmpty)
          if (first == null)
            lead(null)
          else if (Gripping.isFor(context))
            Gripping(above: lead, below: next, share: 0.57)
          else ...[
            lead(null),
            next(null),
          ],
        CenterList(
          key: ObjectKey(answer),
          title: _t('title'),
          start: start,
          filters: [
            FormAsk.choice('state', _t('state'), [
              for (final state in const ['draft', 'waiting', 'approved'])
                (state, _t('states.$state'), null),
            ]),
          ],
          ask: (filters, page) async =>
              filters.isEmpty && page == 1 ? answer : await desk.repository.papers(filters, page),
          none: (_, {required isNarrowed}) =>
              nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: _t('none')),
          notes: (answer) => [
            if (mapOf(answer['meta'])['withheld'] == true)
              desk.strings('strategy.parts.region.withheld'),
          ],
          row: (one) => PaperRow(desk, one),
          together: (rows, _) => PaperRows(rows, desk: desk),
        ),
        if (toPipeline case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(_t('toPipeline'), onPressed: open),
          ),
      ],
    );
  }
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

class _Paper extends StatefulWidget {
  const _Paper(this.desk, this.one);

  final ChanceDesk desk;
  final Json one;

  @override
  State<_Paper> createState() => _PaperState();
}

class _PaperState extends State<_Paper> {
  /// The key of the way whose money is asked for. The one that was chosen otherwise.
  Object? _picked;

  ChanceDesk get desk => widget.desk;
  Json get one => widget.one;

  Json get _shown => mapOf(one['shown']);
  Json get _content => mapOf(_shown['content']);
  Json get _worked => mapOf(mapOf(_shown['figures'])['alternatives']);
  List<Json> get _ways => rowsOf(_content['alternatives']);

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
    final versions = rowsOf(one['versions']);
    final isNewest = versions.isEmpty || _shown['version'] == versions.first['version'];
    final chosen = _ways.where((way) => way['is_chosen'] == true).firstOrNull;
    final withFigures = [
      for (final way in _ways)
        if (_worked[way['key']] != null) way,
    ];
    final shown =
        withFigures.where((way) => way['key'] == _picked).firstOrNull ??
        withFigures.where((way) => way['is_chosen'] == true).firstOrNull ??
        withFigures.firstOrNull;
    Widget lead(Cuts? grip) =>
        PaperOutcome(one, desk: desk, chosen: mapOrNull(_worked[chosen?['key']]), grip: grip);
    Widget stands(Cuts? grip) => PaperStanding(
      one,
      desk: desk,
      isNewest: isNewest,
      person: _person(_content['responsible_id']),
      grip: grip,
    );
    final summary = _content['summary'];

    return Sides([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: stands, share: 0.57)
      else ...[
        lead(null),
        stands(null),
      ],
      if (summary is String && summary.isNotEmpty)
        Aside(Tile(title: desk.t('phone.paper.summary'), child: ProseText(isolated(summary)))),
      PaperWays(
        _ways,
        worked: _worked,
        shown: shown,
        onShow: (way) => setState(() => _picked = way['key']),
        desk: desk,
      ),
      if (shown != null)
        Aside(
          PaperBehind(key: ValueKey(shown['key']), shown, mapOf(_worked[shown['key']]), desk: desk),
        ),
      Aside(PaperTakes(_shown, desk: desk, person: _person)),
      Aside(PaperKept(one, desk: desk)),
    ]);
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
