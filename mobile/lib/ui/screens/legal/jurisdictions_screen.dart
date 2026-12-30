/// Every country and place on record, and how much of its law is held here.
///
/// Being on the list is not being supported. The word beside each place is worked out by the server
/// from what was approved and signed, and no share of the law is given: nobody knows its size.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Caution;
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'law_drawings.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'place_acts.dart';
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

  Desk get desk => widget.desk;

  int _inForce(Placed row) => (mapOf(row.place['held'])['in_force'] as num?)?.toInt() ?? 0;

  Future<void> _open(Placed row) async {
    await openPlace(context, desk, row.place['id']);
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final places = widget.places;
    final keeping = desk.keepsSources
        ? PlacesActs(
            desk: desk,
            missing: (widget.meta['first_places_missing'] as num?)?.toInt() ?? 0,
          )
        : null;

    if (places.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Blank(
          sign: Signs.map,
          title: strings('legal.place.none'),
          body: strings('legal.place.noneBody'),
          act: keeping,
        ),
      );
    }

    final held = [
      for (final row in places)
        if (_inForce(row) > 0) row,
    ]..sort((a, b) => _inForce(b).compareTo(_inForce(a)));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(
            above: (grip) => _lead(context, strings, held, grip),
            below: (grip) => _list(context, strings, keeping, grip),
          )
        else ...[
          _lead(context, strings, held),
          _list(context, strings, keeping),
        ],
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

  /// The places with law, each as its seal: the fullest beside how many there are, the others under them.
  Widget _lead(BuildContext context, Strings strings, List<Placed> held, [Cuts? grip]) {
    const most = 10;

    return Tile(
      title: strings('legal.place.withLaw'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: MetricText(
                        counted(widget.meta['with_law_in_force']),
                        kind: MetricKind.count,
                        style: FigureSize.lead.style(context),
                      ),
                    ),
                  ),
                  if (held.firstOrNull case final first?)
                    _Sealed(first, onTap: () => _open(first), isFirst: true),
                ],
              ),
              if (held.length > 1)
                LayoutBuilder(
                  builder: (context, room) {
                    final letters = MediaQuery.textScalerOf(context).scale(10) / 10;
                    final across = (room.maxWidth / (92 * letters)).floor().clamp(2, 6);

                    return Wrap(
                      runSpacing: Space.three,
                      children: [
                        for (final row in held.skip(1).take(most - 1))
                          SizedBox(
                            width: (room.maxWidth / across).floorToDouble(),
                            child: _Sealed(row, onTap: () => _open(row)),
                          ),
                      ],
                    );
                  },
                ),
              // The foot of the piece keeps half of its width where the list grips into it.
              FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  strings.plural('legal.place.sealMeans', _of),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// The subjects every place is looked at under.
  int get _of => (mapOf(widget.places.first.place['held'])['of'] as num?)?.toInt() ?? 0;

  /// The countries, each opening on the places in it, and those nobody has written about by their names after them.
  Widget _list(BuildContext context, Strings strings, Widget? keeping, [Cuts? grip]) {
    final found = [
      for (final row in widget.places)
        if (isAsked(row, _words)) row,
    ];
    final looks = _words.trim().isNotEmpty;
    final groups = <List<Placed>>[];
    for (final row in widget.places) {
      row.within.isEmpty ? groups.add([row]) : groups.last.add(row);
    }
    bool isBare(List<Placed> group) => group.every((row) => _nothingToSay(row));
    final written = [
      for (final group in groups)
        if (!isBare(group)) group,
    ]..sort((a, b) => _inForce(b.first).compareTo(_inForce(a.first)));
    final bare = [
      for (final group in groups)
        if (isBare(group)) group,
    ];

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.place.list'))),
            const SizedBox(height: Space.two),
            Row(
              spacing: Space.three,
              children: [
                Expanded(
                  child: Text(
                    strings.plural('legal.place.onTheList', widget.places.length),
                    style: context.type.bodySmall,
                  ),
                ),
                if (widget.places.length > _many)
                  FindPick(
                    term: _words,
                    says: strings('legal.place.find'),
                    onFind: (words) => setState(() => _words = words),
                  ),
              ],
            ),
            if (looks && found.isEmpty)
              Blank(room: Room.row, title: strings('legal.place.noneMatch'))
            else if (looks)
              for (final row in found) _row(strings, row, saysWhere: true)
            else ...[
              for (final group in written)
                if (group.length == 1)
                  _row(strings, group.first)
                else
                  _country(context, strings, group),
              if (bare.isNotEmpty)
                FoldRow(
                  name: strings('legal.place.nothingHeld'),
                  about: formatsOf(context).list([
                    for (final group in bare) isolated(nameOf(strings, group.first.place) ?? ''),
                  ]),
                  within: (context) => _Names([for (final group in bare) ...group], onOpen: _open),
                ),
            ],
            if (keeping != null) ...[const SizedBox(height: Space.two), keeping],
          ],
        ),
      ),
    );
  }

  /// Nothing is recorded there and nothing is to be known about it.
  bool _nothingToSay(Placed row) =>
      row.place['is_switched_off'] != true &&
      row.place['certified'] == null &&
      lawHeld(Strings.of(context), mapOf(row.place['held'])) == null &&
      lawInvented(Strings.of(context), mapOf(row.place['held'])) == null;

  Widget _country(BuildContext context, Strings strings, List<Placed> group) {
    final (written, bare) = (<Placed>[], <Placed>[]);
    for (final row in group.skip(1)) {
      (_nothingToSay(row) ? bare : written).add(row);
    }
    String names(List<Placed> rows, int most) => formatsOf(context).list([
      for (final row in rows.take(most)) isolated(nameOf(strings, row.place) ?? ''),
      if (rows.length > most) strings.plural('legal.place.morePlaces', rows.length - most),
    ]);

    return FoldRow(
      name: isolated(nameOf(strings, group.first.place) ?? ''),
      state: _state(strings, group.first),
      about: names([...written, ...bare], written.isEmpty ? 2 : written.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _row(strings, group.first),
          for (final row in written) _row(strings, row),
          if (bare.isNotEmpty) ...[
            Padding(
              padding: const EdgeInsets.only(top: Space.two, bottom: Space.one),
              child: Text(strings('legal.place.nothingHeld'), style: context.type.bodySmall),
            ),
            _Names(bare, onOpen: _open),
          ],
        ],
      ),
    );
  }

  /// Only what is not the usual course: a place that is switched off, or one somebody signed for.
  NewsMark? _state(Strings strings, Placed row) => row.place['is_switched_off'] == true
      ? NewsMark(strings('legal.place.off.is'), news: News.watch)
      : row.place['certified'] != null
      ? NewsMark(saidOf(strings, row.place['support']) ?? '', news: News.good)
      : null;

  Widget _row(Strings strings, Placed row, {bool saysWhere = false}) {
    final place = row.place;
    final signed = mapOrNull(place['certified']);

    return EntryRow(
      name: isolated(nameOf(strings, place) ?? ''),
      state: _state(strings, row),
      about: together(strings, [
        saidOf(strings, place['level_name']),
        if (row.within.lastOrNull case final above? when saysWhere)
          strings('legal.place.partOf', {'place': named(above)}),
        lawHeld(strings, mapOf(place['held'])) ?? strings('legal.place.nothingHeld'),
        lawInvented(strings, mapOf(place['held'])),
        // That nobody signed is said on the place's own page. Here it would be said on every row.
        if (signed != null)
          strings('legal.source.signedBy', {
            'name': named(signed['by']),
            'qualification': named(signed['qualification']),
            'date': isolated(formatsOf(context).date(signed['at'] as String?)),
          }),
      ]),
      goesOn: true,
      onTap: () => _open(row),
    );
  }
}

