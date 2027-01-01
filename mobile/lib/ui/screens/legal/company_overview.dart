/// One company at a glance: what of it runs out first, what its record lacks, how each part of that record stands, what it owes
/// the authorities and what its books say.
///
/// What is missing is named and counted. A share of a list is not a measure of compliance, and none is given.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_day_screen.dart';
import 'company_life_screen.dart';
import 'company_owners.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart' show HeldTogether;
import 'law_pieces.dart' show IfAny;
import 'governance_screen.dart';
import 'legal_links.dart';

int _count(Json counts, String key) => ((counts[key] as num?) ?? 0).toInt();

class CompanyOverview extends StatelessWidget {
  const CompanyOverview(this.desk, this.twin, this.offered, {super.key, this.who, this.ask});

  final CompanyDesk desk;

  /// The answer of `/legal/entities/{id}/twin`.
  final Json twin;

  /// What the server calls a kind of place and of registration.
  final Json offered;

  /// Who it is, over what leads.
  final Widget? who;

  /// The way to ask about it.
  final Widget? ask;

  void _openPart(BuildContext context, String part, String title) => openPage<void>(
    context,
    CompanyPartScreen(desk: desk, part: part, title: title, onWritten: () => _again(context)),
  );

  /// Something was written on a page opened from here.
  Future<void> _again(BuildContext context) async {
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sections = rowsOf(twin['sections']);
    final ending = endingOf(strings, sections, today: '${twin['as_of']}');
    final ownership = sections.where((one) => one['key'] == 'ownership').firstOrNull;
    Widget lead([Cuts? grip]) => ending.isEmpty ? _held(context, grip) : _ends(ending, grip);
    Widget lacks([Cuts? grip]) => _Lacks(
      twin,
      grip: grip,
      mayWrite: desk.mayWrite,
      onOpen: (part, name) => _openPart(context, part, name),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        HeldTogether(
          above: lead,
          below: lacks,
          beneath: [
            if (mapOrNull(ownership?['register']) case final register?)
              HoldingsPanel(
                register,
                block: (hues) => hues.orchid,
                onOpen: (_) => _openPart(context, 'ownership', nameOf(strings, ownership) ?? ''),
              ),
          ],
        ),
        _parts(context, sections),
        _duties(context),
        ..._books(context),
        _Kinds(
          mapOf(twin['records']),
          offered,
          onOpen: (part) => _openPart(
            context,
            part,
            nameOf(strings, sections.where((one) => one['key'] == part).firstOrNull) ?? '',
          ),
        ),
      ],
    );
  }

  // ─── What leads ───

  Widget _foot(BuildContext context, Cuts? grip) => ConstrainedBox(
    constraints: BoxConstraints(minHeight: grip == null ? 0 : 48),
    child: FractionallySizedBox(
      widthFactor: grip == null ? 1 : 0.5,
      alignment: AlignmentDirectional.topStart,
      child: Align(
        alignment: AlignmentDirectional.topStart,
        // Room for its words on one line in the half that is left of the foot.
        child: OutlinedButtonTheme(
          data: OutlinedButtonThemeData(
            style: const ButtonStyle(
              padding: WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: Space.two + 2)),
            ).merge(OutlinedButtonTheme.of(context).style),
          ),
          child: ask ?? const SizedBox.shrink(),
        ),
      ),
    ),
  );

  Widget _ends(List<Ending> ending, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ?who,
          const SizedBox(height: Space.four),
          Headline(Strings.of(context)('legal.folder.endsFirst')),
          const SizedBox(height: Space.three),
          EndsDrawn(ending),
          const SizedBox(height: Space.two),
          _foot(context, grip),
        ],
      ),
    ),
  );

  /// Nothing on record has a last day, so how much of the record is there leads.
  Widget _held(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final record = mapOf(twin['record']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ?who,
            const SizedBox(height: Space.four),
            Headline(strings('legal.twin.lead')),
            const SizedBox(height: Space.three),
            // A record nothing is asked of has no share that is there.
            if (_count(record, 'asked') > 0) ...[
              Text(
                strings('legal.twin.papersOf', {
                  'with': formatsOf(context).count(_count(record, 'on_record')),
                  'all': formatsOf(context).count(_count(record, 'asked')),
                }),
                style: FigureSize.lead.words(context),
              ),
              const SizedBox(height: Space.three),
              AskedMarks(AskedMarks.of((count) => _count(record, count)), isLead: true),
            ],
            const SizedBox(height: Space.two),
            _foot(context, grip),
          ],
        );
      },
    ),
  );

  // ─── Its record ───

  Widget _parts(BuildContext context, List<Json> sections) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final evidence = mapOf(twin['evidence']);
    final proposed = _count(evidence, 'proposed_by_a_model');
    String of(String part) => strings('legal.twin.papersOf', {
      'with': formats.count(_count(evidence, part)),
      'all': formats.count(_count(evidence, 'recorded')),
    });

    return RowPanel(
      title: strings('legal.twin.parts'),
      foot: Padding(
        padding: const EdgeInsets.only(bottom: Space.two),
        child: Pairs([
          // Out of nothing, neither count says anything.
          if (_count(evidence, 'recorded') > 0) ...[
            (strings('legal.twin.papers'), of('with_a_paper')),
            (strings('legal.twin.checked'), of('checked')),
          ],
          if (proposed > 0) (strings('legal.twin.proposed'), isolated(formats.count(proposed))),
          (strings('legal.shared.asOf'), dayIn(strings, twin['as_of']) ?? ''),
        ]),
      ),
      children: [
        for (final section in sections)
          EntryRow(
            name: nameOf(strings, section) ?? '',
            about: partCounts(strings, section),
            figure: AskedMarks(AskedMarks.of((count) => _count(section, count))),
            goesOn: true,
            onTap: () => _openPart(context, '${section['key']}', nameOf(strings, section) ?? ''),
          ),
        for (final (name, page) in [
          (
            'legal.parts.decisions',
            () => GovernanceScreen(
              auth: desk.auth,
              filters: desk.filters,
              onWritten: () => _again(context),
            ),
          ),
          (
            'legal.parts.lifecycle',
            () => CompanyLifeScreen(desk: desk, onWritten: () => _again(context)),
          ),
          // One that nobody has formed yet stood on no day before this one.
          if (!desk.isPlanned && !desk.auth.fromOutside)
            ('legal.onADay.link', () => CompanyDayScreen(desk: desk)),
        ])
          EntryRow(name: strings(name), goesOn: true, onTap: () => openPage<void>(context, page())),
      ],
    );
  }

  // ─── Its books ───

  List<Widget> _books(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final position = mapOf(twin['position']);
    final tax = mapOrNull(position['tax']);
    final own = mapOf(position['own_books']);
    final toConfirm = _count(position, 'companies_to_confirm');
    final waiting = toConfirm == 0 ? null : strings.plural('legal.twin.toConfirm', toConfirm);
    String? span(Json said) => formats.range('${said['from']}', '${said['to']}');
    // A company that is not on Odoo is read from the entries of its own books.
    final read = mapOf(position['books']);
    final fromOwn = read['read_from'] == 'own_entries';
    // Its taxes are read line by line over the same year, where a tax page can be asked for that year.
    final taxed = '${tax?['from']}';
    final taxLines = taxed.endsWith('-01-01')
        ? legalLink(
            context,
            '/legal/tax-position/reconciliation?entity=${desk.id}&period=${taxed.substring(0, 4)}',
            auth: desk.auth,
            filters: desk.filters,
          )
        : null;
    final saidOfBooks = (strings.isArabic ? read['said_ar'] : null) ?? read['said'];

    return [
      if (fromOwn || _count(position, 'companies_counted') > 0)
        _Books(
          title: strings(fromOwn ? 'legal.twin.booksOwn' : 'legal.twin.books'),
          said: waiting == null && saidOfBooks == null ? null : [?waiting, ?saidOfBooks].join(' '),
          figures: [
            for (final figure in rowsOf(position['figures']))
              (
                // Two of them can be the same sum over other days, so the days belong to the name.
                name: together(strings, [
                  nameOf(strings, figure),
                  strings('legal.twin.window.${figure['window']}'),
                ]),
                metric: Metric.from(figure['metric']),
                isMoney: figure['currency'] != null,
                about: span(figure),
                onTap: null,
              ),
            if (tax != null)
              for (final part in const ['collected', 'paid', 'net'])
                (
                  name: strings('legal.twin.tax.$part'),
                  metric: Metric.from(tax[part]),
                  isMoney: true,
                  about: span(tax),
                  onTap: taxLines,
                ),
          ],
        )
      else
        _Said(strings('legal.twin.books'), [?waiting, strings('legal.twin.noBooks')].join(' ')),
      // No books of its own is the usual case for a company on Odoo, and says nothing.
      if (own['state'] == 'read')
        // Each currency is a piece of its own: two are never put together.
        for (final one in rowsOf(own['currencies']))
          _Books(
            title: strings('legal.twin.own.title'),
            said: [
              strings('legal.twin.own.body'),
              strings('legal.twin.own.span', {
                'span': formats.range('${one['first_on']}', '${one['last_on']}'),
              }),
            ].join(' '),
            figures: [
              for (final part in const ['net', 'income', 'expenses'])
                (
                  name: strings('legal.twin.own.$part'),
                  metric: Metric.from(one[part]),
                  isMoney: true,
                  about: null,
                  onTap: null,
                ),
            ],
          )
      else if (own['state'] case final String state when state != 'none')
        _Said(strings('legal.twin.own.title'), strings('legal.twin.own.state.$state')),
    ];
  }

  // ─── What it owes ───

  static final _dutyStates = <(String, HueStep Function(Spectrum))>[
    ('non_compliant', (hues) => hues.coral),
    ('at_risk', (hues) => hues.amber),
    ('pending', (hues) => hues.sky),
    ('under_review', (hues) => hues.azure),
    ('unknown', (hues) => hues.mute),
    ('compliant', (hues) => hues.teal),
    ('not_applicable', (hues) => hues.mute),
  ];

  Widget _duties(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final duties = mapOf(twin['obligations']);
    final counts = mapOf(duties['counts']);
    final uncovered = rowsOf(duties['places_without_rules']);
    final unanswered = _count(duties, 'unanswered');
    final standing = [
      for (final (state, hue) in _dutyStates)
        if (_count(counts, state) > 0)
          (state, strings('legal.twin.duty.$state'), _count(counts, state), hue),
    ];
    final rest = [
      if (uncovered.isNotEmpty)
        '${strings('legal.twin.noRules')}: ${formats.list([for (final place in uncovered) isolated(nameOf(strings, place) ?? '')])}.',
      if (unanswered > 0) strings.plural('legal.twin.unanswered', unanswered),
    ];

    if (_count(duties, 'on_record') == 0) {
      return _Said(
        strings('legal.twin.duties'),
        [strings('legal.twin.noDuties'), ...rest].join(' '),
      );
    }

    return Tile(
      title: strings('legal.twin.duties'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            CountDots(
              [for (final (_, name, count, hue) in standing) (name, count, hue)],
              says: strings('legal.twin.duties'),
              unsure: {
                for (final (at, one) in standing.indexed)
                  if (one.$1 == 'unknown') at,
              },
            ),
            Pairs([
              for (final (_, name, count, _) in standing) (name, isolated(formats.count(count))),
              if (duties['next_due_on'] case final Object on)
                (strings('legal.twin.nextDue'), dayIn(strings, on)!),
            ]),
            for (final words in rest)
              ProseText(
                words,
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
          ],
        ),
      ),
    );
  }
}

