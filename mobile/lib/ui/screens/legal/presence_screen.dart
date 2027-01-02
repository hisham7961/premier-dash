/// People and premises in other countries, a country at a time, and what the approved rules make of
/// them there.
///
/// A rule can indicate exposure. Whether an establishment exists is a conclusion somebody qualified
/// writes and somebody else approves, and until then the page says that nobody has.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'answer_pieces.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'dated_records.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

class PresenceScreen extends StatelessWidget {
  const PresenceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    // An adviser from outside reads it as part of what they have of the company, not of its trade abroad.
    page: auth.fromOutside ? 'legal.entities' : 'legal.presence',
    title: Strings.of(context)('legal.crossBorder.tabs.presence'),
    auth: auth,
    filters: filters,
    entity: true,
    follows: const {ViewPart.place, ViewPart.day},
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => CrossBorderRepository(auth.api, subject.entityId).presences(subject.view),
        panel: true,
        rows: 5,
        builder: (context, answer) => _Abroad(
          answer,
          viewed: subject.viewed,
          auth: auth,
          filters: filters,
          entity: subject.entityId,
        ),
      ),
    ],
  );
}

class _Abroad extends StatelessWidget {
  const _Abroad(
    this.answer, {
    required this.viewed,
    required this.auth,
    required this.filters,
    required this.entity,
  });

  final Json answer;
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;
  final int entity;

  /// Somebody has to say whether what the rules found there holds.
  static bool _isOpen(Json country) => switch (mapOrNull(country['answer'])) {
    final answer? => answer['conclusion'] == null && answer['status'] == 'review_required',
    null => false,
  };

  bool get _mayWrite => auth.may('legal.manage_obligations');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = _Acts(context, auth, entity);
    final meta = mapOf(answer['meta']);
    final countries = rowsOf(answer['data']);
    final proposals = rowsOf(meta['proposals']);
    final first = countries.where(_isOpen).firstOrNull;
    final grips = first != null && Gripping.isFor(context);
    // What such an answer is worth is said once, at the foot of the first of them.
    final note = inLanguage(strings, meta['note'], meta['note_ar']);
    final noted = first ?? countries.firstOrNull;

