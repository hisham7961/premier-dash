/// The whole company as it stood on a day: who it was, who owned it, who could sign for it, its
/// capital, where it worked and what it was registered for.
///
/// It is what the record says today about that day. The day stands in the title for as long as the
/// page is read, and nothing on it can be changed. What is only known for today, the duties and the
/// figures, is not on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_behind.dart';
import 'company_owners.dart';
import 'company_pieces.dart';
import 'company_signers.dart' show signerRow;
import 'company_words.dart';
import 'paper_pieces.dart' show HeldTogether;

/// The parts of the record in the order they are read, after who it was, who owned it, who could
/// sign and its capital.
const _parts = ['people', 'presence', 'activities', 'registrations', 'licences', 'tax', 'money'];

/// The kinds that stand in a register of their own on this page.
const _elsewhere = {'shareholder', 'share_capital'};

typedef _Day = ({
  Json twin,
  Json ownership,
  Json capital,
  List<Json> signers,
  Map<String, Json> kinds,
});

class CompanyDayScreen extends StatefulWidget {
  const CompanyDayScreen({super.key, required this.desk, this.day});

  final CompanyDesk desk;

  /// Written `2026-03-31`. Without one the page asks for it.
  final String? day;

  @override
  State<CompanyDayScreen> createState() => _CompanyDayScreenState();
}

class _CompanyDayScreenState extends State<CompanyDayScreen> {
  late String? _day = widget.day;

  CompanyDesk get _desk => widget.desk;

  Future<_Day> _load(String day) async {
    final record = _desk.record;
    final (twin, ownership, capital, signers, kinds) = (
      record.twin(on: day),
      record.ownership(on: day),
      record.capital(on: day),
      record.authorities(on: day),
      record.kinds(),
    );
    await Future.wait([twin, ownership, capital, signers, kinds]);

    return (
      twin: await twin,
      ownership: await ownership,
      capital: await capital,
      signers: await signers,
      kinds: {for (final kind in rowsOf((await kinds)['data'])) '${kind['key']}': kind},
    );
  }

  Future<void> _choose() async {
    final strings = Strings.of(context);
    final last = DateTime.parse('${todayHere()}T00:00:00Z');
    final opensOn = DateTime.tryParse('${_day}T00:00:00Z');
    final chosen = await pickDay(
      context,
      opensOn: opensOn == null || opensOn.isAfter(last) ? last : opensOn,
      first: DateTime.utc(1900),
      last: last,
      title: strings('legal.onADay.link'),
    );
    if (chosen != null && mounted) setState(() => _day = isoDay(chosen));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final day = _day;
    final isToCome = day != null && day.compareTo(todayHere()) > 0;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(
          day == null
              ? strings('legal.onADay.link')
              : strings('legal.onADay.subtitle', {'on': dayIn(strings, day)}),
        ),
      ),
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(
              isolated(_desk.name(strings)),
              style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: ScopePick(
                label: strings('legal.onADay.day'),
                value: dayIn(strings, day) ?? strings('legal.letter.deadline.set'),
                sign: Signs.calendar,
                onTap: _choose,
              ),
            ),
            if (isToCome)
              Tile(
                child: Blank(
                  title: strings('legal.onADay.notYet'),
                  body: strings('legal.onADay.notYetBody'),
                ),
              )
            else if (day == null)
              AsyncSection<Json>(
                load: _desk.record.timeline,
                rows: 2,
                builder: (context, timeline) =>
                    _Turning(_desk, timeline, onChosen: (on) => setState(() => _day = on)),
              )
            else
              AsyncSection<_Day>(
                key: ValueKey(day),
                load: () => _load(day),
                rows: 6,
                panel: true,
                builder: (context, read) => _ThatDay(_desk, day, read),
              ),
          ],
        ),
      ),
    );
  }
}

/// The days something happened to it over its whole life, the latest first, to choose one of them.
class _Turning extends StatelessWidget {
  const _Turning(this.desk, this.timeline, {required this.onChosen});

  final CompanyDesk desk;

