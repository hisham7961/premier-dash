/// Supplies with a party in another country, and what is still to be said about each.
///
/// It leads with how many have no direction yet. A foreign address on an invoice is not an export,
/// and most of these have nothing else on record. A company that is not on Odoo has no documents to
/// list: the lead says so, nothing stands at nought, and what it supplies is described by hand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'agreements_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'crossing_screen.dart';
import 'dated_records.dart';
import 'dealings_screen.dart';
import 'entities_compared_screen.dart';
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
      regions: (context, subject) {
        final api = CrossBorderRepository(auth.api, subject.entityId);

        return [
          AsyncSection<Json>(
            load: () => api.crossings({...subject.period.span, 'per_page': 1}),
            panel: true,
            rows: 4,
            builder: (context, answer) =>
                _Summary(answer, auth: auth, filters: filters, entity: subject.entityId),
          ),
          _Documents(auth: auth, entity: subject.entityId, period: subject.period),
        ];
      },
    );
  }
}

class _Summary extends StatelessWidget {
  const _Summary(this.answer, {required this.auth, required this.filters, required this.entity});

  final Json answer;
  final AuthController auth;
  final FiltersController filters;
  final int entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final meta = mapOf(answer['meta']);
    final counts = mapOf(meta['directions']);
    int count(String direction) => (counts[direction] as num?)?.toInt() ?? 0;
    final every = directions.fold(0, (sum, one) => sum + count(one));
    final bookless = withoutBooks(meta);
    final covered = formatsOf(context).range('${meta['from']}', '${meta['to']}');
    // How many there are of how many, and what is known to be missing from that.
    final scope = bookless == null
        ? [
            strings.plural('legal.crossBorder.supply.outOf', every, {'period': covered}),
            ?ofItsBooks(strings, meta),
          ]
        : [?covered, strings('legal.crossBorder.supply.byHand')];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.crossBorder.supply.lead'),
          metric: bookless ?? counted(counts['undetermined']),
          kind: MetricKind.count,
          scope: [for (final line in scope) ProseText(line, style: small)],
        ),
        if (bookless == null)
          FigureStrip(
            figures: [
              for (final one in directions)
                if (one != 'undetermined')
                  StripFigure(
                    strings('legal.crossBorder.direction.$one'),
                    counted(counts[one]),
                    kind: MetricKind.count,
                  ),
            ],
          ),
        WaysOn([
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
            (
              title: strings('legal.crossBorder.tabs.$key'),
              figure: null,
              signal: Signal.none,
              page: page,
            ),
        ]),
        _Kinds(rowsOf(answer['classes']), auth: auth, entity: entity),
      ],
    );
  }
}

/// What repeats without a document of its own. A transfer of data has no invoice, so this is the
/// only place it can be seen or recorded.
class _Kinds extends StatelessWidget {
  const _Kinds(this.kinds, {required this.auth, required this.entity});

  final List<Json> kinds;
  final AuthController auth;
  final int entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return Panel(
      title: said('classes'),
      note: kinds.isEmpty ? null : said('classesNote'),
      rows: [
        if (kinds.isEmpty) NothingYet(said('noClasses')),
        for (final one in kinds)
          RecordRow(
            title: isolated('${one['title']}'),
            end: StateChip(
              strings('legal.crossBorder.direction.${one['direction']}'),
              directionSignal(one['direction']),
            ),
            lines: [
              periodOf(context, one),
              missingText(strings, one['missing']) ?? routeText(strings, one['countries']),
            ],
            onTap: () => openAndReturn(
              context,
              CrossingScreen(auth: auth, entity: entity, about: 'classes', id: idOf(one['id'])),
            ),
          ),
      ],
      foot: auth.may('legal.manage_obligations')
          ? ActRow([
              RecordAct.asking(
                said('describeClass'),
                () => SupplyActs(context, auth, entity).describeClass(),
              ),
            ], done: (_) => SectionedPage.refresh(context))
          : null,
    );
  }
}

class _Documents extends StatelessWidget {
  const _Documents({required this.auth, required this.entity, required this.period});

  final AuthController auth;
  final int entity;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String said(String key) => strings('legal.crossBorder.supply.$key');

    return FindList(
      title: said('list'),
      note: said('listNote'),
      hint: said('search'),
      ask: (query) => CrossBorderRepository(auth.api, entity).crossings({...period.span, ...query}),
      filters: (_) => [
        FormAsk.choice('direction', said('directionLabel'), [
          for (final one in directions) (one, strings('legal.crossBorder.direction.$one'), null),
        ]),
      ],
      said: (name, value, _) =>
          name == 'direction' ? strings('legal.crossBorder.direction.$value') : null,
      none: (_) => said('none'),
      whyNone: (meta) => withoutBooks(meta) == null ? null : ofItsBooks(strings, meta),
      notes: (meta) => [
        if ((meta['same_country'] as num? ?? 0) > 0)
          strings.plural(
            'legal.crossBorder.supply.sameCountry',
            (meta['same_country'] as num).toInt(),
          ),
        if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
        if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
        ?inLanguage(strings, meta['note'], meta['note_ar']),
      ],
      row: (row, meta) {
        final document = mapOf(row['document']);
        final settled = row['direction'] != 'undetermined';
        final direction = strings('legal.crossBorder.direction.${row['direction']}');

        return RecordRow(
          title: isolated('${document['name']}'),
          end: switch (figureOf(document['amount'])) {
            final amount? => MetricText(amount),
            null => null,
          },
          lines: [
            if (meta['names_withheld'] != true)
              document['counterparty'] == null
                  ? strings('legal.shared.notRecorded')
                  : named(document['counterparty']),
          ],
          children: [
            FigureRow(
              start: ProseText(
                together(strings, [
                  strings('legal.crossBorder.supply.type.${document['type']}'),
                  formats.date('${document['date']}'),
                ]),
                style: small,
              ),
              // Most have no direction yet, so that is said quietly and the settled ones stand out.
              end: settled ? StateChip(direction, Signal.none) : Text(direction, style: small),
            ),
            for (final line in [
              routeText(strings, row['countries']),
              if (row['is_described'] == true) missingText(strings, row['missing']),
            ])
              if (line != null) ProseText(line, style: small),
          ],
          onTap: () => openAndReturn(
            context,
            CrossingScreen(auth: auth, entity: entity, about: 'documents', id: idOf(row['id'])),
          ),
        );
      },
    );
  }
}
