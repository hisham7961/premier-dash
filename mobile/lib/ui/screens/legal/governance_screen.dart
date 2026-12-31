/// How a company is governed: its standing, who owns it and may sign for it, what it is licensed to
/// do, and what its bodies decided.
///
/// What a body decided and what an authority did about it are two things. A decision has no effect
/// in law because it is on record here, and no word on this page says that it has.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_behind.dart';
import 'company_forms.dart';
import 'company_owners.dart';
import 'company_pieces.dart';
import 'company_signers.dart';
import 'company_words.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'decision_acts.dart' show writeAndOpen;
import 'decision_dividend.dart' show dividendLine;
import 'decision_screen.dart';
import 'entities_screen.dart' show CompanyLine;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';

class GovernanceScreen extends StatelessWidget {
  const GovernanceScreen({super.key, required this.auth, required this.filters, this.onWritten});

  final AuthController auth;
  final FiltersController filters;

  /// Asks the page this one was opened from again, once something was written.
  final Future<void> Function()? onWritten;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.governance,
    title: Strings.of(context)('legal.governance.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = CompanyDesk.of(auth, filters, subject);
      final forms = RecordForms(desk);
      Future<void> written() => Future.wait([SectionedPage.refresh(context), ?onWritten?.call()]);

      return [
        AsyncSection<List<Json>>(
          rows: 4,
          panel: true,
          called: Strings.of(context)('legal.governance.register'),
          load: desk.record.decisions,
          builder: (context, acts) => _Decisions(
            forms,
            acts,
            who: CompanyLine(desk.company),
            onWritten: written,
          ),
        ),
        AsyncSection<Json>(
          rows: 2,
          called: Strings.of(context)('legal.governance.standing'),
          load: desk.record.standing,
          builder: (context, standing) => _Standing(standing, isPlanned: desk.isPlanned),
        ),
        AsyncSection<Json>(
          rows: 2,
          called: Strings.of(context)('legal.owners.title'),
          load: desk.record.ownership,
          builder: (context, register) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              _Owners(register),
              if (pathsBehind(register).isNotEmpty) BehindOwners(desk, register),
            ],
          ),
        ),
        SignersPanel(forms, onWritten: written),
        AsyncSection<(List<Json>, Json)>(
          called: Strings.of(context)('legal.governance.licences'),
          rows: 2,
          load: () async {
            final (facts, kinds) = (desk.record.facts(), desk.record.kinds());
            await Future.wait([facts, kinds]);

            return (await facts, await kinds);
          },
          builder: (context, read) => _Licences(read.$1, rowsOf(read.$2['data'])),
        ),
      ];
    },
  );
}

/// What stands behind a company's existence, and which changes of standing a decision on record
/// already names. A reason that holds for every one of them is said once.
class _Standing extends StatelessWidget {
  const _Standing(this.standing, {required this.isPlanned});

  final Json standing;

  /// One that nobody has formed yet has no standing to change.
  final bool isPlanned;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final existence = mapOf(standing['existence']);
    final supported = existence['supported'] == true;
    String why(Object? problems) => [
      for (final problem in listOf(problems))
        strings.or('legal.governance.problem.$problem', '$problem'),
    ].join(' ');

    final open = <String>[];
    final held = <String, List<String>>{};
    for (final MapEntry(key: status, value: raw) in mapOf(standing['lifecycle']).entries) {
      final move = mapOf(raw);
      final name = strings('legal.governance.entityStatus.$status');
      if (move['ready'] == true) {
        open.add(name);
      } else {
        held.putIfAbsent(why(move['problems']), () => []).add(name);
      }
    }

    final problems = why(existence['problems']);
    final says = strings(
      supported ? 'legal.governance.existenceSupported' : 'legal.governance.existenceUnsupported',
    );
    final hasMoves = !isPlanned && (open.isNotEmpty || held.isNotEmpty);
    Widget moves(BuildContext context) => Padding(
      padding: const EdgeInsets.only(bottom: Space.three),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (open.isNotEmpty) _move(context, open, strings('legal.governance.moveReady')),
          for (final MapEntry(key: says, value: names) in held.entries)
            _move(context, held.length == 1 && open.isEmpty ? const [] : names, says),
        ],
      ),
    );

    // The proof is the usual state. Where it is missing the piece has the hue of what wants attention.
    return Tile(
      block: supported ? null : (hues) => hues.amber,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(strings('legal.governance.standing')),
            Text(says, style: supported ? context.type.bodyMedium : context.type.titleLarge),
            if (problems.isNotEmpty) ProseText(problems, style: context.type.bodyMedium),
            if (hasMoves) FoldRow(name: strings('legal.governance.moves'), within: moves),
          ],
        ),
      ),
    );
  }

  Widget _move(BuildContext context, List<String> names, String says) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (names.isNotEmpty) Text(formatsOf(context).list(names), style: context.type.titleSmall),
      ProseText(says, style: context.type.bodyMedium),
    ],
  );
}

