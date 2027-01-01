/// What a part of a company's record leads with, and what it lacks.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_overview.dart';
import 'company_owners.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart';

/// The answer of one part, in the shape its own question has: who the company is by its name, who owns it as one band, what
/// ends first on its line of days, the year that runs from its first day to its last, and of any other part how much is on
/// record, a dot a record by its kind. Under all of them stands a mark for each thing the part asks for.
class PartLead extends StatelessWidget {
  const PartLead(this.records, {super.key, this.grip, this.rank = Rank.lead});

  final PartRecords records;
  final Cuts? grip;

  /// Lower on a page that leads with something else, where the marks stand elsewhere as well.
  final Rank rank;

  Json get _section => records.section;

  static const _over = {'withdrawn', 'ended', 'replaced'};

  /// A matter keeps its hue on every page, and these are kinds of record: the order of the hues tells them apart.
  static final _order = <HueStep Function(Spectrum)>[
    (hues) => hues.sky,
    (hues) => hues.teal,
    (hues) => hues.amber,
    (hues) => hues.orchid,
    (hues) => hues.violet,
    (hues) => hues.azure,
    (hues) => hues.mute,
  ];

  /// What stands on record now, by its kind.
  List<(String, int)> _held(Strings strings) {
    final read = records.read;
    final (places, registrations) = (read.places, read.registrations);

    return [
      if (places != null)
        (
          strings('legal.record.place.titles'),
          rowsOf(places['data']).where((one) => one['is_open'] == true).length,
        ),
      if (registrations != null)
        (
          strings('legal.record.registration.titles'),
          rowsOf(registrations['data'])
              .where((one) => !registrationIsOver(one, records.today))
              .length,
        ),
      for (final kind in records.forms.kindsIn(records.part))
        (
          nameOf(strings, kind) ?? '',
          read.facts
              .where((fact) => fact['fact_key'] == kind['key'] && !_over.contains(fact['state']))
              .length,
        ),
    ].where((one) => one.$2 > 0).toList();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final register = mapOrNull(_section['register']);
    if (records.part == 'ownership' && register != null) {
      return HoldingsPanel(
        register,
        rank: rank,
        grip: grip,
        foot: (context) => _marks(context, strings),
      );
    }

    return Tile(
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ..._answer(context, strings),
            if (rank == Rank.lead) ...[
              const SizedBox(height: Space.four),
              _marks(context, strings),
            ],
          ],
        ),
      ),
    );
  }

  Widget _marks(BuildContext context, Strings strings) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.two,
    children: [
      AskedMarks(AskedMarks.of((count) => ((_section[count] as num?) ?? 0).toInt())),
      AboveGrip(
        grip,
        child: ProseText(
          _section['state'] == 'healthy'
              ? strings('legal.twin.partWhole')
              : partCounts(strings, _section),
          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
        ),
      ),
    ],
  );

  List<Widget> _answer(BuildContext context, Strings strings) {
    final large = context.type.headlineMedium?.copyWith(fontSize: TypeStep.five, height: 1.25);
    if (records.read.company case final company?) return _whoItIs(context, strings, company);

    final ending = endingOf(strings, [
      _section,
      if (records.read.registrations case final all?) {'registrations': all['data']},
    ], today: records.today);
    // The answer about the registrations holds those of the part as well.
    final seen = <String>{};
    final ends = [
      for (final one in ending)
        if (seen.add('${one.name} ${one.about} ${one.on}')) one,
    ];
    if (ends.isNotEmpty) {
      return [
        Headline(strings('legal.folder.endsFirst')),
        const SizedBox(height: Space.three),
        EndsDrawn(ends),
      ];
    }

    final year = mapOf(_section['year']);
    if (records.part == 'tax' && year['from'] != null && year['to'] != null) {
      return [
        Headline(strings('legal.folder.yearNow')),
        const SizedBox(height: Space.two),
        Text(isolated('${year['name'] ?? ''}'), style: FigureSize.lead.style(context)),
        const SizedBox(height: Space.four),
        InHue(
          (hues) => hues.sky,
          child: LifeLine(
            from: DateTime.parse('${year['from']}'),
            to: DateTime.parse('${year['to']}'),
            on: DateTime.now(),
            starts: dayIn(strings, year['from'])!,
            ends: dayIn(strings, year['to'])!,
          ),
        ),
      ];
    }

    final held = _held(strings);
    if (held.isEmpty) return [Text(strings('legal.twin.partEmpty'), style: large)];

    // One record alone is the answer itself: a count of one and a dot would say nothing of it.
    final facts = [
      for (final kind in records.forms.kindsIn(records.part))
        for (final fact in records.read.facts)
          if (fact['fact_key'] == kind['key'] && !_over.contains(fact['state'])) (fact, kind),
    ];
    if (facts case [(final fact, final kind)] when held.length == 1 && held.first.$2 == 1) {
      final row = factRow(strings, fact, kind, today: records.today);
      final under = [?row.standing?.label, ?row.about].where((words) => words.isNotEmpty);

      return [
        Headline(nameOf(strings, kind) ?? ''),
        const SizedBox(height: Space.two),
        Text(isolated(row.name), style: large),
        if (under.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: ProseText(
              together(strings, amidLines(under)),
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
          ),
      ];
    }

    final formats = formatsOf(context);

    return [
      Headline(strings('legal.folder.detail')),
      const SizedBox(height: Space.one),
      Text(
        formats.count(held.fold<int>(0, (sum, one) => sum + one.$2)),
        style: FigureSize.hero.style(context),
      ),
      const SizedBox(height: Space.three),
      CountDots([
        for (final (at, (name, count)) in held.indexed) (name, count, _order[at % _order.length]),
      ], says: formats.list([for (final (name, count) in held) '$name: ${formats.count(count)}'])),
      const SizedBox(height: Space.three),
      DrawingKey([
        for (final (at, (name, _)) in held.indexed)
          (name, _order[at % _order.length](context.hues).hue),
      ]),
    ];
  }

  /// The company by its name, what is recorded of it, and in one line what is not.
  List<Widget> _whoItIs(BuildContext context, Strings strings, Json company) {
    final (name, other) = strings.isArabic
        ? (company['name_ar'] ?? company['name'], 'name')
        : (company['name'] ?? company['name_ar'], 'name_ar');
    final lines = particulars(strings, company);
    final own = strings('legal.record.particulars.${strings.isArabic ? 'name_ar' : 'name'}');
    final otherLabel = strings('legal.record.particulars.$other');
    final unsaid = [
      for (final line in lines)
        if (line.value == null) line.label,
    ];
    final written = lines.where((line) => line.label == otherLabel).firstOrNull?.value;

    return [
      Text(
        isolated('${name ?? ''}'),
        style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.five, height: 1.25),
      ),
      if (written != null && written != name)
        Padding(
          padding: const EdgeInsets.only(top: Space.one),
          child: Text(
            written,
            textDirection: directionOf(written),
            textAlign: readersEdge(context),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
          ),
        ),
      const SizedBox(height: Space.four),
      Pairs([
        for (final line in lines)
          if (line.value case final value? when line.label != own && line.label != otherLabel)
            (line.label, isolated(value)),
      ]),
      if (unsaid.isNotEmpty) ...[
        const SizedBox(height: Space.three),
        ProseText(
          '${strings('legal.record.notRecorded')}: ${formatsOf(context).list(unsaid)}',
          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
        ),
      ],
      if (records.particularsActs(company) case final acts?) ...[
        const SizedBox(height: Space.three),
        acts,
      ],
    ];
  }
}

