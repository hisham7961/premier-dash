/// One analysis: where its points stand leads, one suggestion found from the figures waits for a yes or a no, and under
/// them stand the points with what each rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../planning_decisions.dart' show typedIn;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/asked_acts.dart';
import '../parts/charts.dart' show hueOfPart;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../parts/statement.dart' show showEvidence;
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'analysis_drawn.dart';
import 'plan_beside.dart' show reasonAsk;
import 'plans_words.dart';
import '../parts/project.dart' show ProjectFigures;

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'study.$key', args);

extension on String {
  String? get orNull => isEmpty ? null : this;
}

String _p(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'points.$key', args);

/// The kinds whose points stand under places of their own.
const _placed = {'swot', 'pestle', 'forces'};

class AnalysisScreen extends StatelessWidget {
  const AnalysisScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.analysis',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => desk.repository.analysis(id),
          builder: (context, one) => _Analysis(one, id: id, desk: desk),
        ),
      ];
    },
  );
}

class _Analysis extends StatefulWidget {
  const _Analysis(this.one, {required this.id, required this.desk});

  final Json one;
  final int id;
  final PlansDesk desk;

  @override
  State<_Analysis> createState() => _AnalysisState();
}

class _AnalysisState extends State<_Analysis> {
  /// What the figures could not say when they were last looked at from here.
  List<Json> _notKnown = const [];

  /// The place the finger holds: the points under the lead are of it alone.
  String? _place;

  /// Which of the suggestions is read.
  int _at = 0;

  Json get _one => widget.one;
  PlansDesk get _desk => widget.desk;
  String get _kind => codeOf(_one['kind']) ?? '';
  bool get _isEnded => codeOf(_one['state']) == 'ended';
  bool get _mayWrite => _desk.mayPrepare && !_isEnded;
  bool get _isPlaced => _placed.contains(_kind);
  Json get _drawn => mapOf(_one['drawn']);
  List<Json> get _places => rowsOf(_drawn['places']);
  List<Json> get _points => rowsOf(_one['items']);