/// A place as its seal with its name, pressed as a whole.
class _Sealed extends StatelessWidget {
  const _Sealed(this.row, {required this.onTap, this.isFirst = false});

  final Placed row;
  final VoidCallback onTap;

  /// The fullest of them, drawn large.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final held = mapOf(row.place['held']);
    int count(String key) => (held[key] as num?)?.toInt() ?? 0;
    final name = isolated(nameOf(strings, row.place) ?? '');

    return Semantics(
      button: true,
      label: together(strings, [name, lawHeld(strings, held)]),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.one,
          children: [
            LawSeal(
              inForce: count('in_force'),
              notYet: count('in_preparation'),
              of: count('of'),
              wide: isFirst ? 124 : 64,
              middle: Digits(
                Decimal.tryParse('${count('in_force')}'),
                style: (isFirst ? FigureSize.head : FigureSize.row).style(context),
              ),
            ),
            Text(
              name,
              textAlign: TextAlign.center,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: isFirst ? context.type.titleSmall : context.type.bodySmall,
            ),
          ],
        ),
      ),
    );
  }
}

/// Places of which there is only the name to say.
class _Names extends StatelessWidget {
  const _Names(this.rows, {required this.onOpen});

  final List<Placed> rows;
  final void Function(Placed row) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.one,
      children: [
        for (final row in rows)
          Act(
            isolated(nameOf(strings, row.place) ?? ''),
            kind: ActKind.usual,
            onPressed: () => onOpen(row),
          ),
      ],
    );
  }
}
