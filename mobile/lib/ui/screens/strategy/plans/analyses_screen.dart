/// The analyses a company keeps: from which sides it was looked at and from which not, what waits for a word of the
/// reader, and all of them with their points.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../../../models/papers.dart' hide valueText;
import '../office/brief_points.dart' show LargeSentence;
import '../parts/charts.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'first_page.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'studies.$key', args);

String _own(BuildContext context, String key) => Strings.of(context)('strategy.phone.studies.$key');

int _count(Object? raw) => shareOf(raw)?.toInt() ?? 0;

HueStep _hueOfKind(String? kind, Spectrum hues) =>
    hueOfPart(analysisKinds.indexOf(kind ?? '').clamp(0, analysisKinds.length), hues);

class AnalysesScreen extends StatefulWidget {
  const AnalysesScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `{'kind': 'swot', 'state': 'ended'}` as a link names them.
  final Map<String, String> at;

  @override
  State<AnalysesScreen> createState() => _AnalysesScreenState();
}

class _AnalysesScreenState extends State<AnalysesScreen> {
  /// The kind the finger holds: it is read in the lead, and the list under it has no other.
  late String? _kind = analysisKinds.contains(widget.at['kind']) ? widget.at['kind'] : null;

  /// What leads and the list under it both begin with the first page of all that are in use.
  final _firstPage = FirstPage();

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.analyses',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);
      final company = subject.desk.at('');

      return [
        // On a tablet the list stands beside what leads.
        Sides.led([
          // What leads is of all that are in use, however the list under it is narrowed.
          AsyncSection<Json>(
            shape: const LeadShape(),
            load: () => _firstPage.of(company, desk.repository.analyses, const {}, 1),
            builder: (context, answer) => _first(context, rowsOf(answer['data']), desk),
          ),
          CenterList(
            key: ValueKey(_kind),
            title: _t(context, 'title'),
            ask: (filters, page) => _firstPage.of(company, desk.repository.analyses, filters, page),
            start: {
              'kind': ?_kind,
              if (widget.at['state'] == 'ended' || widget.at['state'] == 'all')
                'state': widget.at['state']!,
            },
            filters: [
              FormAsk.choice('kind', _t(context, 'kind'), [
                for (final kind in analysisKinds) (kind, say(context, 'kinds.$kind.name'), null),
              ]),
              FormAsk.choice('state', _t(context, 'state'), [
                ('ended', _t(context, 'ended'), null),
                ('all', Strings.of(context)('app.all'), null),
              ]),
            ],
            opening: Opening('state', all: 'all', said: _t(context, 'live')),
            none: (_, {required isNarrowed}) => isNarrowed
                ? _t(context, 'noneFound')
                : [
                    _t(context, 'noneInUse'),
                    // Where nothing is in use yet, what begins the first one is said in sight.
                    if (desk.mayPrepare) _t(context, 'beginOnTheWeb'),
                  ].join(' '),
            row: (one) => Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.four),
              child: _row(context, one, desk),
            ),
            notes: (_) => [
              _t(context, 'subtitle'),
              _t(context, 'inUseOnly'),
              if (desk.mayPrepare) _t(context, 'beginOnTheWeb'),
            ],
          ),
        ]),
      ];
    },
  );

  Widget _first(BuildContext context, List<Json> all, PlansDesk desk) {
    final waiting = [
      for (final one in all)
        if (_count(one['suggested']) > 0) one,
    ]..sort((a, b) => _count(b['suggested']).compareTo(_count(a['suggested'])));
    Widget lead(Cuts? grip) =>
        _Sides(all, chosen: _kind, onChoose: (kind) => setState(() => _kind = kind), grip: grip);
    if (waiting.isEmpty) return lead(null);

    return Gripping.isFor(context)
        ? Gripping(
            above: lead,
            below: (grip) => _Waiting(waiting, desk: desk, grip: grip),
            share: 0.57,
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              lead(null),
              _Waiting(waiting, desk: desk),
            ],
          );
  }

  Widget _row(BuildContext context, Json one, PlansDesk desk) {
    final waiting = _count(one['suggested']);

    return EntryRow(
      name: asSaid(one['name']) ?? '',
      lead: KindShape(
        codeOf(one['kind']) ?? '',
        isOpen: _count(one['points']) == 0,
        hue: _hueOfKind(codeOf(one['kind']), context.hues),
      ),
      about: [
        beside(Strings.of(context), [
          if (_count(one['points']) == 0)
            atStart(_t(context, 'pointsZero'))
          else
            sayMany(context, 'studies.points', one['points']),
          if (waiting > 0) sayMany(context, 'studies.wait', waiting),
          if (asSaid(mapOf(one['plan'])['name']) case final name?)
            _t(context, 'ofPlan', {'name': name}),
          // Those that are in use are the usual ones and say nothing of it.
          if (codeOf(one['state']) == 'ended') codeSaid(context, one['state']),
        ]),
        _t(context, 'begun', {
          'name': asSaid(one['made_by']) ?? notKnown(context),
          'at': isolated(moment(context, one['made_at']) ?? notKnown(context)),
        }),
      ].join('\n'),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/analyses/${one['id']}'),
    );
  }
}