  String _own(BuildContext context, String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('strategy.phone.study.$key', args);

  @override
  Widget build(BuildContext context) {
    final waiting = rowsOf(_one['suggestions']);
    final own = mapOrNull(_drawn['instead']);

    return Sides([
      if (waiting.isEmpty)
        _lead(context, null)
      else if (Gripping.isFor(context))
        Gripping(
          above: (grip) => _lead(context, grip),
          below: (grip) => _suggested(context, waiting, grip),
          share: 0.57,
        )
      else ...[
        _lead(context, null),
        _suggested(context, waiting, null),
      ],
      if (_notKnown.isNotEmpty) Tile(child: SaidLines(_notKnown, title: _t(context, 'notKnown'))),
      _kept(context),
      if (own != null) OwnBooks(own),
      if (rowsOf(_drawn['law']) case final law when law.isNotEmpty) Aside(_law(context, law)),
      Aside(_about(context)),
    ]);
  }

  Widget _lead(BuildContext context, Cuts? grip) {
    final title = (
      asSaid(_one['name']) ?? '',
      beside(Strings.of(context), [
        say(context, 'kinds.$_kind.name'),
        if (_isEnded) codeSaid(context, _one['state']),
      ]),
    );

    return _isPlaced
        ? _PlacesLead(
            _places,
            title: title,
            points: _points,
            waiting: rowsOf(_one['suggestions']),
            chosen: _place,
            onChoose: (place) => setState(() => _place = place),
            grip: grip,
          )
        : DrawnLead(_one, kind: _kind, title: title, grip: grip);
  }

  /// One suggestion in full with its two answers, and the way to the next.
  Widget _suggested(BuildContext context, List<Json> waiting, Cuts? grip) {
    final at = _at % waiting.length;
    final point = waiting[at];
    final strings = Strings.of(context);

    return Tile(
      rank: _mayWrite ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(_t(context, 'suggestions'), style: context.type.titleMedium),
            ),
            LargeSentence(_called(context, point), style: context.type.titleLarge),
            Text(
              beside(strings, [
                codeSaid(context, point['place']),
                if (point['standing'] case final String standing)
                  strings('strategy.parts.standing.$standing'),
                if (dayOf(context, point['on']) case final day?)
                  _p(context, 'of', {'day': isolated(day)}),
              ]),
              style: context.type.bodySmall,
            ),
            if (_mayWrite)
              ActBar(
                key: ValueKey(point['id']),
                isEven: true,
                first: askAct(
                  _p(context, 'keep'),
                  body: '${_called(context, point)}\n${_p(context, 'keepBody')}',
                  asks: () async =>
                      (_) => const <FormAsk>[],
                  send: (_) => _desk.repository.decide(widget.id, point['id'], 'keep'),
                  done: _p(context, 'kept'),
                ),
                others: [_leaveOut(context, point)],
              ),
            FoldRow(
              key: ValueKey('rests-${point['id']}'),
              name: strings('strategy.parts.evidence.open'),
              within: (context) => _rests(context, point),
            ),
            if (waiting.length > 1)
              Row(
                children: [
                  Expanded(
                    child: Text(
                      _own(context, 'at', {
                        'n': countOf(context, at + 1),
                        'all': countOf(context, waiting.length),
                      }),
                      style: context.type.titleSmall,
                    ),
                  ),
                  WordLink.on(_own(context, 'next'), onPressed: () => setState(() => _at = at + 1)),
                ],
              ),
            Text(_t(context, 'suggestionsNote'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  static String _called(BuildContext context, Json point) =>
      sentence(context, point['said']) ?? asSaid(point['text']) ?? '';

  HueStep _hue(BuildContext context, Json point) => _isPlaced
      ? hueOfPlace(
          _kind,
          _places.indexWhere((one) => one['key'] == codeOf(point['place'])),
          context.hues,
        )
      : context.hues.mute;

  /// The points that were kept: of the place the finger holds, or of all of them in the order of their places.
  Widget _kept(BuildContext context) {
    final isKept = isWithheld(_one['withheld']);
    final held = _places.where((one) => one['key'] == _place).firstOrNull;
    final points = !_isPlaced
        ? _points
        : [
            for (final place in held == null ? _places : [held])
              for (final point in _points)
                if (codeOf(point['place']) == place['key']) point,
          ];
    final without = [
      for (final place in _places)
        if (!_points.any((point) => codeOf(point['place']) == place['key'])) place,
    ];
    final now = _kind == 'scenarios' && rowsOf(_drawn['cases']).isNotEmpty;

    return RowPanel(
      title: held != null
          ? sentence(context, held['name'])
          : _isPlaced
          ? _t(context, 'kept')
          : _t(context, 'points.$_kind'),
      foot: _mayWrite && _isPlaced
          ? ActBar(key: ValueKey(_place), firm: false, first: _add(context, _places))
          : null,
      children: [
        if (now)
          FoldRow(name: say(context, 'scenarios.now'), within: (context) => CaseFigures(_drawn)),
        ShortList(first: 8, [for (final point in points) _point(context, point)]),
        if (isKept) ProseText(withheldNote(context)),
        if (held != null && points.isEmpty)
          ProseText(
            sentence(context, held['missing']) ??
                (isKept ? withheldNote(context) : _p(context, 'noneHere')),
          )
        else if (held == null && _isPlaced && without.isNotEmpty)
          FoldRow(
            name: without.length == _places.length
                ? _p(context, 'noneHere')
                : _own(context, 'empty', {
                    'places': listed(context, [
                      for (final place in without) sentence(context, place['name']),
                    ]),
                  }),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final place in without)
                  ProseText(
                    '${sentence(context, place['name']) ?? ''}: '
                    '${sentence(context, place['missing']) ?? _p(context, 'noneHere')}',
                  ),
              ],
            ),
          ),
        if (!_isPlaced && points.isEmpty && !isKept) ProseText(_t(context, 'none.$_kind')),
        if (!_isPlaced && _mayWrite) PageNote(_t(context, 'addedOnTheWeb')),
      ],
    );
  }

  Widget _law(BuildContext context, List<Json> law) => RowPanel(
    title: _own(context, 'law'),
    children: [
      for (final one in law)
        FoldRow(
          name: placeCalled(context, one['country']),
          lead: PointLight(hueOfLaw(mapOf(one['standing'])['state'], context.hues)),
          about: Strings.of(context)(
            'strategy.parts.law.states.${mapOf(one['standing'])['state'] ?? 'not_researched'}',
          ),
          within: (context) => LawCard(
            mapOf(one['standing']),
            isInItsRow: true,
            opens: (link) => _desk.tap(context, link),
          ),
        ),
    ],
  );

  /// What it belongs to, who began it, what was left out on the way, and the acts that are about all of it.
  Widget _about(BuildContext context) {
    final plan = mapOrNull(_one['plan']);
    final looks = _mayWrite && const {'swot', 'forces'}.contains(_kind);
    final ends = !_desk.mayPrepare
        ? null
        : _isEnded
        ? pressAct(
            _t(context, 'reopen'),
            send: () => _desk.repository.setAnalysis(widget.id, 'live'),
            done: _t(context, 'reopened'),
          )
        : askAct(
            _t(context, 'end'),
            body: '${asSaid(_one['name']) ?? ''}\n${_t(context, 'endBody')}',
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => _desk.repository.setAnalysis(widget.id, 'ended'),
            done: _t(context, 'isEnded'),
          );
    final look = pressAct(
      _t(context, 'look'),
      send: () async {
        final notKnown = await _desk.repository.lookAtFigures(widget.id);
        if (mounted) setState(() => _notKnown = notKnown);
      },
      done: _t(context, 'looked'),
    );

    return RowPanel(
      title: _own(context, 'about'),
      foot: ends == null
          ? null
          : ActBar(
              key: ValueKey(_isEnded),
              firm: false,
              first: looks ? look : ends,
              others: [if (looks) ends],
            ),
      children: [
        ProseText(say(context, 'kinds.$_kind.for')),
        if (plan != null)
          EntryRow(
            name: _own(context, 'itsPlan'),
            about: asSaid(plan['name']) ?? '',
            goesOn: _desk.tap(context, '/strategy/plans/${plan['id']}') != null,
            onTap: _desk.tap(context, '/strategy/plans/${plan['id']}'),
          ),
        ProseText(
          formatsOf(context).facts([
            _t(context, 'begun', {
              'name': asSaid(_one['made_by']) ?? notKnown(context),
              'at': isolated(moment(context, _one['made_at']) ?? notKnown(context)),
            }),
            if (moment(context, _one['looked_at']) case final at?)
              _t(context, 'lookedAt', {'at': isolated(at)}),
          ]),
        ),
        if (looks && rowsOf(_one['suggestions']).isEmpty) ProseText(_t(context, 'noSuggestions')),
        FoldRow(
          name: _t(context, 'history'),
          within: (context) => AsyncSection<List<Json>>(
            load: () => _desk.repository.history(widget.id),
            builder: (context, points) => points.isEmpty
                ? ProseText(_t(context, 'noHistory'))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [for (final point in points) _point(context, point, isPast: true)],
                  ),
          ),
        ),
      ],
    );
  }

