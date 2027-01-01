/// Which pairs of countries somebody has looked at for a treaty, and the treaties on record.
///
/// A pair with nothing on record is one nobody has looked at. The page never says that two
/// countries have no treaty, and one that is recorded and not yet in force is told apart from both.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../data/legal_choices.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/states.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'common_asks.dart' show entitiesInView;
import 'dated_records.dart' show periodOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'paper_pieces.dart';
import 'treaty_acts.dart';
import 'treaty_pieces.dart';
import 'treaty_screen.dart';

typedef _Known = ({List<Json> places, int? home, Json register});

class TreatiesScreen extends StatefulWidget {
  const TreatiesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<TreatiesScreen> createState() => _TreatiesScreenState();
}

class _TreatiesScreenState extends State<TreatiesScreen> {
  AuthController get auth => widget.auth;
  FiltersController get filters => widget.filters;

  /// What was read last. The country the page is seen from is chosen over it, in the frame.
  _Known? _known;

  /// The country whose ways were read, and the one they could not be read of. What is to be done next does not hang on them.
  int? _readOf;
  int? _unreadOf;

  Future<Json> _coverage(int from) async {
    try {
      final answer = await TreatiesRepository(auth.api).coverage(from);
      if (mounted) {
        setState(() {
          _readOf = from;
          _unreadOf = null;
        });
      }

      return answer;
    } catch (_) {
      // What was read before stays on the page, and the next step with it.
      if (mounted && _readOf != from) {
        setState(() {
          _readOf = null;
          _unreadOf = from;
        });
      }
      rethrow;
    }
  }

  /// Seen from the country of the entity the center is looking at. An entity can sit in a part of a
  /// country, and a treaty binds the whole of it.
  Future<_Known> _load() async {
    final [
      places as List<Json>,
      entities as List<Json>,
      register as Json,
    ] = await Future.wait<Object>([
      LegalChoices(auth.api).places(),
      entitiesInView(auth, filters),
      TreatiesRepository(auth.api).treaties(),
    ]);
    final country = mapOf(filters.legal.entityIn(entities)?['jurisdiction'])['country_code'];
    final home = places
        .where((place) => place['level'] == 'country' && place['country_code'] == country)
        .firstOrNull;
    final known = (
      places: places,
      home: home == null ? null : idOf(home['id']),
      register: register,
    );
    if (mounted) setState(() => _known = known);

    return known;
  }

  /// The country the center is looking at. A treaty binds the whole of one, so a part of a country
  /// stands for it.
  int? _from(_Known known) {
    var place = known.places.where((one) => one['id'] == filters.legal.place).firstOrNull;
    while (place != null && place['level'] != 'country') {
      final above = place['parent_id'];
      place = known.places.where((one) => one['id'] == above).firstOrNull;
    }

    return place == null ? known.home : idOf(place['id']);
  }

  String? _nameOf(Strings strings, _Known known, int? country) => nameOf(
    strings,
    known.places.where((place) => country != null && place['id'] == country).firstOrNull,
  );