/// A thing of a company that has a last day.
typedef Ending = ({String name, String? about, int days, String on});

/// What of these parts of a record runs out, the nearest first. What is withheld and what no longer holds is left out.
List<Ending> endingOf(Strings strings, List<Json> sections, {required String today}) {
  final from = DateTime.tryParse(today) ?? DateTime.now();
  Ending? one(String? name, Object? about, Object? on) => switch (DateTime.tryParse('$on')) {
    final day? => (
      name: name ?? '',
      about: about == null ? null : '$about',
      days: day.difference(from).inDays,
      on: '$on',
    ),
    null => null,
  };

  return [
    for (final section in sections) ...[
      for (final fact in rowsOf(section['facts']))
        if (fact['state'] == 'in_force' && fact['masked'] != true)
          ?one(
            activityName(strings, fact) ?? mapOf(fact['value'])['name'] as String?,
            mapOf(fact['value'])['number'],
            mapOf(fact['expiry'])['on'],
          ),
      for (final row in rowsOf(section['registrations']))
        if (row['masked'] != true && !const {'deregistered', 'expired'}.contains(row['status']))
          ?one(nameOf(strings, row['kind_name']), row['number'], row['effective_to']),
    ],
  ]..sort((a, b) => a.days.compareTo(b.days));
}