  /// A point somebody saw on the way: a sentence, how much it weighs, the day it was so and where it is
  /// from. Papers and figures are laid beneath it on the web.
  PageAct _add(BuildContext context, List<Json> places) {
    final held = places.where((one) => one['key'] == _place).firstOrNull;
    String form(String key, [Map<String, Object?>? args]) => _p(context, 'form.$key', args);

    return askAct(
      _p(context, 'add'),
      title: held == null
          ? _p(context, 'add')
          : form('addTitle', {'name': isolated(sentence(context, held['name']) ?? '')}),
      action: form('add'),
      asks: () async =>
          (_) => [
            if (held == null)
              FormAsk.choice('place', Strings.of(context)('strategy.phone.study.place'), [
                for (final one in places)
                  ('${one['key']}', sentence(context, one['name']) ?? '', null),
              ], required: true),
            FormAsk.words('text', form('texts.$_kind'), required: true, lines: 3),
            FormAsk.choice('weight', form('weight'), [
              for (final level in levels)
                (level, Strings.of(context)('strategy.parts.severity.$level'), null),
            ]),
            FormAsk.day(
              'on',
              form('on'),
              hint: form('onHint'),
              to: Formats.toBusiness(DateTime.now()),
            ),
            FormAsk.words('source_name', form('sourceName'), hint: form('sourceNameHint')),
            FormAsk.words('address', form('address'), hint: form('addressHint')),
          ],
      send: (answers) => _desk.repository.addPoint(widget.id, {
        'place': held?['key'] ?? answers['place'],
        'language': Strings.of(context).locale.languageCode,
        for (final key in const ['text', 'weight', 'on', 'source_name', 'address'])
          key: ?typedIn(answers[key]),
      }),
      done: _p(context, 'kept'),
    );
  }