/// The seven ways to look at a company, each by its shape: whole where an analysis of it is in use, hollow where none
/// is. One is read under them, and what it answers.
class _Sides extends StatelessWidget {
  const _Sides(this.all, {required this.chosen, required this.onChoose, this.grip});

  final List<Json> all;
  final String? chosen;
  final ValueChanged<String?> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    int inUse(String kind) => all.where((one) => codeOf(one['kind']) == kind).length;
    // Before a finger is on one, the first that is in use is read.
    final read =
        chosen ?? analysisKinds.where((kind) => inUse(kind) > 0).firstOrNull ?? analysisKinds.first;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: _own(context, 'looked'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            LayoutBuilder(
              builder: (context, room) => Wrap(
                alignment: WrapAlignment.center,
                runSpacing: Space.two,
                children: [
                  for (final kind in analysisKinds)
                    SizedBox(
                      width: room.maxWidth / 4,
                      child: Semantics(
                        button: true,
                        selected: kind == chosen,
                        label: beside(Strings.of(context), [
                          say(context, 'kinds.$kind.name'),
                          _inUse(context, inUse(kind)),
                        ]),
                        excludeSemantics: true,
                        onTap: () => onChoose(kind == chosen ? null : kind),
                        child: InkResponse(
                          key: ValueKey('kind-$kind'),
                          radius: room.maxWidth / 8,
                          onTap: () {
                            Feel.choose();
                            onChoose(kind == chosen ? null : kind);
                          },
                          child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: Space.two),
                            child: Column(
                              spacing: Space.two,
                              children: [
                                KindShape(
                                  kind,
                                  isOpen: inUse(kind) == 0,
                                  hue: _hueOfKind(kind, context.hues),
                                  size: 56,
                                ),
                                Container(
                                  width: Space.four,
                                  height: Space.one,
                                  decoration: bead(
                                    context,
                                    kind == read ? context.shades.text : context.hues.track,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            // It stands in the foot, beside what grips into it.
            Padding(
              padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
              child: Semantics(
                liveRegion: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    Text(say(context, 'kinds.$read.name'), style: context.type.titleMedium),
                    ProseText(say(context, 'kinds.$read.for')),
                    Text(
                      _inUse(context, inUse(read)),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  static String _inUse(BuildContext context, int count) => count == 0
      ? _own(context, 'unused')
      : Strings.of(context).plural('strategy.phone.studies.used', count);
}

/// The analyses whose suggestions wait for a yes or a no, those with the most first. On lime only for whoever may answer.
class _Waiting extends StatelessWidget {
  const _Waiting(this.waiting, {required this.desk, this.grip});

  final List<Json> waiting;
  final PlansDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: desk.mayPrepare ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Text(say(context, 'study.suggestions'), style: context.type.titleMedium),
          ),
          LargeSentence(
            sayMany(
              context,
              'studies.wait',
              waiting.fold<int>(0, (sum, one) => sum + _count(one['suggested'])),
            ),
            style: context.type.headlineSmall,
          ),
          ShortList(first: 3, [
            for (final one in waiting)
              EntryRow(
                name: asSaid(one['name']) ?? '',
                about: codeSaid(context, one['kind']),
                figureText: waiting.length > 1 ? countOf(context, _count(one['suggested'])) : null,
                goesOn: true,
                onTap: desk.tap(context, '/strategy/analyses/${one['id']}'),
              ),
          ]),
        ],
      ),
    ),
  );
}