  Future<void> _choose(_Known known) async {
    final strings = Strings.of(context);
    final from = _from(known);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.crossBorder.treaty.seenFrom'),
      value: from == null ? '' : '$from',
      choices: countriesOnRecord(strings, known.places),
    );
    if (chosen != null) filters.legal.choosePlace(int.parse(chosen));
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: filters.legal,
    builder: (context, _) {
      final strings = Strings.of(context);
      final known = _known;

      return LegalPage(
        module: LegalModule.crossBorder,
        // An adviser from outside reads it as part of what they have of the law, not of its trade abroad.
        page: auth.fromOutside ? 'legal.rules' : 'legal.treaties',
        title: strings('legal.crossBorder.tabs.treaties'),
        auth: auth,
        filters: filters,
        hasSides: true,
        pick: known == null || countriesOnRecord(strings, known.places).isEmpty
            ? null
            : ScopePick(
                label: strings('legal.crossBorder.treaty.seenFrom'),
                value:
                    _nameOf(strings, known, _from(known)) ??
                    strings('legal.crossBorder.treaty.seenFrom'),
                onTap: () => _choose(known),
              ),
        regions: (context, _) => [
          AsyncSection<_Known>(load: _load, rows: 6, panel: true, builder: _page),
        ],
      );
    },
  );

  Widget _page(BuildContext context, _Known known) {
    final from = _from(known);
    final treaties = rowsOf(known.register['data']);
    final first = treaties.isEmpty ? _first(context) : null;
    final register = treaties.isEmpty ? null : _Register(known.register, auth: auth, onOpen: _open);

    if (from == null) return Sides([?first?.call(null), ?register]);
    final next = first ?? _next(context, treaties);

    return Sides([
      AsyncSection<Json>(
        key: ValueKey(from),
        called: Strings.of(context)('legal.crossBorder.treaty.lead'),
        load: () => _coverage(from),
        rows: 4,
        panel: true,
        builder: (context, answer) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: gripped(
            context,
            above: (grip) =>
                _lead(context, grip, answer, _nameOf(Strings.of(context), known, from)),
            below: next,
          ),
        ),
      ),
      if (_unreadOf == from) ?next?.call(null),
      if (register != null) Aside(register),
    ]);
  }

  Future<void> _open(int treaty) =>
      openAndReturn(context, TreatyScreen(auth: auth, filters: filters, id: treaty));

  /// The treaty of a pair, or which of them where a pair has several.
  Future<void> _openPair(Json pair) async {
    final strings = Strings.of(context);
    final treaties = {
      for (final treaty in rowsOf(pair['treaties']))
        idOf(treaty['treaty_id']): named(titleOf(strings, treaty)),
    };
    final chosen = treaties.length == 1
        ? '${treaties.keys.single}'
        : await showChoiceSheet<String>(
            context,
            title: nameOf(strings, pair['country']) ?? '',
            value: '',
            choices: [for (final MapEntry(:key, :value) in treaties.entries) ('$key', value, null)],
          );
    if (chosen != null && mounted) await _open(int.parse(chosen));
  }

  Widget _lead(BuildContext context, Cuts? grip, Json answer, String? home) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final pairs = rowsOf(answer['data']);

    return Tile(
      title: strings('legal.crossBorder.treaty.lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Figure(
                  counted(mapOf(meta['counts'])['in_force']),
                  kind: MetricKind.count,
                  size: FigureSize.lead,
                ),
                SmallWords([strings.plural('legal.crossBorder.treaty.outOf', pairs.length)]),
              ],
            ),
            if (pairs.isNotEmpty) TreatyWays(home: home ?? '', pairs: pairs, onOpen: _openPair),
            AboveGrip(
              grip,
              child: SmallWords([inLanguage(strings, meta['note'], meta['note_ar'])]),
            ),
          ],
        ),
      ),
    );
  }

  /// No treaty is on record: how one gets there, and for whoever may the act that begins it.
  Widget Function(Cuts? grip) _first(BuildContext context) => (grip) {
    final strings = Strings.of(context);
    final isMine = auth.may('legal.manage_jurisdictions');

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.crossBorder.treaty.register'))),
            Text(strings('legal.crossBorder.treaty.none'), style: context.type.bodyLarge),
            if (isMine)
              ActRow(
                [TreatyActs(context, auth).record().leading],
                fill: true,
                done: (_) => SectionedPage.refresh(context),
              ),
          ],
        ),
      ),
    );
  };

  /// The version that is nearest to being in force. What it says is compared on the page of its treaty,
  /// and there the step is taken.
  Widget Function(Cuts? grip)? _next(BuildContext context, List<Json> treaties) {
    final waiting = [
      for (final treaty in treaties)
        if (waitingVersion(treaty) case final version?) (treaty, version),
    ];
    final next =
        waiting.where((one) => one.$2['state'] == 'verified').firstOrNull ?? waiting.firstOrNull;
    if (next == null) return null;
    final (treaty, version) = next;

    return (grip) => Tile(
      rank: isMyStep(auth, version) ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(stateOfVersion(strings, version))),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  NameText('${version['version_label']}', style: context.type.titleLarge),
                  SmallWords([named(titleOf(strings, treaty)), periodOf(context, version)]),
                ],
              ),
              Act(
                strings('legal.crossBorder.treaty.openIt'),
                kind: isMyStep(auth, version) ? ActKind.main : ActKind.usual,
                onPressed: () => _open(idOf(treaty['id'])),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// The treaties on record, each with the rates it gives while it is in force.
class _Register extends StatelessWidget {
  const _Register(this.answer, {required this.auth, required this.onOpen});

  final Json answer;
  final AuthController auth;
  final void Function(int treaty) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);

    return RowPanel(
      title: strings('legal.crossBorder.treaty.register'),
      about: inLanguage(strings, meta['note'], meta['note_ar']),
      children: [
        for (final treaty in rowsOf(answer['data']))
          EntryRow(
            name: named(titleOf(strings, treaty)),
            about: together(strings, [
              for (final country in rowsOf(treaty['countries'])) nameOf(strings, country),
            ]),
            // The one in force says it with its rates.
            state: switch (standingVersion(treaty)) {
              final version? when !_gives(version) => NewsMark(
                stateOfVersion(strings, version),
                news: version['state'] == 'verified' ? News.watch : News.calm,
              ),
              _ => null,
            },
            beneath: switch (standingVersion(treaty)) {
              final version? when _gives(version) => _Rates(rowsOf(version['rates'])),
              _ => null,
            },
            goesOn: true,
            onTap: () => onOpen(idOf(treaty['id'])),
          ),
        if (auth.may('legal.manage_jurisdictions'))
          ActRow([TreatyActs(context, auth).record()], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }

  static bool _gives(Json version) =>
      version['state'] == 'active' && rowsOf(version['rates']).isNotEmpty;
}

/// The rates in force, each under the payment it is for and with the share it asks for.
class _Rates extends StatelessWidget {
  const _Rates(this.rates);

  final List<Json> rates;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Wrap(
      spacing: Space.five,
      runSpacing: Space.three,
      children: [
        for (final rate in rates)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('legal.crossBorder.payment.${rate['payment_kind']}'),
                style: context.type.bodySmall,
              ),
              Text(
                percentText(rate['rate_percent']) ?? '',
                style: FigureSize.head.style(context).copyWith(color: context.hues.sky.ink),
              ),
              if (rate['minimum_shareholding_percent'] case final share?)
                Text(
                  strings('legal.crossBorder.treaty.ifHeld', {'share': percentText(share)}),
                  style: context.type.bodySmall,
                ),
            ],
          ),
      ],
    );
  }
}
