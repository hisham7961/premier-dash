/// Supplies with a party in another country, at the border of the company's own.
///
/// It leads with how many have no direction yet, as parcels on the line itself. A foreign address on an invoice is not an
/// export, and most of these have nothing else on record: the first of them waits on the signal with the form that
/// describes it. A company that is not on Odoo has no documents to list, and the lead says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show SectionedPage;
import 'act_sheet.dart';
import 'agreements_screen.dart';
import 'area_pieces.dart' show LeadCount, SmallWords, gripped;
import 'border_gate.dart';
import 'crossing_screen.dart';
import 'dated_records.dart';
import 'dealings_screen.dart';
import 'entities_compared_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'presence_screen.dart';
import 'pricing_files_screen.dart';
import 'related_parties_screen.dart';
import 'supply_acts.dart';
import 'supply_kinds_screen.dart';
import 'treaties_screen.dart';

class CrossBorderScreen extends StatelessWidget {
  const CrossBorderScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.crossBorder,
      title: strings('legal.crossBorder.title'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      hasSides: true,
      regions: (context, subject) => [
        _Supplies(
          auth: auth,
          filters: filters,
          entity: subject.entityId,
          home: countryName(strings, subject.entity['country_code']),
          period: subject.period,
          earlier: subject.earlier,
        ),
      ],
    );
  }
}

/// The documents of the period: how they stand at the border, the next one to describe, and the rows.
class _Supplies extends StatelessWidget {
  const _Supplies({
    required this.auth,
    required this.filters,
    required this.entity,
    required this.home,
    required this.period,
    required this.earlier,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final String? home;
  final FilingPeriod period;

  /// Where to look next when the period has nothing: a quarter that has just begun has no document yet.
  final FilingPeriod? earlier;

  bool get _mayWrite => auth.may('legal.manage_obligations');

  Future<void> _open(BuildContext context, String about, Object? id) => openAndReturn(
    context,
    CrossingScreen(auth: auth, entity: entity, about: about, id: idOf(id)),
  );

  static Map<String, int> _counts(Json meta) => {
    for (final one in directions) one: (mapOf(meta['directions'])[one] as num?)?.toInt() ?? 0,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return FindList(
      title: said('list'),
      hint: said('search'),
      hasSides: true,
      isCountLed: (_) => true,
      // What is described as a kind comes with the documents, and is told of the whole and not of a page of it.
      ask: (query) async {
        final answer = await CrossBorderRepository(
          auth.api,
          entity,
        ).crossings({...period.span, ...query});

        return {
          ...answer,
          'meta': {...mapOf(answer['meta']), 'classes': answer['classes']},
        };
      },
      hasRows: (meta) => _counts(meta).values.any((count) => count > 0),
      lead: (context, rows, meta) => _lead(context, rows, meta),
      choices: (meta) {
        final counts = _counts(meta);
        final present = [
          for (final one in directions)
            if (counts[one]! > 0) one,
        ];

        return present.length < 2
            ? null
            : (
                'direction',
                [
                  ('', strings('app.all')),
                  for (final one in present) (one, strings('legal.crossBorder.direction.$one')),
                ],
              );
      },
      none: (_) => said('none'),
      whyNone: (meta) => withoutBooks(meta) == null ? null : ofItsBooks(strings, meta),
      notes: (meta) => [said('listNote'), ..._leftOut(strings, meta)],
      row: (row, meta) => _row(context, row, meta),
    );
  }

  /// What the list leaves out, and what of it this reader is not shown. A period with no row says it as well.
  static List<String> _leftOut(Strings strings, Json meta) => [
    if ((meta['same_country'] as num? ?? 0) > 0)
      strings.plural('legal.crossBorder.supply.sameCountry', (meta['same_country'] as num).toInt()),
    if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
    if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
    ?inLanguage(strings, meta['note'], meta['note_ar']),
  ];

  List<Widget> _lead(BuildContext context, List<Json> rows, Json meta) {
    final next = rows.where((row) => row['is_described'] != true).firstOrNull;

    return [
      ...gripped(
        context,
        above: (grip) => _border(context, meta, grip),
        below: next == null
            ? null
            : (grip) => _Next(
                next,
                home: home,
                grip: grip,
                act: _mayWrite
                    ? RecordAct.asking(
                        Strings.of(context)('legal.crossBorder.supply.describe'),
                        () => SupplyActs(context, auth, entity).describe(next),
                        primary: true,
                      )
                    : null,
                onOpen: () => _open(context, 'documents', next['id']),
              ),
      ),
      _beside(context),
      _kinds(context, rowsOf(meta['classes'])),
    ];
  }

  Widget _border(BuildContext context, Json meta, Cuts? grip) {
    final strings = Strings.of(context);
    final counts = _counts(meta);
    final every = counts.values.fold(0, (sum, one) => sum + one);
    final open = counts['undetermined']!;
    final bookless = withoutBooks(meta) != null;
    final covered = formatsOf(context).range('${meta['from']}', '${meta['to']}');
    final outOf = strings.plural('legal.crossBorder.supply.outOf', every, {'period': covered});

    return Tile(
      title: strings(
        every > 0 && open == 0 || bookless
            ? 'legal.crossBorder.supply.list'
            : 'legal.crossBorder.supply.lead',
      ),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (bookless) ...[
              ProseText(
                ofItsBooks(strings, meta) ??
                    inLanguage(
                      strings,
                      mapOf(meta['books'])['said'],
                      mapOf(meta['books'])['said_ar'],
                    ) ??
                    '',
                style: context.type.titleMedium,
              ),
              SmallWords([covered, strings('legal.crossBorder.supply.byHand')]),
            ] else if (every == 0) ...[
              ProseText(strings('legal.crossBorder.supply.none'), style: context.type.titleMedium),
              SmallWords([covered, ofItsBooks(strings, meta), ..._leftOut(strings, meta)]),
              if (earlier case final one?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    strings('legal.frame.showPeriod', {'period': one.label(strings)}),
                    kind: ActKind.main,
                    onPressed: () => filters.legal.choosePeriod(one.key),
                  ),
                ),
            ] else ...[
              Wrap(
                spacing: Space.three,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  LeadCount(open > 0 ? open : every),
                  SmallWords([if (open > 0) outOf else covered, ofItsBooks(strings, meta)]),
                ],
              ),
              BorderGate(counts, home: home, led: open > 0 ? 'undetermined' : null, grip: grip),
            ],
            if (every == 0 || bookless) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// The other pages of business across borders, all of their names in sight.
  Widget _beside(BuildContext context) {
    final strings = Strings.of(context);

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        for (final (key, page) in <(String, Widget Function())>[
          ('kinds', () => SupplyKindsScreen(auth: auth, filters: filters)),
          ('dealings', () => DealingsScreen(auth: auth, filters: filters)),
          ('presence', () => PresenceScreen(auth: auth, filters: filters)),
          ('parties', () => RelatedPartiesScreen(auth: auth, filters: filters)),
          ('agreements', () => AgreementsScreen(auth: auth, filters: filters)),
          ('pricing', () => PricingFilesScreen(auth: auth, filters: filters)),
          ('treaties', () => TreatiesScreen(auth: auth, filters: filters)),
          ('entities', () => EntitiesComparedScreen(auth: auth, filters: filters)),
        ])
          Act(
            strings('legal.crossBorder.tabs.$key'),
            after: Signs.onward,
            onPressed: () => openAndReturn(context, page()),
          ),
      ],
    );
  }