/// How much of the company is accounted for, and by whom, the largest holding first.
class _Owners extends StatelessWidget {
  const _Owners(this.register);

  final Json register;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final holders = [
      for (final one in rowsOf(register['classes'])) ...bySize(rowsOf(one['holders'])),
    ];

    return HoldingsPanel(
      register,
      rows: [
        if (register['withheld'] != true)
          for (final fact in holders)
            if (mapOf(fact['value']) case final value)
              EntryRow(
                name: fact['masked'] == true
                    ? strings('legal.record.nameWithheld')
                    : isolated('${value['name']}'),
                figureText: isWithheld(value['percentage'])
                    ? strings('legal.shared.withheld')
                    : shareText(value['percentage']) ?? strings('legal.owners.through.noShare'),
              ),
      ],
    );
  }
}

/// What the company is licensed to do and until when. One that has ended stays among the record's
/// own pages.
class _Licences extends StatelessWidget {
  const _Licences(this.facts, this.kinds);

  final List<Json> facts;
  final List<Json> kinds;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final today = todayHere();

    return RecordPanel(
      title: strings('legal.governance.licences'),
      empty: strings('legal.record.none'),
      rows: [
        for (final kind in kinds)
          if (const {'licence', 'certificate'}.contains(kind['key']))
            for (final fact in facts)
              if (fact['fact_key'] == kind['key'] &&
                  const {'in_force', 'not_yet'}.contains(fact['state']))
                factRow(strings, fact, kind, today: today),
      ],
    );
  }
}

/// The decisions of the company's bodies on the days they were taken, over what an authority did about each. What waits for
/// somebody grips into it, and the register stands under both.
class _Decisions extends StatefulWidget {
  const _Decisions(this.forms, this.acts, {required this.who, required this.onWritten});

  final RecordForms forms;
  final List<Json> acts;

  /// Whose decisions they are, over the first of them.
  final Widget who;
  final Future<void> Function() onWritten;

  /// A draft or a proposal waits for a second person, and one on record for the authority.
  static bool waits(Json act) => switch (act['record_state']) {
    'recorded' => mapOf(act['effect'])['state'] == 'awaiting_registration',
    'drafted' => true,
    _ => false,
  };

  @override
  State<_Decisions> createState() => _DecisionsState();
}

class _DecisionsState extends State<_Decisions> {
  Object? _chosen;

