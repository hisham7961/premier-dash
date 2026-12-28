/// Every country and place on record, and how much of its law is held here.
///
/// Being on the list is not being supported. The word beside each place is worked out by the server
/// from what was approved and signed, and no share of the law is given: nobody knows its size.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'place_acts.dart';
import 'searched_list.dart';
import 'source_pieces.dart' show SourceRights;

class JurisdictionsScreen extends StatelessWidget {
  const JurisdictionsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    // A place belongs to no company.
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.jurisdictions,
      title: Strings.of(context)('legal.place.title'),
      auth: auth,
      filters: filters,
      regions: (context, _) => [
        AsyncSection<Json>(
          rows: 8,
          panel: true,
          load: desk.rules.places,
          builder: (context, answer) => _Places(
            desk: desk,
            places: inTree(Strings.of(context), rowsOf(answer['data'])),
            meta: mapOf(answer['meta']),
          ),
        ),
      ],
    );
  }
}

class _Places extends StatefulWidget {
  const _Places({required this.desk, required this.places, required this.meta});

  final Desk desk;
  final List<Placed> places;
  final Json meta;

  @override
  State<_Places> createState() => _PlacesState();
}

class _PlacesState extends State<_Places> {
  /// Fewer than this are read at a glance.
  static const _many = 10;

  String _words = '';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final places = widget.places;
    final keeping = widget.desk.keepsSources
        ? PlacesActs(
            desk: widget.desk,
            missing: (widget.meta['first_places_missing'] as num?)?.toInt() ?? 0,
          )
        : null;

    if (places.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            StateBlock(
              state: LoadState.empty,
              title: strings('legal.place.none'),
              body: strings('legal.place.noneBody'),
            ),
            ?keeping,
          ],
        ),
      );
    }

    final found = [
      for (final row in places)
        if (isAsked(row, _words)) row,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.place.withLaw'),
          metric: counted(widget.meta['with_law_in_force']),
          kind: MetricKind.count,
          scope: [ProseText(strings.plural('legal.place.onTheList', places.length), style: small)],
        ),
        FirstFew(
          key: ValueKey(_words),
          count: found.length,
          most: 14,
          builder: (context, shown, more) => RowsCard(
            title: strings('legal.place.list'),
            head: [
              if (places.length > _many)
                SearchField(
                  label: strings('legal.place.find'),
                  hint: '',
                  value: _words,
                  onChanged: (words) => setState(() => _words = words),
                ),
            ],
            rows: [for (final row in found.take(shown)) _row(strings, row)],
            foot: [...more, ?keeping],
            empty: strings('legal.place.noneMatch'),
          ),
        ),
        ExplainNotes([
          strings('legal.place.howList'),
          strings('legal.place.howWord'),
          strings('legal.place.howNoShare', {
            'n': formatsOf(context)
                .count((mapOf(places.first.place['held'])['of'] as num?)?.toInt() ?? 0),
          }),
        ], title: strings('legal.place.howItWorks')),
      ],
    );
  }

  Widget _row(Strings strings, Placed row) {
    final place = row.place;
    final signed = mapOrNull(place['certified']);

    return RowTile(
      title: isolated(nameOf(strings, place) ?? ''),
      chips: [
        if (place['is_switched_off'] == true)
          StatusChip(strings('legal.place.off.is'), tone: PremierColors.of(context).warning)
        else
          StatusChip(
            saidOf(strings, place['support']) ?? '',
            tone: supportTone(context, mapOf(place['support'])['code']),
          ),
      ],
      lines: [
        together(strings, [
          saidOf(strings, place['level_name']),
          if (row.within.lastOrNull case final above?)
            strings('legal.place.partOf', {'place': named(above)}),
        ]),
        lawHeld(strings, mapOf(place['held'])) ?? strings('legal.place.nothingHeld'),
        lawInvented(strings, mapOf(place['held'])),
        // That nobody signed is said on the place's own page. Here it would be said on every row.
        if (signed != null)
          strings('legal.source.signedBy', {
            'name': named(signed['by']),
            'qualification': named(signed['qualification']),
            'date': isolated(formatsOf(context).date(signed['at'] as String?)),
          }),
      ],
      onTap: () async {
        await openPlace(context, widget.desk, place['id']);
        if (mounted) await SectionedPage.refresh(context);
      },
    );
  }
}
