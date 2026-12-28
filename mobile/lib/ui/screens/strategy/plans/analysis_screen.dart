/// One analysis: what its kind draws of the points that were kept, the suggestions found from the figures
/// apart from them until somebody keeps one, and what was replaced or left out with who did it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../parts/statement.dart' show showEvidence;
import '../strategy_page.dart';
import 'analysis_drawn.dart';
import 'calculation.dart';
import 'plan_beside.dart' show reasonAsk;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'study.$key', args);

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
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        RecordSection(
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
  bool _history = false;

  Json get _one => widget.one;
  PlansDesk get _desk => widget.desk;
  String get _kind => codeOf(_one['kind']) ?? '';
  bool get _isEnded => codeOf(_one['state']) == 'ended';
  bool get _mayWrite => _desk.mayPrepare && !_isEnded;

  @override
  Widget build(BuildContext context) {
    final suggestions = rowsOf(_one['suggestions']);
    final looks = _mayWrite && const {'swot', 'forces'}.contains(_kind);
    final drawn = mapOrNull(_one['drawn']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _top(context),
        if (suggestions.isNotEmpty || looks)
          RowsCard(
            title: _t(context, 'suggestions'),
            note: _t(context, 'suggestionsNote'),
            empty: _t(context, 'noSuggestions'),
            rows: [for (final point in suggestions) _point(context, point, waits: true)],
            foot: [
              if (looks)
                ActBar(
                  firm: false,
                  first: pressAct(
                    _t(context, 'look'),
                    send: () async {
                      final notKnown = await _desk.repository.lookAtFigures(widget.id);
                      if (mounted) setState(() => _notKnown = notKnown);
                    },
                    done: _t(context, 'looked'),
                  ),
                ),
            ],
          ),
        if (_notKnown.isNotEmpty)
          SectionCard(child: SaidLines(_notKnown, title: _t(context, 'notKnown'))),
        if (_placed.contains(_kind))
          ..._places(context, drawn ?? const {})
        else ...[
          if (drawn != null) DrawnAnalysis(drawn, kind: _kind, desk: _desk),
          _points(context),
        ],
        _Earlier(
          isOpen: _history,
          onOpen: () => setState(() => _history = true),
          load: () => _desk.repository.history(widget.id),
          row: (context, point) => _point(context, point, isPast: true),
        ),
      ],
    );
  }

  Widget _top(BuildContext context) {
    final plan = mapOrNull(_one['plan']);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: ProseText(
              asSaid(_one['name']) ?? '',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
          ),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              StateChip(say(context, 'kinds.$_kind.name'), Signal.info),
              if (_isEnded) StateChip(codeSaid(context, _one['state']), Signal.none),
            ],
          ),
          PageNote(say(context, 'kinds.$_kind.for')),
          PageNote(
            formatsOf(context).facts([
              _t(context, 'begun', {
                'name': asSaid(_one['made_by']) ?? notKnown(context),
                'at': isolated(moment(context, _one['made_at']) ?? notKnown(context)),
              }),
              if (moment(context, _one['looked_at']) case final at?)
                _t(context, 'lookedAt', {'at': isolated(at)}),
            ]),
          ),
          if (plan != null)
            if (_desk.tap(context, '/strategy/plans/${plan['id']}') case final open?)
              LinkLine(asSaid(plan['name']) ?? '', open)
            else
              ProseText(asSaid(plan['name']) ?? ''),
          if (_desk.mayPrepare)
            ActBar(
              key: ValueKey(_isEnded),
              firm: false,
              first: _isEnded
                  ? pressAct(
                      _t(context, 'reopen'),
                      send: () => _desk.repository.setAnalysis(widget.id, 'live'),
                      done: _t(context, 'reopened'),
                    )
                  : askAct(
                      _t(context, 'end'),
                      body: _t(context, 'endBody'),
                      asks: () async =>
                          (_) => const <FormAsk>[],
                      send: (_) => _desk.repository.setAnalysis(widget.id, 'ended'),
                      done: _t(context, 'isEnded'),
                    ),
            ),
        ],
      ),
    );
  }

  /// The places of an analysis with the points kept under each, and what is still missing where nothing is
  /// written.
  List<Widget> _places(BuildContext context, Json drawn) {
    final items = rowsOf(_one['items']);
    final isKept = isWithheld(_one['withheld']);

    return [
      if (isKept) PageNote(withheldNote(context)),
      for (final place in rowsOf(drawn['places'])) ...[
        _place(context, place, [
          ...items.where((point) => codeOf(point['place']) == place['key']),
        ], isKept: isKept),
        if (place['key'] == drawn['law_place'])
          for (final law in rowsOf(drawn['law']))
            LawCard(
              mapOf(law['standing']),
              title: placeCalled(context, law['country']),
              opens: (link) => _desk.tap(context, link),
            ),
      ],
    ];
  }

  Widget _place(BuildContext context, Json place, List<Json> points, {required bool isKept}) {
    final name = sentence(context, place['name']) ?? '';

    return RowsCard(
      title: points.isEmpty ? name : '$name (${countOf(context, points.length)})',
      empty:
          sentence(context, place['missing']) ??
          (isKept ? withheldNote(context) : _p(context, 'noneHere')),
      most: 6,
      rows: [for (final point in points) _point(context, point)],
      foot: [if (_mayWrite) ActBar(firm: false, first: _add(context, '${place['key']}', name))],
    );
  }

  Widget _points(BuildContext context) {
    final isKept = isWithheld(_one['withheld']);
    final items = rowsOf(_one['items']);

    return RowsCard(
      title: _t(context, 'points.$_kind'),
      empty: isKept ? withheldNote(context) : _t(context, 'none.$_kind'),
      most: 10,
      rows: [for (final point in items) _point(context, point)],
      foot: [
        if (isKept && items.isNotEmpty) PageNote(withheldNote(context)),
        if (_mayWrite) PageNote(_t(context, 'addedOnTheWeb')),
      ],
    );
  }

  /// A point somebody saw on the way: a sentence, how much it weighs, the day it was so and where it is
  /// from. Papers and figures are laid beneath it on the web.
  PageAct _add(BuildContext context, String place, String name) {
    String form(String key, [Map<String, Object?>? args]) => _p(context, 'form.$key', args);

    return askAct(
      _p(context, 'add'),
      title: form('addTitle', {'name': isolated(name)}),
      action: form('add'),
      asks: () async =>
          (_) => [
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
        'place': place,
        'language': Strings.of(context).locale.languageCode,
        for (final key in const ['text', 'weight', 'on', 'source_name', 'address'])
          key: ?typedIn(answers[key]),
      }),
      done: _p(context, 'kept'),
    );
  }

  /// A point with what it rests on: where it was seen, or that it is the word of whoever wrote it. One that
  /// was found from the figures [waits] for somebody to keep it.
  Widget _point(BuildContext context, Json point, {bool waits = false, bool isPast = false}) {
    final name = sentence(context, point['said']) ?? asSaid(point['text']) ?? '';
    final says = pointSays(context, mapOf(point['says']));
    final figures = mapOrNull(point['figures']);

    return RowTile(
      title: name,
      chips: [
        if (point['weight'] case final String weight)
          StateChip(
            _p(context, 'weighs', {
              'weight': Strings.of(context)('strategy.parts.severity.$weight'),
            }),
            switch (weight) {
              'high' => Signal.warning,
              'medium' => Signal.info,
              _ => Signal.none,
            },
          ),
        if (point['standing'] case final String standing) StandingChip(standing),
      ],
      lines: [
        ...says.lines,
        formatsOf(context).facts([
          if (waits || isPast) codeSaid(context, point['place']),
          if (point['found_by'] == 'engine') _p(context, 'fromFigures'),
          if (dayOf(context, point['on']) case final day?)
            _p(context, 'of', {'day': isolated(day)}),
        ]),
        if (asSaid(point['decided_by']) case final by?)
          _p(context, 'decided.${codeOf(point['state'])}', {
            'name': by,
            'at': isolated(moment(context, point['decided_at']) ?? notKnown(context)),
          }),
        if (asSaid(point['decided_because']) case final why?) _p(context, 'because', {'why': why}),
      ],
      acts: [if (!isPast && !waits && _mayWrite) _leaveOut(context, point)],
      children: [
        if (says.warnings.isNotEmpty) SaidLines(says.warnings, isInTheWay: true),
        if (figures != null)
          Folded(
            bare: true,
            title: say(context, 'work.calculation'),
            children: [Calculation(figures)],
          ),
        LinkLine(
          Strings.of(context)('strategy.parts.evidence.open'),
          () => showEvidence(
            context,
            load: () => _desk.repository.pointEvidence(widget.id, point['id']),
            what: name,
          ),
        ),
        // One that waits is what the reader came for, so what to do stands in sight.
        if (waits && _mayWrite)
          ActBar(
            firm: false,
            first: askAct(
              _p(context, 'keep'),
              body: _p(context, 'keepBody'),
              asks: () async =>
                  (_) => const <FormAsk>[],
              send: (_) => _desk.repository.decide(widget.id, point['id'], 'keep'),
              done: _p(context, 'kept'),
            ),
            others: [_leaveOut(context, point)],
          ),
      ],
    );
  }

  PageAct _leaveOut(BuildContext context, Json point) => askAct(
    _p(context, 'leaveOut'),
    body: _p(context, 'leaveOutBody'),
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

/// What was replaced or left out. It is asked for once somebody opens it.
class _Earlier extends StatelessWidget {
  const _Earlier({
    required this.isOpen,
    required this.onOpen,
    required this.load,
    required this.row,
  });

  final bool isOpen;
  final VoidCallback onOpen;
  final Future<List<Json>> Function() load;
  final Widget Function(BuildContext context, Json point) row;

  @override
  Widget build(BuildContext context) => isOpen
      ? AsyncSection<List<Json>>(
          load: load,
          builder: (context, points) => RowsCard(
            title: _t(context, 'historyTitle'),
            empty: _t(context, 'noHistory'),
            most: 10,
            rows: [for (final point in points) row(context, point)],
          ),
        )
      : LinkLine(_t(context, 'history'), onOpen);
}