/// The first day on which something ends, how far it is and what ends, over every such day along its line.
class EndsDrawn extends StatelessWidget {
  const EndsDrawn(this.ending, {super.key});

  final List<Ending> ending;

  static String far(Strings strings, int days) => days == 0
      ? strings('legal.frame.dueToday')
      : strings.plural(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', days.abs());

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final first = ending.first;
    final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text3);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(dayIn(strings, first.on) ?? '', style: FigureSize.lead.words(context)),
        const SizedBox(height: Space.one),
        Text(far(strings, first.days), style: quiet),
        const SizedBox(height: Space.five),
        DaysAround(
          [
            for (final one in ending.take(6))
              DayOf(
                isolated(one.name),
                one.days,
                says: far(strings, one.days),
                about: one.about == null ? null : isolated(one.about!),
              ),
          ],
          says: strings('legal.folder.endsFirst'),
          today: strings('legal.shared.today'),
        ),
      ],
    );
  }
}

/// What the record lacks by name, and the way to where the first of it is written down. What is recorded and withheld from this
/// reader is not missing, and is said to be withheld.
class _Lacks extends StatelessWidget {
  const _Lacks(this.twin, {required this.mayWrite, required this.onOpen, this.grip});

  final Json twin;
  final bool mayWrite;
  final void Function(String part, String name) onOpen;
  final Cuts? grip;