  /// The answer of `/legal/entities/{id}/timeline`.
  final Json timeline;
  final ValueChanged<String> onChosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final today = todayHere();
    final what = <String, List<String>>{};
    for (final event in rowsOf(mapOf(timeline['data'])['events'])) {
      final on = event['on'];
      if (on is! String || on.compareTo(today) > 0) continue;
      final isHidden = event['masked'] == true || event['withheld'] == true;
      what
          .putIfAbsent(on, () => [])
          .add(
            isolated(
              (isHidden ? null : inLanguage(strings, event['title'], event['title_ar'])) ??
                  nameOf(strings, event) ??
                  '',
            ),
          );
    }
    if (what.isEmpty) {
      return Tile(
        child: Blank(
          title: strings('legal.timeline.none'),
          body: strings('legal.onADay.choose'),
          sign: Signs.calendar,
        ),
      );
    }

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) {
          final days = [for (final on in what.keys) DateTime.parse(on)]..sort();
          final formed = DateTime.tryParse('${desk.company['formation_date']}');
          final from = formed != null && formed.isBefore(days.first) ? formed : days.first;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Headline(strings('legal.onADay.turning'), about: strings('legal.onADay.choose')),
              const SizedBox(height: Space.five),
              InHue(
                (hues) => hues.sky,
                child: LifeLine(
                  from: from,
                  to: Formats.toBusiness(DateTime.now()),
                  happened: days,
                  starts: dayIn(strings, isoDay(from))!,
                  ends: strings('legal.shared.today'),
                ),
              ),
              const SizedBox(height: Space.two),
              ShortList(first: 8, [
                for (final MapEntry(key: on, value: names) in what.entries)
                  EntryRow(
                    name: dayIn(strings, on) ?? on,
                    about: formatsOf(context).list(names),
                    goesOn: true,
                    onTap: () => onChosen(on),
                  ),
              ]),
            ],
          );
        },
      ),
    );
  }
}

/// What the record says of that day. Everything on it is there to be read.
class _ThatDay extends StatelessWidget {
  const _ThatDay(this.desk, this.day, this.read);

  final CompanyDesk desk;
  final String day;
  final _Day read;

  Json get _entity => mapOf(read.twin['entity']);

  Json _section(String key) =>
      rowsOf(read.twin['sections'])
          .firstWhere((section) => section['key'] == key, orElse: () => const {});

  /// The facts that held that day, each with what kind of fact it is.
  List<RecordRow> _facts(Strings strings, List<Json> facts) => [
    for (final fact in facts)
      if (read.kinds['${fact['fact_key']}'] case final kind?
          when !_elsewhere.contains(fact['fact_key']))
        _named(strings, kind, factRow(strings, fact, kind, day: day)),
  ];

  static RecordRow _named(Strings strings, Json kind, RecordRow row) => RecordRow(
    record: row.record,
    name: row.name,
    standing: row.standing,
    about: together(strings, [nameOf(strings, kind), row.about]),
    aside: row.aside,
    lines: row.lines,
  );

  List<RecordRow> _part(Strings strings, String key) {
    final section = _section(key);

    return [
      for (final place in rowsOf(section['places'])) placeRow(strings, place, day: day),
      for (final one in rowsOf(section['registrations'])) registrationRow(strings, one),
      ..._facts(strings, rowsOf(section['facts'])),
    ];
  }

  /// Before it was formed and after it was dissolved there was no company to describe.
  String? _notThere(Strings strings) {
    final formed = _entity['formation_date'];
    final gone = desk.company['dissolution_date'];
    if (formed is String && formed.compareTo(day) > 0) {
      return strings('legal.onADay.notFormed', {'on': dayIn(strings, formed)});
    }

    return gone is String && gone.compareTo(day) < 0
        ? strings('legal.onADay.dissolved', {'on': dayIn(strings, gone)})
        : null;
  }

  /// Its standing that day. A company that was not there had none, and the page says so above.
  String? _standing(Strings strings) => _notThere(strings) != null
      ? null
      : strings(
          _entity['kind'] == 'planned'
              ? 'legal.entities.kind.planned'
              : 'legal.governance.entityStatus.${_entity['status']}',
        );

  String? _year(Strings strings) => switch (mapOrNull(_section('tax')['year'])) {
    null => null,
    {'from': final String from, 'to': final String to} => strings('legal.onADay.year', {
      'from': dayIn(strings, from),
      'to': dayIn(strings, to),
    }),
    // Why no year can be named for that day.
    final year => switch (textIn(strings, year)) {
      '' => null,
      final why => why,
    },
  };

  /// What nobody recorded for that day. It is unknown, and not a thing the company did without.
  List<String> _unsaid(Strings strings) => [
    for (final section in rowsOf(read.twin['sections']))
      for (final finding in rowsOf(section['findings']))
        if (finding['because'] == 'nothing_recorded') nameOf(strings, finding) ?? '',
  ];