  Future<void> _open(Json act) => openPage<void>(
    context,
    DecisionScreen(desk: widget.forms.desk, id: idOf(act['id']), onWritten: widget.onWritten),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = widget.acts;
    // What a second person has to agree to comes first, then what the authority has not answered, then what is still written.
    int rank(Json act) => act['record_state'] == 'recorded'
        ? 1
        : const {'proposed', 'agreed'}.contains(mapOf(act['stage'])['key'])
        ? 0
        : 2;
    final waiting = [
      for (final of in const [0, 1, 2])
        for (final act in acts)
          if (_Decisions.waits(act) && rank(act) == of) act,
    ];
    final settled = [
      for (final act in acts)
        if (!_Decisions.waits(act)) act,
    ];
    final write = widget.forms.desk.mayWrite
        ? ActRow([
            RecordAct(strings('legal.decision.write'), () => writeAndOpen(context, widget.forms)),
          ], done: (_) => widget.onWritten())
        : null;
    if (acts.isEmpty) return _lead(context, null, write);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (waiting.isEmpty)
          _lead(context, null, write)
        else if (Gripping.isFor(context))
          Gripping(
            above: (grip) => _lead(context, grip, null),
            below: (grip) => _next(context, waiting, write, grip),
          )
        else ...[
          _lead(context, null, null),
          _next(context, waiting, write, null),
        ],
        if (settled.isNotEmpty) _settled(context, settled),
      ],
    );
  }

  /// What waits for nobody. How most of them stand is said once over them; past the third they lie in one line that names them.
  Widget _settled(BuildContext context, List<Json> settled) {
    final strings = Strings.of(context);
    final standing = <String, int>{};
    for (final act in settled) {
      final it = decisionStanding(strings, act);
      if (it.mark != Mark.good) standing.update(it.label, (many) => many + 1, ifAbsent: () => 1);
    }
    final usual = standing.entries
        .where((one) => one.value > 1)
        .fold<MapEntry<String, int>?>(
          null,
          (most, one) => most == null || one.value > most.value ? one : most,
        );
    final ordered = [
      for (final isUsual in const [false, true])
        for (final act in settled)
          if ((decisionStanding(strings, act).label == usual?.key) == isUsual) act,
    ];
    final rest = ordered.skip(3).toList();

    return RowPanel(
      title: strings('legal.governance.settled'),
      about: usual == null ? null : strings('legal.governance.unlessSaid', {'state': usual.key}),
      foot: ProseText(strings('legal.decision.registerBody'), style: context.type.bodySmall),
      children: [
        for (final act in ordered.take(rest.length == 1 ? 4 : 3)) _row(act, usual: usual?.key),
        if (rest.length > 1)
          FoldRow(
            name: strings.plural('legal.governance.more', rest.length),
            about: formatsOf(context)
                .list([for (final act in rest) isolated(decisionTitle(strings, act))]),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final act in rest) _row(act, usual: usual?.key)],
            ),
          ),
      ],
    );
  }

  Widget _lead(BuildContext context, Cuts? grip, Widget? write) {
    final strings = Strings.of(context);
    final acts = widget.acts;
    final dated = [
      for (final act in acts)
        if (DateTime.tryParse('${act['decided_on']}') != null) act,
    ];
    // Until one is touched, the latest of those that wait for nothing is named: what waits is named beside it.
    final named =
        acts.where((act) => act['id'] == _chosen).firstOrNull ??
        acts.where((act) => !_Decisions.waits(act)).firstOrNull ??
        acts.firstOrNull;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            widget.who,
            Headline(strings('legal.governance.register')),
            if (named == null)
              LeadWord(strings('legal.governance.noActs'))
            else
              EntryRow(
                name: isolated(decisionTitle(strings, named)),
                about: '${_about(strings, named)}\n${decisionStanding(strings, named).label}',
                goesOn: true,
                onTap: () => _open(named),
              ),
            if (dated.isNotEmpty)
              TwoLanes(
                [
                  for (final act in dated)
                    LaneBead(
                      DateTime.parse('${act['decided_on']}'),
                      isHeld: act['record_state'] == 'recorded',
                      answer: act['record_state'] != 'recorded'
                          ? LaneAnswer.none
                          : switch (mapOf(act['effect'])['state']) {
                              'registered' => LaneAnswer.yes,
                              'awaiting_registration' => LaneAnswer.awaited,
                              'refused' => LaneAnswer.no,
                              _ => LaneAnswer.none,
                            },
                    ),
                ],
                above: strings('legal.governance.state.recorded'),
                below: strings('legal.decision.registered'),
                chosen: switch (dated.indexWhere((act) => act['id'] == named?['id'])) {
                  -1 => null,
                  final at => at,
                },
                onChoose: (at) => setState(() => _chosen = dated[at]['id']),
              ),
            // What the register keeps is said under its rows, and here only while there are none.
            if (acts.every(_Decisions.waits))
              ProseText(
                strings('legal.decision.registerBody'),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
            ?write,
            // The piece that grips in needs its room under the years.
            if (grip != null) const SizedBox(height: Space.seven),
          ],
        ),
      ),
    );
  }

  Widget _next(BuildContext context, List<Json> waiting, Widget? write, Cuts? grip) {
    final strings = Strings.of(context);
    final first = waiting.first;

    return Tile(
      // Lime is for whoever may take the step. To somebody who only reads, it is a matter of the company like others.
      rank: widget.forms.desk.mayWrite ? Rank.signal : Rank.usual,
      block: widget.forms.desk.mayWrite ? null : (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(decisionStanding(strings, first).label)),
            // Its name opens it as well. Whoever hears the page has the button.
            GestureDetector(
              behavior: HitTestBehavior.opaque,
              excludeFromSemantics: true,
              onTap: () => _open(first),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  ProseText(
                    isolated(decisionTitle(strings, first)),
                    style: context.type.titleLarge,
                  ),
                  ProseText(_about(strings, first), style: context.type.bodyMedium),
                ],
              ),
            ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                Act(
                  strings('legal.decision.open'),
                  kind: ActKind.main,
                  onPressed: () => _open(first),
                ),
                ?write,
              ],
            ),
            for (final act in waiting.skip(1)) _row(act),
          ],
        ),
      ),
    );
  }

  Widget _row(Json act, {String? usual}) {
    final strings = Strings.of(context);
    final standing = decisionStanding(strings, act);

    return EntryRow(
      name: isolated(decisionTitle(strings, act)),
      about: _about(strings, act),
      // One that is registered, or that asks for no registering, is as it should be.
      state: switch (standing.mark) {
        Mark.good => null,
        _ when standing.label == usual => null,
        final mark => NewsMark(
          standing.label,
          news: switch (mark) {
            Mark.bad => News.critical,
            Mark.warning => News.watch,
            _ => News.calm,
          },
        ),
      },
      goesOn: true,
      onTap: () => _open(act),
    );
  }

  String _about(Strings strings, Json act) => together(strings, [
    decisionKind(strings, act),
    decidedWhen(strings, act),
    dividendLine(strings, act),
  ]);
}
