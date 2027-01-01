/// The weights behind the scores of the tower: what counts how much, who changed it and why. Other weights are proposed
/// on the web, where the password is asked for again.
///
/// What makes the health of a company is weighed otherwise for each kind of company, out of the same areas: those lie
/// under each other on the piece that leads, an area in one colour through all of them. Every other score is a row with
/// its own band, and opens to its parts.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/area_pieces.dart' show SmallWords;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/charts.dart' show hueOfPart;
import '../enterprise_page.dart';

class WeightsScreen extends StatelessWidget {
  const WeightsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.weights',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<List<Json>>(
        key: ValueKey('${subject.desk}'),
        rows: 6,
        panel: true,
        load: TowerRepository(subject.desk).weights,
        builder: (context, scores) => _Weights(
          scores,
          opens: (request) => legalLink(
            context,
            '/strategy/decisions/requests/$request?entity=${subject.companies.single['id']}',
            auth: auth,
            filters: filters,
          ),
        ),
      ),
    ],
  );
}

String _named(Strings strings, Json one) =>
    '${strings.isArabic ? one['name_ar'] ?? one['name'] : one['name']}';

/// As the server says it: a weight may have places after its point.
String _weightOf(Json part) => '${part['weight']}';

class _Weights extends StatelessWidget {
  const _Weights(this.scores, {required this.opens});

  final List<Json> scores;

  /// The way to the request that would change weights.
  final VoidCallback? Function(Object request) opens;

  static const _kinds = 'tower.health.';
  static const _first = 'tower.priority';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (scores.isEmpty) return Tile(child: Blank(title: strings('enterprise.tower.noScores')));

    final alike = scores.where((one) => '${one['key']}'.startsWith(_kinds)).toList();
    final kinds = alike.length > 1 ? alike : const <Json>[];
    final others = [
      for (final one in scores)
        if (!kinds.contains(one)) one,
    ];
    final waiting = [
      for (final one in scores)
        if (one['proposal'] != null) one,
    ];
    final next = waiting.isNotEmpty ? (Cuts? grip) => _waiting(context, waiting, grip) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (kinds.isNotEmpty && next != null && Gripping.isFor(context))
          Gripping(
            above: next,
            below: (grip) => _Kinds(kinds, grip: grip),
            beneath: [if (others.isNotEmpty) _others(context, others)],
          )
        else ...[
          ?next?.call(null),
          if (kinds.isNotEmpty) _Kinds(kinds),
          if (others.isNotEmpty) _others(context, others),
        ],
      ],
    );
  }

  /// Other weights hold once another person has approved them: that waits on lime where this reader can open it.
  Widget _waiting(BuildContext context, List<Json> waiting, Cuts? grip) {
    final strings = Strings.of(context);
    final ways = [
      for (final one in waiting)
        switch (mapOf(one['proposal'])['approval_id']) {
          final Object id => opens(id),
          null => null,
        },
    ];

    return Tile(
      rank: ways.any((way) => way != null) ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(strings('legal.approval.changes.title')),
            for (final (at, one) in waiting.indexed) ...[
              Text(_named(strings, one), style: FigureSize.head.words(context)),
              SmallWords([
                strings('enterprise.tower.waits', {
                  'by': isolated(
                    '${mapOf(one['proposal'])['by'] ?? strings('enterprise.tower.somebody')}',
                  ),
                }),
              ]),
              if (ways[at] case final way?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    strings('enterprise.tower.openRequest'),
                    kind: at == 0 ? ActKind.main : ActKind.usual,
                    onPressed: way,
                  ),
                ),
            ],
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// Every other score in words, the heaviest of its parts first; what decides which matter comes first stands open.
  Widget _others(BuildContext context, List<Json> others) {
    final strings = Strings.of(context);
    final standing = _standing(strings, others);
    final order = [
      ...others.where((one) => one['key'] == _first),
      ...others.where((one) => one['key'] != _first),
    ];

    return RowPanel(
      foot: SmallWords([?standing.once, strings('enterprise.tower.weightsSay')]),
      children: [
        for (final one in order)
          FoldRow(
            name: _named(strings, one),
            about: _weighed(strings, [
              for (final part in rowsOf(one['parts'])) (_named(strings, part), _weightOf(part)),
            ]),
            isAboutKept: false,
            isOpen: one['key'] == _first,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                InHue(
                  (hues) => hues.violet,
                  child: Bars([
                    for (final part in rowsOf(one['parts']))
                      Bar(_named(strings, part), Decimal.tryParse('${part['weight']}')),
                  ]),
                ),
                SmallWords([...standing.own(one), ..._changes(strings, one)]),
              ],
            ),
          ),
      ],
    );
  }
}

String _weighed(Strings strings, List<(String, String)> parts) => [
  for (final (part, weight) in parts)
    strings('enterprise.tower.partWeight', {'part': part, 'weight': weight}),
].join(strings.isArabic ? '، ' : ', ');