    return Sides([
      if (countries.isEmpty)
        LeadWords(
          strings(viewed ? 'legal.view.nothing' : 'legal.crossBorder.presence.none'),
          name: strings('legal.crossBorder.tabs.presence'),
          about: note,
          act: _mayWrite ? _record(context, acts) : null,
        )
      else if (grips)
        Gripping(
          above: (grip) => _lead(context, strings, meta, countries, grip),
          below: (grip) => _ruled(context, first, acts, grip: grip, isFirst: true, note: note),
        )
      else ...[
        _lead(context, strings, meta, countries, null),
        if (first != null) _ruled(context, first, acts, isFirst: true, note: note),
      ],
      if (first != null) Aside(_there(context, first, acts, isNamed: countries.length > 1)),
      for (final country in countries)
        if (country != first) ...[
          _ruled(context, country, acts, note: country == noted ? note : null),
          Aside(_there(context, country, acts, isNamed: countries.length > 1)),
        ],
      if (proposals.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.crossBorder.supply.proposals'),
            about: strings('legal.crossBorder.supply.proposalsNote'),
            children: [
              for (final one in proposals)
                _Presence(one, [
                  if (_mayWrite) ...[acts.confirm(one, proposed: true), acts.refuse(one)],
                ]),
            ],
          ),
        ),
      if (countries.isNotEmpty && _mayWrite) _record(context, acts),
    ]);
  }

  Widget _record(BuildContext context, _Acts acts) =>
      ActRow([acts.record()], done: (_) => SectionedPage.refresh(context));

  /// How many countries wait for an adviser, over who or what is there and since when.
  Widget _lead(BuildContext context, Strings strings, Json meta, List<Json> countries, Cuts? grip) {
    final unasked = (meta['not_asked'] as num?)?.toInt() ?? 0;
    final formats = formatsOf(context);
    final stays = <Stay>[
      for (final country in countries)
        for (final one in rowsOf(country['presences']))
          (
            name: together(strings, [
              strings('legal.crossBorder.presence.kind.${one['kind']}'),
              if (countries.length > 1) nameOf(strings, country['jurisdiction']),
            ]),
            from: DateTime.tryParse('${one['effective_from']}'),
            until: DateTime.tryParse('${one['effective_to']}'),
            isKnown: one['is_confirmed'] == true,
          ),
    ];
    final since = Stays.firstOf(stays);

    return Tile(
      title: strings('legal.crossBorder.presence.lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(counted(meta['to_review']), kind: MetricKind.count, size: FigureSize.lead),
            if (since != null)
              InHue(
                (hues) => hues.sky,
                child: Stays(
                  stays,
                  starts: formats.date(isoDay(since)),
                  ends: formats.date('${meta['as_of']}'),
                ),
              ),
            AboveGrip(
              grip,
              child: ProseText(
                inTurn([
                  strings.plural(
                    'legal.crossBorder.presence.outOf',
                    (meta['countries'] as num?)?.toInt() ?? 0,
                  ),
                  if (unasked > 0) strings.plural('legal.crossBorder.presence.notAsked', unasked),
                ]).replaceAll('.. ', '. '),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What the rules made of it, and the step that settles it. On the signal where this reader can take that step.
  Widget _ruled(
    BuildContext context,
    Json country,
    _Acts acts, {
    Cuts? grip,
    bool isFirst = false,
    String? note,
  }) {
    final strings = Strings.of(context);
    final answer = mapOrNull(country['answer']);
    final place = mapOf(country['jurisdiction']);
    final approval = mapOrNull(answer?['approval']);
    final mayApprove = auth.may('legal.approve_actions');
    final isMine = isFirst && mayApprove && approval?['status'] != 'pending';

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isFirst && !isMine ? (hues) => hues.amber : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Semantics(header: true, child: Headline(nameOf(strings, place) ?? '')),
            ),
            AnswerRow(
              question: 'permanent_establishment',
              answer: answer,
              isBare: true,
              below: [
                // Nobody concludes from an answer that has since been replaced, or concludes twice.
                if (answer != null && answer['conclusion'] == null)
                  ApprovalStep(
                    auth: auth,
                    filters: filters,
                    approval: approval,
                    may: mayApprove,
                    ask: isMine ? acts.askConclusion(answer).leading : acts.askConclusion(answer),
                    carryOut: acts.conclude(answer),
                    done: (_) => SectionedPage.refresh(context),
                  ),
              ],
            ),
            if (_mayWrite)
              ActRow([
                RecordAct(
                  strings(
                    answer == null
                        ? 'legal.crossBorder.answer.ask'
                        : 'legal.crossBorder.answer.askAgain',
                  ),
                  () async {
                    await acts.api.askPresence(idOf(place['id']));

                    return true;
                  },
                  quiet: answer != null,
                ),
              ], done: (_) => SectionedPage.refresh(context)),
            if (note != null) ProseText(note, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// Who and what is there, the premises on the company's file, and what the rules brought.
  /// In a wide window it stands beside the answers and says which country it is of where there are several.
  Widget _there(BuildContext context, Json country, _Acts acts, {required bool isNamed}) {
    final strings = Strings.of(context);
    final onFile = rowsOf(country['premises']);
    final duties = rowsOf(country['obligations']);

    return RowPanel(
      title: strings('legal.crossBorder.presence.recorded'),
      about: isNamed ? isolated(nameOf(strings, country['jurisdiction']) ?? '') : null,
      children: [
        for (final one in rowsOf(country['presences']))
          _Presence(one, [
            if (_mayWrite) ...[
              if (one['is_confirmed'] != true)
                acts.confirm(one, there: nameOf(strings, country['jurisdiction'])),
              acts.record(one),
              if (one['effective_to'] == null)
                acts.end(one, there: nameOf(strings, country['jurisdiction'])),
            ],
          ]),
        if (onFile.isNotEmpty)
          EntryRow(
            name: strings('legal.crossBorder.presence.premisesOnFile'),
            about: together(strings, [for (final one in onFile) isolated('${one['name']}')]),
          ),
        ...dutyRows(context, duties),
      ],
    );
  }
}

/// What is known of one: its name, what a rule reads of it, and since when. What nobody counted is left out and never
/// read as none. What can be done to it stands open while somebody has to confirm it, and under the row afterwards.
class _Presence extends StatelessWidget {
  const _Presence(this.presence, this.acts);

  final Json presence;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.presence.$key');
    String? counted(String name, String one) => switch (presence[name]) {
      final num count => strings.plural(one, count.toInt()),
      _ => null,
    };
    final (:words, :signal) = provenanceOf(strings, presence);
    final isConfirmed = presence['is_confirmed'] == true;
    final name = said('kind.${presence['kind']}');
    final facts = inTurn([
      together(strings, [
        counted('personnel_count', 'legal.crossBorder.presence.people'),
        counted('days_present', 'legal.crossBorder.presence.daysThere'),
      ]),
      switch (presence['has_premises']) {
        true => said('premises'),
        false => said('noPremises'),
        _ => null,
      },
      switch (presence['agent_concludes_contracts']) {
        true => said('signs'),
        false => said('signsNot'),
        _ => null,
      },
      named(presence['source_note']),
    ]);
    final about = [
      if (presence['description'] != null) named(presence['description']),
      facts,
      periodOf(context, presence),
    ].where((line) => line.isNotEmpty).join('\n').ifAny;
    final state = NewsMark(
      words,
      news: signal == Signal.warning ? News.watch : News.calm,
      isQuiet: isConfirmed,
    );
    final row = ActRow(acts, done: (_) => SectionedPage.refresh(context));

    if (isConfirmed && acts.isNotEmpty) {
      return FoldRow(name: name, about: about, state: state, within: (_) => row);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(name: name, about: about, state: state),
        if (acts.isNotEmpty) row,
      ],
    );
  }
}

/// What can be recorded about people and premises in another country, and concluded from them.
class _Acts {
  _Acts(BuildContext context, AuthController auth, int entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = CrossBorderRepository(auth.api, entity);

  final Strings strings;
  final Asking asking;
  final CrossBorderRepository api;

  String _said(String key) => strings('legal.crossBorder.presence.$key');
  String _field(String name) => strings('legal.crossBorder.field.$name');

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  /// [held] is the record a correction takes the place of.
  RecordAct record([Json? held]) => RecordAct.asking(
    held == null ? _said('record') : strings('legal.shared.correct'),
    () => ReadySheet<List<Choice>>(
      load: asking.places,
      builder: (context, places) => AskSheet(
        title: _said(held == null ? 'record' : 'correct'),
        body: _said('recordIntro'),
        action: strings('app.save'),
        // The country, what it is and since when make a record. How many and how long is what a rule asks for first.
        mayWait: const {
          'description',
          'has_premises',
          'agent_concludes_contracts',
          'checked_against',
        },
        held: {
          'effective_from': today,
          for (final name in const [
            'kind',
            'description',
            'personnel_count',
            'days_present',
            'has_premises',
            'agent_concludes_contracts',
            'effective_from',
          ])
            name: ?held?[name],
          'jurisdiction_id': places
              .where((one) => one.$1 == '${held?['jurisdiction_id']}')
              .firstOrNull,
        },
        asks: (_) => [
          pickAsk(
            'jurisdiction_id',
            strings('legal.shared.country'),
            choices: places,
            required: true,
          ),
          FormAsk.choice(
            'kind',
            _said('kindLabel'),
            asking.named(presenceKinds, 'legal.crossBorder.presence.kind'),
            required: true,
          ),
          FormAsk.day('effective_from', strings('legal.crossBorder.supply.since'), required: true),
          FormAsk.words('description', _said('what')),
          FormAsk.words('personnel_count', _field('personnel_count'), number: true),
          FormAsk.words('days_present', _field('days_present'), number: true),
          yesNoAsk(strings, 'has_premises', _field('has_premises')),
          yesNoAsk(strings, 'agent_concludes_contracts', _field('agent_concludes_contracts')),
          FormAsk.words(
            'checked_against',
            strings('legal.shared.checkedAgainst'),
            hint: strings('legal.industries.form.againstHint'),
          ),
        ],
        send: (body) =>
            _read(api.recordPresence({...body, if (held != null) 'replaces_id': held['id']})),
      ),
    ),
    quiet: held != null,
  );

  /// What is there and in which country, for a page may hold the same kind in several.
  String _called(Json presence, String? there) => together(strings, [
    strings('legal.crossBorder.presence.kind.${presence['kind']}'),
    if (presence['description'] case final said?) named(said),
    ?there,
  ]);

  RecordAct confirm(Json presence, {bool proposed = false, String? there}) =>
      RecordActs(strings).confirm(
        (body) => _read(api.confirmPresence(idOf(presence['id']), body)),
        proposed: proposed,
        about: _called(presence, there),
      );
  RecordAct end(Json presence, {String? there}) => RecordActs(strings).end(
    (body) => _read(api.endPresence(idOf(presence['id']), body)),
    about: _called(presence, there),
  );
  RecordAct refuse(Json presence, {String? there}) => RecordActs(strings).refuse(
    presence,
    (body) => _read(api.endPresence(idOf(presence['id']), body)),
    about: _called(presence, there),
  );

  RecordAct askConclusion(Json answer) => RecordAct.asking(
    strings('legal.shared.askApproval'),
    () => AskSheet(
      title: _said('askConclusion'),
      body: _said('askConclusionIntro'),
      action: strings('legal.shared.ask'),
      asks: (_) => [
        FormAsk.choice(
          'conclusion',
          _said('conclusionLabel'),
          asking.named(const [
            'not_established',
            'established',
          ], 'legal.crossBorder.presence.conclusion'),
          required: true,
        ),
        FormAsk.words('why', _said('reasons'), lines: 4, required: true),
      ],
      send: (body) => _read(api.conclude(idOf(answer['id']), 'conclusion-request', body)),
    ),
  );

  /// The approval is for certain words, so those are the ones recorded and nobody types them again.
  RecordAct conclude(Json answer) {
    final approval = mapOf(answer['approval']);
    final asked = mapOf(approval['asked']);

    return RecordAct.asking(
      _said('conclude'),
      () => AskSheet(
        title: _said('conclude'),
        body: strings('legal.crossBorder.presence.concludeIntro', {
          'what': strings('legal.crossBorder.presence.conclusion.${asked['conclusion']}'),
          'why': named(asked['why']),
        }),
        action: _said('conclude'),
        send: (_) => _read(
          api.conclude(idOf(answer['id']), 'conclusion', {
            'conclusion': asked['conclusion'],
            'why': asked['why'],
            'approval_id': approval['id'],
          }),
        ),
      ),
      primary: true,
    );
  }
}
