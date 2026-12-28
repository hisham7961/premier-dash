/// The whole company as it stood on a day: who it was, who owned it, who could sign for it, its
/// capital, where it worked and what it was registered for.
///
/// It is what the record says today about that day. The day stands in the title for as long as the
/// page is read, and nothing on it can be changed. What is only known for today, the duties and the
/// figures, is not on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_behind.dart';
import 'company_pieces.dart';
import 'company_signers.dart' show signerRow;
import 'company_words.dart';
import 'paper_pieces.dart';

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
            Text(isolated(_desk.name(strings)), style: Theme.of(context).textTheme.bodyMedium),
            DayField(
              label: strings('legal.onADay.day'),
              value: day,
              hint: day == null ? strings('legal.onADay.choose') : null,
              to: DateTime.parse('${todayHere()}T00:00:00Z'),
              required: true,
              onChanged: (on) => setState(() => _day = on ?? _day),
            ),
            if (isToCome)
              StateBlock(
                state: LoadState.empty,
                title: strings('legal.onADay.notYet'),
                body: strings('legal.onADay.notYetBody'),
              )
            else if (day == null)
              AsyncSection<Json>(
                load: _desk.record.timeline,
                rows: 2,
                builder: (context, timeline) =>
                    _Turning(timeline, onChosen: (on) => setState(() => _day = on)),
              )
            else
              AsyncSection<_Day>(
                key: ValueKey(day),
                load: () => _load(day),
                rows: 6,
                builder: (context, read) => _ThatDay(_desk, day, read),
              ),
          ],
        ),
      ),
    );
  }
}

/// The days something happened to it, the latest first, to choose one of them.
class _Turning extends StatelessWidget {
  const _Turning(this.timeline, {required this.onChosen});

  /// The answer of `/legal/entities/{id}/timeline`.
  final Json timeline;
  final ValueChanged<String> onChosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final today = todayHere();
    final days = {
      for (final event in rowsOf(mapOf(timeline['data'])['events']))
        if (event['on'] case final String on when on.compareTo(today) <= 0) on,
    };
    if (days.isEmpty) return const SizedBox.shrink();

    return Panel(
      title: strings('legal.onADay.turning'),
      rows: [
        for (final on in days.take(8))
          PanelRow(
            onTap: () => onChosen(on),
            children: [
              Text(dayIn(strings, on) ?? on, style: Theme.of(context).textTheme.titleSmall),
            ],
          ),
      ],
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

  Panel _list(String title, List<RecordRow> rows, {String? empty, String? note}) => Panel(
    title: title,
    note: note,
    rows: [
      if (rows.isEmpty && empty != null) SaidInstead(empty),
      for (final row in rows) RecordFold(row),
    ],
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String heading(String part) => strings('legal.onADay.sections.$part');

    final owners = [
      if (read.ownership['withheld'] != true)
        for (final one in rowsOf(read.ownership['classes'])) ...bySize(rowsOf(one['holders'])),
    ];
    final holding = read.kinds['shareholder'];
    final capital = [
      for (final one in rowsOf(read.capital['classes']))
        if (mapOrNull(one['record']) case final fact?)
          if (read.kinds['${fact['fact_key']}'] case final kind?)
            factRow(strings, fact, kind, day: day),
    ];
    final unsaid = _unsaid(strings);
    final year = _year(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Said again under the title, in words: an earlier day read as today is the one mistake to
        // keep a reader from.
        NoteBox(
          tone: Urgency.warning,
          lines: [
            strings('legal.onADay.band', {'on': dayIn(strings, day)}),
            ?_notThere(strings),
          ],
        ),
        Panel(
          title: heading('identity'),
          rows: [
            PanelRow(
              children: [
                if (_standing(strings) case final standing?)
                  Fact(strings('legal.governance.standing'), standing),
                for (final line in particulars(strings, _entity))
                  if (line.value case final value? when value.isNotEmpty)
                    Fact(line.label, isolated(value)),
              ],
            ),
            for (final row in _part(strings, 'identity')) RecordFold(row),
          ],
        ),
        HoldingsPanel(
          read.ownership,
          title: heading('ownership'),
          unknown: strings('legal.onADay.ownersUnknown'),
          rows: [
            if (holding != null)
              for (final fact in owners) RecordFold(factRow(strings, fact, holding, day: day)),
          ],
        ),
        BehindOwners(desk, read.ownership),
        if (_facts(strings, rowsOf(_section('ownership')['facts'])) case final rows
            when rows.isNotEmpty)
          _list(strings('legal.onADay.beneficial'), rows),
        _list(heading('signing'), [
          for (final one in read.signers)
            if (one['state'] == 'in_force') signerRow(strings, one),
        ], empty: strings('legal.onADay.nobodySigned')),
        _list(heading('capital'), capital, empty: strings('legal.onADay.noCapital')),
        for (final part in _parts)
          if (_part(strings, part) case final rows
              when rows.isNotEmpty || (part == 'tax' && year != null))
            _list(heading(part), rows, note: part == 'tax' ? year : null),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            for (final note in [
              if (unsaid.isNotEmpty)
                strings('legal.onADay.unsaid', {'what': formatsOf(context).list(unsaid)}),
              strings('legal.onADay.basis'),
              strings('legal.onADay.leftOut'),
            ])
              ProseText(
                note,
                style: theme.textTheme.bodySmall?.copyWith(color: PremierColors.of(context).muted),
              ),
          ],
        ),
      ],
    );
  }
}