  /// A part of that day as one row: what is in it by name, and each of them in full under it.
  Widget _folded(String title, List<RecordRow> rows, {String? note}) => FoldRow(
    name: title,
    about: {for (final row in rows) isolated(row.name)}.join('  ·  '),
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (note != null) ProseText(note, style: context.type.bodySmall),
        for (final row in rows) RecordFold(row),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String heading(String part) => strings('legal.onADay.sections.$part');

    final owners = [
      if (read.ownership['withheld'] != true)
        for (final one in rowsOf(read.ownership['classes'])) ...bySize(rowsOf(one['holders'])),
    ];
    final holding = read.kinds['shareholder'];
    final beneficial = _facts(strings, rowsOf(_section('ownership')['facts']));
    final capital = [
      for (final one in rowsOf(read.capital['classes']))
        if (mapOrNull(one['record']) case final fact?)
          if (read.kinds['${fact['fact_key']}'] case final kind?)
            factRow(strings, fact, kind, day: day),
    ];
    final signers = [
      for (final one in read.signers)
        if (one['state'] == 'in_force') signerRow(strings, one),
    ];
    final unsaid = _unsaid(strings);
    final year = _year(strings);
    Widget owned([Cuts? grip]) => HoldingsPanel(
      read.ownership,
      title: heading('ownership'),
      unknown: strings('legal.onADay.ownersUnknown'),
      block: (hues) => hues.orchid,
      grip: grip,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        HeldTogether(
          above: _lead,
          below: owned,
          beneath: [
            RowPanel(
              title: heading('signing'),
              children: [
                if (signers.isEmpty) SaidInstead(strings('legal.onADay.nobodySigned')),
                for (final row in signers) RecordFold(row),
              ],
            ),
          ],
        ),
        RowPanel(
          title: strings('legal.folder.detail'),
          children: [
            if (capital.isEmpty)
              EntryRow(name: heading('capital'), about: strings('legal.onADay.noCapital'))
            else
              _folded(heading('capital'), capital),
            if (holding != null && owners.isNotEmpty)
              _folded(heading('ownership'), [
                for (final fact in owners) factRow(strings, fact, holding, day: day),
              ]),
            if (beneficial.isNotEmpty) _folded(strings('legal.onADay.beneficial'), beneficial),
            if (_part(strings, 'identity') case final rows when rows.isNotEmpty)
              _folded(heading('identity'), rows),
            for (final part in _parts)
              if (_part(strings, part) case final rows
                  when rows.isNotEmpty || (part == 'tax' && year != null))
                _folded(heading(part), rows, note: part == 'tax' ? year : null),
          ],
        ),
        BehindOwners(desk, read.ownership),
        for (final note in [
          if (unsaid.isNotEmpty)
            strings('legal.onADay.unsaid', {'what': formatsOf(context).list(unsaid)}),
          strings('legal.onADay.basis'),
          strings('legal.onADay.leftOut'),
        ])
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.one),
            child: ProseText(
              note,
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ),
      ],
    );
  }

  /// How it stood that day over the time it has existed, and its particulars then.
  Widget _lead([Cuts? grip]) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final notThere = _notThere(strings);
        final facts = [
          for (final line in particulars(strings, _entity))
            if (line.value case final value? when value.isNotEmpty) (line.label, isolated(value)),
        ];
        // The one left over by the pairs stands beside the corner that is taken out.
        final isBeside = grip != null && facts.length > 2;
        final formed = DateTime.tryParse('${_entity['formation_date']}');
        final (on, now) = (DateTime.parse(day), Formats.toBusiness(DateTime.now()));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Said again under the title, in words: an earlier day read as today is the one mistake to
            // keep a reader from.
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                Icon(Signs.warning, size: 18, color: context.hues.amber.ink),
                Expanded(
                  child: ProseText(
                    strings('legal.onADay.band', {'on': dayIn(strings, day)}),
                    style: context.type.bodySmall,
                  ),
                ),
              ],
            ),
            const SizedBox(height: Space.four),
            Text(
              _standing(strings) ?? notThere ?? '',
              style: _standing(strings) == null
                  ? context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.3)
                  : FigureSize.lead.words(context),
            ),
            if (formed != null && formed.isBefore(on)) ...[
              const SizedBox(height: Space.four),
              InHue(
                (hues) => hues.sky,
                child: LifeLine(
                  from: formed,
                  to: now,
                  on: on,
                  starts: dayIn(strings, isoDay(formed))!,
                  ends: strings('legal.shared.today'),
                ),
              ),
            ],
            const SizedBox(height: Space.four),
            if (isBeside) ...[
              Pairs(facts.sublist(0, facts.length - 1)),
              const SizedBox(height: Space.three),
              AboveGrip(grip, child: Pairs([facts.last])),
            ] else ...[
              Pairs(facts),
              if (grip != null) AboveGrip(grip),
            ],
          ],
        );
      },
    ),
  );
}