  /// A point with what it rests on: where it was seen, or that it is the word of whoever wrote it.
  Widget _point(BuildContext context, Json point, {bool isPast = false}) {
    final weight = point['weight'];
    final told = isPast
        ? (about: null, figure: null, within: const <Widget>[])
        : toldOf(context, _kind, _drawn, point, _desk);

    return FoldRow(
      key: ValueKey('point-${point['id']}'),
      name: _called(context, point),
      lead: _isPlaced ? PointLight(_hue(context, point), size: sizeOfWeight(weight)) : null,
      figure: told.figure,
      about: beside(Strings.of(context), [
        ?told.about,
        if (_isPlaced && (_place == null || isPast)) codeSaid(context, point['place']),
        if (weight is String)
          _p(context, 'weighs', {'weight': Strings.of(context)('strategy.parts.severity.$weight')}),
        if (isPast) codeSaid(context, point['state']),
      ]).orNull,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ...told.within,
          _rests(context, point),
          if (!isPast && _mayWrite) ActBar(firm: false, first: _leaveOut(context, point)),
        ],
      ),
    );
  }

  /// What a point rests on, in words, and the way to its evidence.
  Widget _rests(BuildContext context, Json point) {
    final says = pointSays(context, mapOf(point['says']));
    final figures = mapOrNull(point['figures']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final line in [
          ...says.lines,
          formatsOf(context).facts([
            if (point['standing'] case final String standing)
              Strings.of(context)('strategy.parts.standing.$standing'),
            if (point['found_by'] == 'engine') _p(context, 'fromFigures'),
            if (dayOf(context, point['on']) case final day?)
              _p(context, 'of', {'day': isolated(day)}),
          ]),
          if (asSaid(point['decided_by']) case final by?)
            _p(context, 'decided.${codeOf(point['state'])}', {
              'name': by,
              'at': isolated(moment(context, point['decided_at']) ?? notKnown(context)),
            }),
          if (asSaid(point['decided_because']) case final why?)
            _p(context, 'because', {'why': why}),
        ])
          if (line.isNotEmpty) ProseText(line),
        if (says.warnings.isNotEmpty) SaidLines(says.warnings, isInTheWay: true),
        if (figures != null)
          FoldRow(
            name: say(context, 'work.calculation'),
            within: (context) => ProjectFigures(figures),
          ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: WordLink.on(
            Strings.of(context)('strategy.parts.evidence.open'),
            onPressed: () => showEvidence(
              context,
              load: () => _desk.repository.pointEvidence(widget.id, point['id']),
              what: _called(context, point),
            ),
          ),
        ),
      ],
    );
  }

  PageAct _leaveOut(BuildContext context, Json point) => askAct(
    _p(context, 'leaveOut'),
    body: '${_called(context, point)}\n${_p(context, 'leaveOutBody')}',
    danger: true,
    asks: () async =>
        (_) => [reasonAsk(context)],
    send: (answers) => _desk.repository.decide(
      widget.id,
      point['id'],
      'leave_out',
      because: typedIn(answers['because']),
    ),
    done: _p(context, 'leftOut'),
  );
}

/// The hue of a place: strengths in order, what is missing to be watched, what the market offers outside, a threat at
/// risk. The places of the other kinds follow the order of the hues.
HueStep hueOfPlace(String kind, int place, Spectrum hues) => kind == 'swot'
    ? [hues.teal, hues.amber, hues.sky, hues.coral][place.clamp(0, 3)]
    : hueOfPart(place < 0 ? 0 : place, hues);

