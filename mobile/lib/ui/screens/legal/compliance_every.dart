/// An area over every company the reader may open: which of them has something there that wants somebody.
///
/// A company is one row with what it has on its registers and what is asked of it, both as dots. The days that have passed
/// anywhere grip into that, each under its company. The registers and what is asked follow. Whether the area applies, what
/// falls due and the parts beside the registers are worked out for one company at a time, and the page says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show Urgency;
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_record_screen.dart';
import 'compliance_register.dart';
import 'each_company.dart';

/// What the page asks for before it says anything, so that a company is one row and not two.
class AreaOfEvery {
  const AreaOfEvery(this.held, this.asked, this.opened);

  static Future<AreaOfEvery> read(
    ComplianceDesk desk,
    String area,
    Map<String, String> view,
  ) async {
    final held = await desk.repository.held(area, view);
    final all = AreaOfEvery(held, null, const {});
    if (isTool(all.area)) return all;

    // A part that does not come leaves the rest standing: it asks again where it is drawn, and says there what is wrong.
    Future<Json?> orNone(Future<Json> asked) async {
      try {
        return await asked;
      } on Exception {
        return null;
      }
    }

    final used = [
      for (final MapEntry(key: kind, value: n) in all.registers.entries)
        if (n > 0) kind,
    ];
    final [asked, ...opened] = await Future.wait([
      orNone(
        desk.repository.requirements(area: area, most: RequirementsOfEvery.opensOn, view: view),
      ),
      for (final kind in used) orNone(RegisterCard.opening(desk, kind, view)),
    ]);

    return AreaOfEvery(held, asked, {
      for (final (at, kind) in used.indexed) '${kind['key']}': ?opened[at],
    });
  }

  /// What came of asking for the area's registers over every company.
  final Json held;

  /// What is asked in it, or null where that did not come.
  final Json? asked;

  /// What each register opens with, by its key.
  final Map<String, Json> opened;

  Json get area => mapOf(mapOf(held['meta'])['module']);

  /// How many entries a register has decides whether it is drawn and how it is searched. It is written nowhere: what one
  /// company keeps is no part of what another does.
  Map<Json, int> get registers => {
    for (final kind in rowsOf(mapOf(held['meta'])['registers']))
      kind: [
        for (final company in rowsOf(mapOf(held['meta'])['companies']))
          countOf(mapOf(mapOf(company['counts'])['on_file'])[kind['key']]),
      ].fold(0, (all, n) => all + n),
  };

  /// Each company with both of its counts.
  Json get companies {
    final meta = mapOf(held['meta']);
    final asks = {
      for (final company in rowsOf(mapOf(asked?['meta'])['companies']))
        company['legal_entity_id']: mapOf(company['counts'])['by_status'],
    };

    return {
      ...meta,
      'companies': [
        for (final company in rowsOf(meta['companies']))
          {
            ...company,
            'counts': {...mapOf(company['counts']), 'by_status': ?asks[company['legal_entity_id']]},
          },
      ],
    };
  }
}

class RegistersOfEvery extends StatelessWidget {
  const RegistersOfEvery(this.desk, this.found, {super.key, required this.view});

  final ComplianceDesk desk;
  final AreaOfEvery found;
  final Map<String, String> view;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final area = found.area;

    // A way to work keeps nothing of its own to list.
    if (isTool(area)) {
      return Tile(
        child: Blank(title: strings('legal.frame.chooseOne'), body: said(strings, area, 'about')),
      );
    }