  /// How many are named. The parts below hold every one.
  static const _named = 8;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final record = mapOf(twin['record']);
    final sections = rowsOf(twin['sections']);
    final missing = _count(record, 'not_recorded') + _count(record, 'falls_short');
    final toCheck = _count(record, 'to_check');
    final withheld = _count(record, 'withheld');
    final lacks = {
      for (final lack in lacking(strings, [
        for (final section in sections)
          for (final finding in rowsOf(section['findings']))
            if (const {'confirmed', 'unknown'}.contains(finding['state']) &&
                finding['because'] != 'not_yours_to_see')
              finding,
      ]))
        ...lack.names,
    };
    // Where something is wrong comes before where something is only missing.
    final begin =
        sections.where((one) => one['state'] == 'confirmed').firstOrNull ??
        sections
            .where((one) => _count(one, 'not_recorded') + _count(one, 'falls_short') > 0)
            .firstOrNull;
    final waits = missing > 0;

    return Tile(
      rank: waits && mayWrite ? Rank.signal : Rank.usual,
      block: waits && !mayWrite ? (hues) => hues.amber : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(switch (missing) {
                > 0 => strings.plural('legal.twin.missing', missing),
                _ when withheld > 0 => strings('legal.twin.nothingMissingSeen'),
                _ => strings('legal.twin.nothingMissing'),
              }),
            ),
            if (lacks.isNotEmpty)
              Text(
                formats.list([
                  for (final name in amidLines(lacks.take(_named))) isolated(name),
                  if (lacks.length > _named)
                    strings.plural('legal.twin.others', lacks.length - _named),
                ]),
                style: context.type.bodyLarge,
              ),
            for (final words in [
              if (toCheck > 0) strings.plural('legal.twin.alsoToCheck', toCheck),
              if (withheld > 0) strings.plural('legal.twin.alsoWithheld', withheld),
            ])
              ProseText(words, style: context.type.bodyMedium),
            if (waits && begin != null)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    strings('legal.twin.open', {'part': nameOf(strings, begin) ?? ''}),
                    kind: mayWrite ? ActKind.main : ActKind.usual,
                    onPressed: () => onOpen('${begin['key']}', nameOf(strings, begin) ?? ''),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One figure of the books of a company.
typedef _BookFigure = ({
  String name,
  Metric metric,
  bool isMoney,
  String? about,
  VoidCallback? onTap,
});

/// What books say of a company: the first figure that is known leads on the hue of what is earned, the others are its rows.
class _Books extends StatelessWidget {
  const _Books({required this.title, required this.figures, this.said});

  final String title;
  final String? said;
  final List<_BookFigure> figures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final first = figures.where((one) => one.metric.isAvailable).firstOrNull;
    final notes = figureNotes(
      [for (final one in figures) (one.name, one.metric)],
      strings,
      basis: true,
    );
    // In the context of the piece, or a figure on a block of colour keeps the ink of the page.
    Widget row(BuildContext context, _BookFigure one) => EntryRow(
      name: one.name,
      about: one.about,
      figure: MetricText(
        one.metric,
        kind: one.isMoney ? MetricKind.money : MetricKind.count,
        style: FigureSize.row.style(context),
      ),
      goesOn: one.onTap != null,
      onTap: one.onTap,
    );
    final rest = [
      for (final one in figures)
        if (first == null || one != first) one,
    ];
    // What cannot be told is one line that opens on each of them and on why, under what can.
    final untold = [
      for (final one in rest)
        if (!one.metric.isAvailable) one,
    ];
    final isLed = first != null && !(first.metric.decimal?.isZero ?? true);
    List<Widget> why(BuildContext context) => [
      for (final note in notes)
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: ProseText(
            note.all ? note.text : '${formatsOf(context).list(note.labels)}: ${note.text}',
            style: context.type.bodySmall,
          ),
        ),
    ];

