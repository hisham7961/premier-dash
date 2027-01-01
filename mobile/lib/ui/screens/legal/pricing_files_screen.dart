/// The files that explain what related parties charge one another, and which of them nobody has
/// approved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart' show ActRow;
import 'pricing_acts.dart';
import 'pricing_file_screen.dart';
import 'pricing_pieces.dart';

class PricingFilesScreen extends StatelessWidget {
  const PricingFilesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.transfer-pricing',
    title: Strings.of(context)('legal.crossBorder.tabs.pricing'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () =>
            CrossBorderRepository(auth.api, subject.entityId).pricingFiles(subject.period.span),
        panel: true,
        rows: 5,
        builder: (context, answer) => _Files(
          answer,
          auth: auth,
          filters: filters,
          entity: subject.entityId,
          period: subject.period,
        ),
      ),
    ],
  );
}

class _Files extends StatelessWidget {
  const _Files(
    this.answer, {
    required this.auth,
    required this.filters,
    required this.entity,
    required this.period,
  });

  final Json answer;
  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    // A version that was replaced is reached from the one that replaced it.
    final files = [
      for (final file in rowsOf(answer['data']))
        if (file['state'] != 'superseded') file,
    ];
    final drafts = files.where((file) => file['state'] == 'draft').toList();
    final waits = drafts.firstOrNull;
    final rest = files.where((file) => file != waits).toList();
    final mayWrite = auth.may('tax.prepare_calculations');
    String said(String key) => strings('legal.crossBorder.pricing.$key');
    void open(Object? id) => openAndReturn(
      context,
      PricingFileScreen(auth: auth, filters: filters, entity: entity, id: idOf(id)),
    );
    // It is what a page without a file is for, and runs its whole width there.
    final draw = mayWrite
        ? ActRow(fill: files.isEmpty, [
            PricingActs(context, auth, filters, entity).draft(period, primary: files.isEmpty),
          ], done: (answer) async => open(mapOf(answer)['id']))
        : null;
    final note = inLanguage(strings, meta['note'], meta['note_ar']);
    String daysOf(Json file) =>
        formatsOf(context).range('${file['period_from']}', '${file['period_to']}') ?? '';
    // Files of one quarter are of the same days: that is said once, and by a file only where it is of others.
    final usual = usualAmong(rest.map(daysOf));

    return Sides([
      ...gripped(
        context,
        above: (grip) => _Lead(
          files,
          unapproved: drafts.length,
          areNamesWithheld: meta['names_withheld'] == true,
          grip: grip,
        ),
        below: switch (waits) {
          final file? => (grip) => _First(
            file,
            isMine: mayWrite,
            grip: grip,
            onOpen: () => open(file['id']),
          ),
          // The first file is the one act of a page that has none.
          null when files.isEmpty && draw != null => (grip) => Tile(
            rank: Rank.signal,
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                BesideGrip(grip, child: Headline(said('list'))),
                if (note != null) Text(note),
                draw,
              ],
            ),
          ),
          // Who may only read is told what such a file is for, and that it changes nothing.
          null when files.isEmpty && note != null => (grip) => Tile(
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                BesideGrip(grip, child: Headline(said('list'))),
                Text(note),
              ],
            ),
          ),
          null => null,
        },
      ),
      if (rest.isNotEmpty || waits != null)
        RowPanel(
          title: said('list'),
          about: [
            if (usual != null)
              strings('legal.law.sameForMost', {'name': strings('filters.period'), 'value': usual}),
            ?note,
          ].join(' '),
          foot: draw,
          children: [
            for (final file in rest)
              EntryRow(
                name: pricingName(strings, file),
                about: [
                  if (file['state'] == 'draft') said('state.draft'),
                  _whose(strings, file),
                  if (daysOf(file) case final days when days.isNotEmpty && days != usual) days,
                  testedSaid(strings, file),
                ].join('\n'),
                goesOn: true,
                onTap: () => open(file['id']),
              ),
          ],
        ),
    ]);
  }
}

String _whose(Strings strings, Json file) => inTurn([
  partyName(strings, file['party']),
  strings('legal.crossBorder.pricing.version', {'n': file['version']}),
]);

/// How many nobody has approved, and where the price of each file stands among those of others.
class _Lead extends StatelessWidget {
  const _Lead(this.files, {required this.unapproved, required this.areNamesWithheld, this.grip});

  final List<Json> files;
  final int unapproved;
  final bool areNamesWithheld;
  final Cuts? grip;

  /// As many as are read at a glance; the rest are read in the list.
  static const _most = 4;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // That there is none leads; who says whether one is wanted stands under it.
    final none = strings('legal.crossBorder.pricing.none').split('. ');
    final drawn = files.where(PriceInRange.isFor).take(_most).toList();

    return Tile(
      title: strings('legal.crossBorder.pricing.lead'),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (files.isEmpty)
                LeadWord('${none.first}${none.length > 1 ? '.' : ''}')
              else
                LeadCount(unapproved),
              SmallWords([
                if (files.isEmpty) ...none.skip(1),
                if (files.isNotEmpty)
                  strings.plural('legal.crossBorder.pricing.outOf', files.length),
                if (areNamesWithheld) strings('legal.shared.namesWithheld'),
              ]),
              for (final file in drawn)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (drawn.length > 1)
                      NameText(pricingName(strings, file), style: context.type.bodyMedium)
                    else
                      Text(
                        strings('legal.crossBorder.pricing.range'),
                        style: context.type.bodySmall,
                      ),
                    PriceInRange(file),
                  ],
                ),
              if (grip != null) AboveGrip(grip),
            ],
          ),
        ),
      ),
    );
  }
}

/// The first draft: whose price it explains, for which days, and how it was tested. It is approved on its own page, where
/// what the approval rests on stands.
class _First extends StatelessWidget {
  const _First(this.file, {required this.isMine, required this.onOpen, this.grip});

  final Json file;
  final bool isMine;
  final VoidCallback onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(pricingName(strings, file))),
            Text(strings('legal.crossBorder.pricing.state.draft'), style: context.type.titleLarge),
            for (final line in [
              _whose(strings, file),
              ?formatsOf(context).range('${file['period_from']}', '${file['period_to']}'),
              testedSaid(strings, file),
            ])
              NameText(line, style: context.type.bodyMedium),
            const SizedBox(height: Space.one),
            Act(
              strings('legal.crossBorder.pricing.openFile'),
              onPressed: onOpen,
              kind: ActKind.main,
              isWide: true,
            ),
          ],
        ),
      ),
    );
  }
}