/// How large a point is drawn: as heavy as somebody said it weighs.
double sizeOfWeight(Object? weight) => switch (weight) {
  'high' => 18,
  'low' => 8,
  _ => 13,
};

/// The places of an analysis as fields of colour, each with its points as balls as large as they weigh, and a ring for
/// each that is only suggested. A place where nothing is written is an outline. The finger holds one.
class _PlacesLead extends StatelessWidget {
  const _PlacesLead(
    this.places, {
    required this.title,
    required this.points,
    required this.waiting,
    required this.chosen,
    required this.onChoose,
    this.grip,
  });

  final List<Json> places;
  final (String, String) title;
  final List<Json> points;
  final List<Json> waiting;
  final String? chosen;
  final ValueChanged<String?> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: title.$1,
    about: title.$2,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        spacing: Space.two,
        children: [
          for (var row = 0; row < places.length; row += 2)
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final place in places.skip(row).take(2))
                    Expanded(child: _field(context, place, places.indexOf(place))),
                ],
              ),
            ),
          if (points.isNotEmpty || waiting.isNotEmpty) _foot(context),
        ],
      ),
    ),
  );

  /// How many were kept and how many are only suggested, each beside its mark. It stands in the foot, beside what grips
  /// into it.
  Widget _foot(BuildContext context) {
    Widget line(BoxDecoration mark, String says) => Row(
      spacing: Space.two,
      children: [
        Container(width: Space.three, height: Space.three, decoration: mark),
        Flexible(child: Text(says, style: context.type.titleSmall)),
      ],
    );

    return Padding(
      padding: EdgeInsetsDirectional.only(top: Space.two, end: grip?.bottomEnd?.width ?? 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (points.isNotEmpty)
            line(
              bead(context, context.shades.text),
              sayMany(context, 'studies.points', points.length),
            ),
          if (waiting.isNotEmpty)
            line(
              bead(context, null, edge: context.shades.text, width: 1.5),
              sayMany(context, 'studies.wait', waiting.length),
            ),
        ],
      ),
    );
  }

  Widget _field(BuildContext context, Json place, int at) {
    final kind = places.any((one) => one['key'] == 'strength') ? 'swot' : '';
    final hue = hueOfPlace(kind, at, context.hues);
    final name = sentence(context, place['name']) ?? '';
    List<Json> of(List<Json> all) => [
      for (final one in all)
        if (codeOf(one['place']) == place['key']) one,
    ];
    final (its, asked) = (of(points), of(waiting));
    final isEmpty = its.isEmpty;
    final isQuiet = chosen != null && chosen != place['key'];
    final ink = isEmpty ? context.shades.text2 : hue.on;
    void press() => onChoose(chosen == place['key'] ? null : '${place['key']}');

    return Semantics(
      button: true,
      selected: chosen == place['key'],
      label: beside(Strings.of(context), [
        name,
        if (isEmpty)
          say(context, 'studies.pointsZero')
        else
          sayMany(context, 'studies.points', its.length),
      ]),
      excludeSemantics: true,
      onTap: press,
      child: GestureDetector(
        key: ValueKey('place-${place['key']}'),
        onTap: () {
          Feel.choose();
          press();
        },
        child: AnimatedOpacity(
          duration: Time.quick,
          opacity: isQuiet ? 0.45 : 1,
          child: Container(
            constraints: const BoxConstraints(minHeight: 72),
            padding: const EdgeInsets.all(Space.three),
            decoration: bead(
              context,
              isEmpty ? null : hue.hue,
              corner: Corner.inner,
              edge: isEmpty ? context.shades.line : null,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              spacing: Space.two,
              children: [
                Text(name, style: context.type.titleSmall?.copyWith(color: ink)),
                Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    for (final one in its)
                      Container(
                        width: sizeOfWeight(one['weight']),
                        height: sizeOfWeight(one['weight']),
                        decoration: bead(context, ink),
                      ),
                    for (final one in asked)
                      Container(
                        width: sizeOfWeight(one['weight']),
                        height: sizeOfWeight(one['weight']),
                        decoration: bead(context, null, edge: ink, width: 1.5),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