    return Tile(
      title: title,
      about: said,
      block: isLed ? (hues) => hues.violet : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (isLed) ...[
              MetricText(
                first.metric,
                kind: first.isMoney ? MetricKind.money : MetricKind.count,
                style: FigureSize.head.style(context),
              ),
              Text(together(strings, [first.name, first.about]), style: context.type.bodyMedium),
              const SizedBox(height: Space.two),
            ],
            if (!isLed && first != null) row(context, first),
            for (final one in rest)
              if (!isLed || one.metric.isAvailable) row(context, one),
            if (isLed && (untold.isNotEmpty || notes.isNotEmpty))
              FoldRow(
                name: strings(
                  untold.isEmpty
                      ? 'legal.compliance.howToRead'
                      : 'legal.crossBorder.compare.missing',
                ),
                figureText: untold.isEmpty ? null : formatsOf(context).count(untold.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final one in untold) row(context, one), ...why(context)],
                ),
              )
            else
              ...why(context),
          ],
        ),
      ),
    );
  }
}

/// A matter of which there is nothing to read, and why.
class _Said extends StatelessWidget {
  const _Said(this.title, this.words);

  final String title;
  final String words;

  @override
  Widget build(BuildContext context) => Tile(
    title: title,
    gap: Space.one,
    child: Builder(
      builder: (context) =>
          ProseText(words, style: context.type.bodyMedium?.copyWith(color: context.shades.text3)),
    ),
  );
}

/// Everything on record that belongs to a company, kept apart by what it is, each leading to where it is kept. A kind with
/// nothing in it is still named: a branch nobody recorded is not a branch that does not exist.
class _Kinds extends StatelessWidget {
  const _Kinds(this.records, this.offered, {required this.onOpen});

  final Json records;
  final Json offered;
  final void Function(String part) onOpen;

  /// Each kind and the part of the record that keeps it. A plan is worked out at a desk, and is named here without a page to
  /// open.
  static const _keptIn = <String, String?>{
    'legal_entity': 'identity',
    'erp_company': 'identity',
    'branch': 'presence',
    'establishment': 'presence',
    'warehouse': 'presence',
    'tax_registration': 'registrations',
    'planned_scenario': null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    String called(String list, Object? key) =>
        nameOf(strings, rowsOf(offered[list]).where((one) => one['key'] == key).firstOrNull) ??
        '$key';

    (String, String?) says(String kind, Json row) => switch (kind) {
      'erp_company' => ('${row['name']}', row['connection'] as String?),
      'establishment' => (nameOf(strings, row) ?? '', called('establishment_kinds', row['use'])),
      // A place where goods are counted is evidence of a place of work and is not one.
      'warehouse' => (
        '${row['name']}',
        strings(
          row['stands_for'] == null ? 'legal.twin.standsForNothing' : 'legal.twin.standsForPlace',
        ),
      ),
      // That there is one is said, and which one only to whoever may see them.
      'tax_registration' when row['withheld_because'] != null => (
        strings('legal.shared.withheld'),
        saidOf(strings, row['withheld_because']),
      ),
      'tax_registration' => (
        called('registration_kinds', row['kind']),
        nameOf(strings, row['where']),
      ),
      _ => (nameOf(strings, row) ?? '', null),
    };
    String line(String kind, Json row) {
      final (name, about) = says(kind, row);

      return about == null ? isolated(name) : '${isolated(name)}  ·  $about';
    }

    final (some, none) = (<String>[], <String>[]);
    for (final kind in _keptIn.keys) {
      (rowsOf(records[kind]).isEmpty ? none : some).add(kind);
    }

    return RowPanel(
      children: [
        FoldRow(
          name: strings('legal.twin.kinds'),
          about: formatsOf(context).list([
            for (final kind in some)
              if (kind != 'legal_entity')
                '${strings('legal.twin.kind.$kind')} ${isolated('(${formatsOf(context).count(rowsOf(records[kind]).length)})')}',
          ]).ifAny,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(strings('legal.twin.kindsBody'), style: context.type.bodySmall),
              for (final kind in some)
                EntryRow(
                  name: strings('legal.twin.kind.$kind'),
                  about: [for (final row in rowsOf(records[kind])) line(kind, row)].join('\n'),
                  goesOn: _keptIn[kind] != null,
                  onTap: switch (_keptIn[kind]) {
                    final part? => () => onOpen(part),
                    null => null,
                  },
                ),
              for (final kind in none)
                EntryRow(
                  name: strings('legal.twin.kind.$kind'),
                  about: strings('legal.record.none'),
                  goesOn: _keptIn[kind] != null,
                  onTap: switch (_keptIn[kind]) {
                    final part? => () => onOpen(part),
                    null => null,
                  },
                ),
            ],
          ),
        ),
      ],
    );
  }
}
