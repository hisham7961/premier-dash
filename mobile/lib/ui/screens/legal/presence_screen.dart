/// People and premises in other countries, a country at a time, and what the approved rules make of
/// them there.
///
/// A rule can indicate exposure. Whether an establishment exists is a conclusion somebody qualified
/// writes and somebody else approves, and until then the page says that nobody has.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'answer_pieces.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'dated_records.dart';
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final acts = _Acts(context, auth, entity);
    final mayWrite = auth.may('legal.manage_obligations');
    final meta = mapOf(answer['meta']);
    final countries = rowsOf(answer['data']);
    final proposals = rowsOf(meta['proposals']);
    final unasked = (meta['not_asked'] as num?)?.toInt() ?? 0;
    String said(String key) => strings('legal.crossBorder.presence.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: counted(meta['to_review']),
          kind: MetricKind.count,
          answer: [
            if (mayWrite)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: ActRow([acts.record()], done: (_) => SectionedPage.refresh(context)),
              ),
          ],
          scope: [
            ProseText(
              strings.plural(
                'legal.crossBorder.presence.outOf',
                (meta['countries'] as num?)?.toInt() ?? 0,
              ),
              style: small,
            ),
            if (unasked > 0)
              ProseText(
                strings.plural('legal.crossBorder.presence.notAsked', unasked),
                style: small,
              ),
            ProseText(inLanguage(strings, meta['note'], meta['note_ar']) ?? '', style: small),
          ],
        ),
        if (countries.isEmpty)
          Card(child: NothingYet(viewed ? strings('legal.view.nothing') : said('none'))),
        for (final country in countries)
          _Country(country, acts: acts, auth: auth, filters: filters, mayWrite: mayWrite),
        if (proposals.isNotEmpty)
          Panel(
            title: strings('legal.crossBorder.supply.proposals'),
            note: strings('legal.crossBorder.supply.proposalsNote'),
            rows: [
              for (final one in proposals)
                _Presence(one, [
                  if (mayWrite) ...[acts.confirm(one, proposed: true), acts.refuse(one)],
                ]),
            ],
          ),
      ],
    );
  }
}

class _Country extends StatelessWidget {
  const _Country(
    this.country, {
    required this.acts,
    required this.auth,
    required this.filters,
    required this.mayWrite,
  });

  final Json country;
  final _Acts acts;
  final AuthController auth;
  final FiltersController filters;
  final bool mayWrite;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answer = mapOrNull(country['answer']);
    final place = mapOf(country['jurisdiction']);
    final onFile = rowsOf(country['premises']);
    final duties = rowsOf(country['obligations']);
    final approval = mapOrNull(answer?['approval']);

    return Panel(
      title: nameOf(strings, place) ?? '',
      rows: [
        AnswerRow(
          question: 'permanent_establishment',
          answer: answer,
          below: [
            // Nobody concludes from an answer that has since been replaced, or concludes twice.
            if (answer != null && answer['conclusion'] == null)
              ApprovalStep(
                auth: auth,
                filters: filters,
                approval: approval,
                may: auth.may('legal.approve_actions'),
                ask: acts.askConclusion(answer),
                carryOut: acts.conclude(answer),
                done: (_) => SectionedPage.refresh(context),
              ),
          ],
        ),
        for (final one in rowsOf(country['presences']))
          _Presence(one, [
            if (mayWrite) ...[
              if (one['is_confirmed'] != true) acts.confirm(one),
              acts.record(one),
              if (one['effective_to'] == null) acts.end(one),
            ],
          ]),
        if (onFile.isNotEmpty)
          PanelRow(
            children: [
              Fact(
                strings('legal.crossBorder.presence.premisesOnFile'),
                together(strings, [for (final one in onFile) isolated('${one['name']}')]),
              ),
            ],
          ),
        ...dutyRows(context, duties),
      ],
      foot: mayWrite
          ? ActRow([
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
              ),
            ], done: (_) => SectionedPage.refresh(context))
          : null,
    );
  }
}

/// What is known of one, in one line. What nobody counted is left out and never read as none.
class _Presence extends StatelessWidget {
  const _Presence(this.presence, this.acts);

  final Json presence;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kind = strings('legal.crossBorder.presence.kind.${presence['kind']}');
    String? counted(String name, String one) => switch (presence[name]) {
      final num count => strings.plural(one, count.toInt()),
      _ => null,
    };

    return PanelRow(
      children: [
        DatedRecord(
          presence,
          says: presence['description'] == null ? kind : '$kind: ${named(presence['description'])}',
          note: inTurn([
            together(strings, [
              counted('personnel_count', 'legal.crossBorder.presence.people'),
              counted('days_present', 'legal.crossBorder.presence.daysThere'),
            ]),
            switch (presence['has_premises']) {
              true => strings('legal.crossBorder.presence.premises'),
              false => strings('legal.crossBorder.presence.noPremises'),
              _ => null,
            },
            switch (presence['agent_concludes_contracts']) {
              true => strings('legal.crossBorder.presence.signs'),
              false => strings('legal.crossBorder.presence.signsNot'),
              _ => null,
            },
            named(presence['source_note']),
          ]),
          acts: acts,
          done: (_) => SectionedPage.refresh(context),
        ),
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
          FormAsk.words('description', _said('what')),
          FormAsk.words('personnel_count', _field('personnel_count'), number: true),
          FormAsk.words('days_present', _field('days_present'), number: true),
          yesNoAsk(strings, 'has_premises', _field('has_premises')),
          yesNoAsk(strings, 'agent_concludes_contracts', _field('agent_concludes_contracts')),
          FormAsk.day('effective_from', strings('legal.crossBorder.supply.since'), required: true),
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

  RecordAct confirm(Json presence, {bool proposed = false}) => RecordActs(
    strings,
  ).confirm((body) => _read(api.confirmPresence(idOf(presence['id']), body)), proposed: proposed);
  RecordAct end(Json presence) =>
      RecordActs(strings).end((body) => _read(api.endPresence(idOf(presence['id']), body)));
  RecordAct refuse(Json presence) =>
      RecordActs(strings)
          .refuse(presence, (body) => _read(api.endPresence(idOf(presence['id']), body)));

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