/// In which version the weights stand and from how much of them on a score is told: once for all of [scores] where they
/// agree on it, and beside each of them where they do not.
({String? once, List<String> Function(Json one) own}) _standing(
  Strings strings,
  List<Json> scores,
) {
  final says = [
    (Json one) => strings('enterprise.tower.version', {'version': one['version']}),
    (Json one) =>
        strings('enterprise.tower.least', {'percent': isolated('${one['least_coverage']}%')}),
  ];
  final alike = [for (final say in says) scores.map(say).toSet().length == 1];

  return (
    once: alike.contains(true)
        ? [
            for (final (at, say) in says.indexed)
              if (alike[at]) say(scores.first),
          ].join('. ')
        : null,
    own: (one) => [
      for (final (at, say) in says.indexed)
        if (!alike[at]) say(one),
    ],
  );
}

List<String> _changes(Strings strings, Json one) => [
  for (final its in rowsOf(one['history']))
    strings('enterprise.tower.changed', {
      'version': its['version'],
      'by': isolated('${its['by'] ?? strings('enterprise.tower.somebody')}'),
      'when': dayIn(strings, its['since']),
      'why': isolated('${its['because']}'),
    }),
];

typedef _Part = ({HueStep Function(Spectrum hues) hue, String weight, String name});

/// What counts how much as one band, each part as wide as its weight, with the weight written in it.
class _Band extends StatelessWidget {
  const _Band(this.parts, {this.held, this.onHold});

  final List<_Part> parts;

  /// The part the finger holds: the others step back.
  final String? held;
  final ValueChanged<String>? onHold;

  /// How wide a part stands, to the last of the four places a weight may have.
  static int _wide(_Part part) => ((double.tryParse(part.weight) ?? 0) * 10000).round();

  @override
  Widget build(BuildContext context) => Semantics(
    label: [for (final part in parts) '${part.name} ${part.weight}']
        .join(Strings.of(context).isArabic ? '، ' : ', '),
    excludeSemantics: true,
    child: ClipRRect(
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Row(
        spacing: Space.one / 2,
        children: [
          for (final part in parts)
            if (_wide(part) > 0)
              Expanded(
                flex: _wide(part),
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: onHold == null ? null : () => onHold!(part.name),
                  child: AnimatedOpacity(
                    duration: Time.quick,
                    opacity: held == null || held == part.name ? 1 : 0.3,
                    child: ColoredBox(
                      color: part.hue(context.hues).hue,
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: Space.two),
                        child: Text(
                          part.weight,
                          textAlign: TextAlign.center,
                          style: context.type.labelLarge?.copyWith(
                            color: part.hue(context.hues).on,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
        ],
      ),
    ),
  );
}

/// The health of a company by its kind: the same areas weighed otherwise, each kind on its own band.
class _Kinds extends StatefulWidget {
  const _Kinds(this.kinds, {this.grip});

  final List<Json> kinds;
  final Cuts? grip;

  @override
  State<_Kinds> createState() => _KindsState();
}

class _KindsState extends State<_Kinds> {
  String? _held;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(builder: _within),
  );

  Widget _within(BuildContext context) {
    final strings = Strings.of(context);
    // The areas in the order of the kind that has most of them, so that one keeps its colour and its place.
    final areas = <String, String>{};
    for (final kind in [
      ...widget.kinds,
    ]..sort((a, b) => rowsOf(b['parts']).length - rowsOf(a['parts']).length)) {
      for (final part in rowsOf(kind['parts'])) {
        areas.putIfAbsent('${part['key']}', () => _named(strings, part));
      }
    }
    final order = areas.keys.toList();
    List<_Part> partsOf(Json kind) => [
      for (final (at, key) in order.indexed)
        for (final part in rowsOf(kind['parts']))
          if (part['key'] == key)
            (hue: (hues) => hueOfPart(at, hues), weight: _weightOf(part), name: areas[key]!),
    ];
    final standing = _standing(strings, widget.kinds);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        BesideGrip(widget.grip, child: Headline(strings('enterprise.tower.kinds'))),
        Drawing(
          says: strings('enterprise.tower.kinds'),
          readout: standing.once == null ? null : SmallWords([standing.once!]),
          rows: [
            for (final kind in widget.kinds)
              (
                _named(strings, kind),
                _weighed(strings, [for (final part in partsOf(kind)) (part.name, part.weight)]),
              ),
          ],
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                children: [
                  for (final (at, key) in order.indexed)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        HueMark((hues) => hueOfPart(at, hues)),
                        Text(
                          areas[key]!,
                          style: context.type.labelMedium?.copyWith(
                            color: _held == areas[key] ? context.shades.text : null,
                          ),
                        ),
                      ],
                    ),
                ],
              ),
              for (final kind in widget.kinds)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    Text(_named(strings, kind), style: context.type.titleSmall),
                    _Band(
                      partsOf(kind),
                      held: _held,
                      onHold: (name) => setState(() => _held = _held == name ? null : name),
                    ),
                    if ([...standing.own(kind), ..._changes(strings, kind)] case final own
                        when own.isNotEmpty)
                      SmallWords(own),
                  ],
                ),
            ],
          ),
        ),
      ],
    );
  }
}