    final registers = found.registers;
    final passed = _passed(strings);
    final leads = {for (final one in passed) idOf(one.record['id'])};
    final unused = [
      for (final MapEntry(key: kind, value: n) in registers.entries)
        if (n == 0) said(strings, kind, 'plural'),
    ];
    final words = mapOf(mapOf(found.asked?['meta'])['words']);
    final asksAlone = registers.isEmpty || found.asked == null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (registers.isNotEmpty)
          ...gripped(
            context,
            above: (grip) => _companies(context, words, grip),
            below: passed.isEmpty ? null : (grip) => _late(context, passed, grip),
          ),
        for (final MapEntry(key: kind, value: n) in registers.entries)
          // A register whose only entries stand over it has nothing left to list.
          if (n > leads.where((id) => _isOf(kind, id)).length)
            RegisterCard(
              desk,
              kind,
              key: ValueKey(kind['key']),
              area: area,
              held: n,
              view: view,
              first: found.opened['${kind['key']}'],
              leads: leads,
            ),
        RequirementsOfEvery(
          desk,
          area: '${area['key']}',
          view: view,
          first: found.asked,
          isListAlone: !asksAlone,
        ),
        if (unused.isNotEmpty)
          RowPanel(
            children: [
              EntryRow(
                name: strings(
                  unused.length == registers.length
                      ? 'legal.compliance.registers'
                      : 'legal.compliance.otherRegisters',
                ),
                about: unused.length == registers.length
                    ? '${strings('legal.compliance.noEntries')}\n${together(strings, unused)}'
                    : together(strings, unused),
              ),
            ],
          ),
        ExplainNotes([
          said(strings, area, 'about'),
          strings('legal.compliance.oneByOne'),
        ], title: strings('legal.compliance.howToRead')),
      ],
    );
  }

  bool _isOf(Json kind, int id) =>
      rowsOf(found.opened['${kind['key']}']?['data']).any((one) => idOf(one['id']) == id);

  /// Whatever stands on a register of any company with its day behind it, the longest ago first.
  List<({Json kind, Json record, EntryDay day})> _passed(Strings strings) => [
    for (final kind in found.registers.keys)
      for (final record in rowsOf(found.opened['${kind['key']}']?['data']))
        if (record['standing'] != 'ended')
          if (datesOf(strings, record, kind).firstOrNull case final day? when day.left < 0)
            (kind: kind, record: record, day: day),
  ]..sort((a, b) => a.day.left.compareTo(b.day.left));

  Widget _companies(BuildContext context, Json words, Cuts? grip) {
    final strings = Strings.of(context);
    CompanyFigure asked(String status, [Urgency? tone]) => (
      label: wordFor(strings, words['statuses'], status),
      count: (counts) => mapOf(counts['by_status'])[status] ?? 0,
      tone: tone,
    );

    return EachCompany(
      found.companies,
      desk: desk.center,
      below: grip,
      isTold: true,
      drawn: (counts) => _Has(counts, rowsOf(words['statuses'])),
      figures: [
        (
          label: strings('legal.compliance.entriesInUse'),
          count: (counts) => counts['live'],
          tone: null,
        ),
        (
          label: strings('legal.compliance.entriesExpired'),
          count: (counts) => counts['expired'],
          tone: Urgency.danger,
        ),
        (
          label: strings('legal.compliance.entriesEnded'),
          count: (counts) => counts['ended'],
          tone: null,
        ),
        asked('not_met', Urgency.danger),
        asked('blocked', Urgency.warning),
        asked('needs_review', Urgency.warning),
        asked('unknown'),
        asked('met'),
      ],
    );
  }

  /// The entries whose day has passed, whoever they belong to: each opens under its own company.
  Widget _late(
    BuildContext context,
    List<({Json kind, Json record, EntryDay day})> passed,
    Cuts? grip,
  ) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.compliance.due.passed'))),
            Text(formats.count(passed.length), style: FigureSize.lead.style(context)),
            ShortList(first: 3, [
              for (final (:kind, :record, :day) in passed)
                EntryRow(
                  name: entryName(strings, kind, record),
                  about: [
                    together(strings, [
                      desk.center.whose(strings, record),
                      // That its day has passed is said by the piece; what else is wrong with it is not.
                      if (!const ['current', 'expired'].contains(record['standing']))
                        said(strings, record, 'standing_label'),
                    ]),
                    '${day.name} ${isolated(formats.dayInList(day.on))}',
                  ].join('\n'),
                  figureText: farOff(strings, day.left),
                  onTap: () => desk.openUnder(
                    context,
                    record,
                    (desk) => ComplianceEntryScreen(
                      desk: desk,
                      id: idOf(record['id']),
                      area: said(strings, found.area),
                    ),
                    title: said(strings, found.area),
                  ),
                ),
            ]),
          ],
        );
      },
    ),
  );
}

/// What one company has on its registers and what is asked of it, each in words over a dot for every one.
class _Has extends StatelessWidget {
  const _Has(this.counts, this.statuses);

  final Json counts;
  final List<Json> statuses;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final [live, expired, ended] = [
      for (final key in const ['live', 'expired', 'ended']) countOf(counts[key]),
    ];
    final asked = {
      for (final one in statuses)
        '${one['value']}': countOf(mapOf(counts['by_status'])['${one['value']}']),
    };
    final isAsked = asked.values.any((n) => n > 0);
    String told(String key, int n) => strings('legal.compliance.countOf', {
      'what': strings('legal.compliance.$key'),
      'n': isolated(formats.count(n)),
    });

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (live + ended > 0) ...[
          SmallWords([
            together(strings, [
              if (live > 0) told('entriesInUse', live),
              if (expired > 0) told('entriesExpired', expired),
              if (ended > 0) told('entriesEnded', ended),
            ]),
          ]),
          CountDots([
            ('expired', expired, (hues) => hues.coral),
            ('live', live - expired, (hues) => hues.sky),
            ('ended', ended, (hues) => hues.mute),
          ], says: ''),
        ],
        if (isAsked) ...[
          SmallWords([
            standingWords(
              strings,
              formats,
              SourceGroup(source: const {}, rows: const [], byStatus: asked, ended: 0),
              statuses,
            ),
          ]),
          askedAsDots(asked, says: ''),
        ],
      ],
    );
  }
}