  /// What repeats without a document of its own. A transfer of data has no invoice, so this is the only place it can be
  /// seen or recorded.
  Widget _kinds(BuildContext context, List<Json> kinds) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return RowPanel(
      title: said('classes'),
      about: said(kinds.isEmpty ? 'noClasses' : 'classesNote'),
      foot: _mayWrite
          ? ActRow([
              RecordAct.asking(
                said('describeClass'),
                () => SupplyActs(context, auth, entity).describeClass(),
                quiet: true,
              ),
            ], done: (_) => SectionedPage.refresh(context))
          : null,
      children: [
        for (final one in kinds)
          EntryRow(
            name: isolated('${one['title']}'),
            about: [periodOf(context, one), ?missingText(strings, one['missing'])].join('\n').ifAny,
            state: one['direction'] == 'undetermined'
                ? null
                : NewsMark(strings('legal.crossBorder.direction.${one['direction']}')),
            goesOn: true,
            onTap: () => _open(context, 'classes', one['id']),
            beneath: Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: SupplyWay(
                from: endOf(strings, mapOf(one['countries']), 'dispatch_country'),
                to: endOf(strings, mapOf(one['countries']), 'destination_country'),
                isWhole: one['direction'] != 'undetermined',
              ),
            ),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json row, Json meta) {
    final strings = Strings.of(context);
    final document = mapOf(row['document']);
    final settled = row['direction'] != 'undetermined';
    final party = document['counterparty'];
    final way = routeText(strings, row['countries']);

    return EntryRow(
      name: isolated('${party ?? document['name']}'),
      figure: switch (figureOf(document['amount'])) {
        final amount? => Figure(amount),
        null => null,
      },
      about: [
        together(strings, [
          if (party != null) isolated('${document['name']}'),
          if (strings('legal.crossBorder.supply.type.${document['type']}') case final type)
            party == null ? type : amidLine(type),
          formatsOf(context).date('${document['date']}'),
          if (party == null && meta['names_withheld'] != true) strings('legal.shared.notRecorded'),
        ]),
        ?way,
        if (row['is_described'] == true) ?missingText(strings, row['missing']),
      ].join('\n'),
      // Most have no direction yet: that is the usual state and has no word here.
      state: settled
          ? NewsMark(
              strings('legal.crossBorder.direction.${row['direction']}'),
              news: News.good,
              isQuiet: true,
            )
          : null,
      goesOn: true,
      onTap: () => _open(context, 'documents', row['id']),
    );
  }
}

/// The first document nobody has said anything of, with whom and over how much, and the form that fills it.
class _Next extends StatelessWidget {
  const _Next(this.row, {required this.home, required this.act, required this.onOpen, this.grip});

  final Json row;
  final String? home;

  /// Null where this reader describes nothing.
  final RecordAct? act;
  final VoidCallback onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final document = mapOf(row['document']);
    final party = document['counterparty'];

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.crossBorder.supply.next'))),
            Semantics(
              button: true,
              child: InkWell(
                onTap: onOpen,
                borderRadius: BorderRadius.circular(Corner.inner),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    NameText(
                      isolated('${party ?? document['name']}'),
                      style: context.type.titleLarge,
                    ),
                    if (figureOf(document['amount']) case final amount?)
                      Figure(amount, size: FigureSize.head),
                    SmallWords([
                      together(strings, [
                        if (party != null) isolated('${document['name']}'),
                        formatsOf(context).date('${document['date']}'),
                        if (routeText(strings, row['countries']) case final way?) amidLine(way),
                      ]),
                    ]),
                  ],
                ),
              ),
            ),
            if (act != null) ActRow([act], fill: true, done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }
}
