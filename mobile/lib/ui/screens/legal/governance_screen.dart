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
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_behind.dart';
import 'company_forms.dart';
import 'company_owners.dart';
import 'company_pieces.dart';
import 'company_signers.dart';
import 'company_words.dart';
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
        CompanyLine(desk.company),
        AsyncSection<Json>(
          rows: 2,
          load: desk.record.standing,
          builder: (context, standing) => _Standing(standing, isPlanned: desk.isPlanned),
        ),
        AsyncSection<Json>(
          rows: 2,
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
          rows: 2,
          load: () async {
            final (facts, kinds) = (desk.record.facts(), desk.record.kinds());
            await Future.wait([facts, kinds]);

            return (await facts, await kinds);
          },
          builder: (context, read) => _Licences(read.$1, rowsOf(read.$2['data'])),
        ),
        AsyncSection<List<Json>>(
          rows: 4,
          load: desk.record.decisions,
          builder: (context, acts) => _Decisions(forms, acts, onWritten: written),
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
    final theme = Theme.of(context);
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

    Widget line(List<String> names, String says) => PanelRow(
      children: [
        if (names.isNotEmpty)
          Text(formatsOf(context).list(names), style: theme.textTheme.titleSmall),
        ProseText(says, style: theme.textTheme.bodyMedium),
      ],
    );

    return Panel(
      title: strings('legal.governance.standing'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StandingChip((
                label: strings(
                  supported
                      ? 'legal.governance.existenceSupported'
                      : 'legal.governance.existenceUnsupported',
                ),
                mark: supported ? Mark.good : Mark.warning,
              )),
            ),
            if (why(existence['problems']) case final words when words.isNotEmpty)
              ProseText(words, style: theme.textTheme.bodyMedium),
          ],
        ),
        if (!isPlanned && (open.isNotEmpty || held.isNotEmpty)) ...[
          PanelRow(
            children: [
              Semantics(
                header: true,
                child: Text(strings('legal.governance.moves'), style: theme.textTheme.titleSmall),
              ),
              if (held.length == 1 && open.isEmpty)
                ProseText(held.keys.single, style: theme.textTheme.bodyMedium),
            ],
          ),
          if (open.isNotEmpty) line(open, strings('legal.governance.moveReady')),
          if (held.length > 1 || open.isNotEmpty)
            for (final MapEntry(key: says, value: names) in held.entries) line(names, says),
        ],
      ],
    );
  }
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
        if (holders.isNotEmpty && register['withheld'] != true)
          PanelRow(
            children: [
              for (final fact in holders)
                if (mapOf(fact['value']) case final value)
                  Fact(
                    fact['masked'] == true
                        ? strings('legal.record.nameWithheld')
                        : isolated('${value['name']}'),
                    isWithheld(value['percentage'])
                        ? strings('legal.shared.withheld')
                        : shareText(value['percentage']) ?? strings('legal.owners.through.noShare'),
                  ),
            ],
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

/// The decisions of the company's bodies, the latest first, each opening on its own page.
class _Decisions extends StatelessWidget {
  const _Decisions(this.forms, this.acts, {required this.onWritten});

  final RecordForms forms;
  final List<Json> acts;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Panel(
      title: strings('legal.governance.register'),
      note: strings('legal.decision.registerBody'),
      rows: [
        if (acts.isEmpty) SaidInstead(strings('legal.governance.noActs')),
        for (final act in acts)
          PanelRow(
            onTap: () => openPage<void>(
              context,
              DecisionScreen(desk: forms.desk, id: idOf(act['id']), onWritten: onWritten),
            ),
            children: [
              FigureRow(
                start: Text(
                  isolated(decisionTitle(strings, act)),
                  style: theme.textTheme.titleSmall,
                ),
                end: StandingChip(decisionStanding(strings, act)),
              ),
              ProseText(
                together(strings, [
                  decisionKind(strings, act),
                  decidedWhen(strings, act),
                  dividendLine(strings, act),
                ]),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
      ],
      foot: forms.desk.mayWrite
          ? ActRow([
              RecordAct(strings('legal.decision.write'), () => writeAndOpen(context, forms)),
            ], done: (_) => onWritten())
          : null,
    );
  }
}