/// What the part lacks, by name and with the reason, and the act that writes the first of it down.
class PartLacks extends StatelessWidget {
  const PartLacks(this.records, this.lacks, {super.key, this.grip});

  final PartRecords records;

  /// Never empty.
  final List<Lack> lacks;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final wrong = [
      for (final finding in rowsOf(records.section['findings']))
        if (const {'confirmed', 'unknown'}.contains(finding['state']) &&
            finding['because'] != 'not_yours_to_see')
          finding,
    ];
    final kinds = records.forms.kindsIn(records.part);
    final first = records.desk.mayWrite
        ? [for (final finding in wrong) ...kinds.where((kind) => kind['key'] == finding['about'])]
              .firstOrNull
        : null;

    return Tile(
      rank: first == null ? Rank.usual : Rank.signal,
      block: wrong.isEmpty || first != null ? null : (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Headline(strings(wrong.isEmpty ? 'legal.folder.waits' : 'legal.folder.gap')),
              ),
              LackLines(lacks),
              if (first != null)
                ActRow([
                  RecordAct(
                    '${strings('legal.record.add')}: ${nameOf(strings, first) ?? ''}',
                    () => records.forms.addFact(context, first),
                    primary: true,
                  ),
                ], done: (_) => records.onWritten()),
            ],
          );
        },
      ),
    );
  }
}
