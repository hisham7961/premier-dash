/// One operation that met the guardrails: what became of it, why, and what people did about it
/// since.
///
/// The reason and the comparison are read from the decision as it was recorded. The policy may say
/// something else by now, and the person who was stopped was stopped by what it said then.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'guardrail_pieces.dart';
import 'paper_pieces.dart';
import 'work_pieces.dart';

class GuardrailDecisionScreen extends StatelessWidget {
  const GuardrailDecisionScreen({super.key, required this.desk, required this.id});

  final GuardrailDesk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<GuardrailWords>(
      title: strings('legal.guardrail.title'),
      load: () async => mapOf((await desk.guardrails.decision(id))['data']),
      words: desk.guardrails.words,
      open: (id) => GuardrailDecisionScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.guardrail.notHere'),
        body: strings('legal.guardrail.notHereBody'),
      ),
      next: (context, decision, words) => answersTo(decision).isEmpty
          ? null
          : RecordAct.asking(
              strings('legal.guardrail.answer'),
              () => AnswerSheet(desk, words, decision),
              // One nobody waits for can still be put right.
              primary: decision['asked'] != null,
            ),
      regions: _parts,
    );
  }

  List<Widget> _parts(BuildContext context, Json decision, GuardrailWords words) {
    final strings = Strings.of(context);

    return [
      RecordHead(
        title: words.subject(strings, decision),
        lines: [if (decision['what'] != null) words.operation(strings, decision['operation'])],
      ),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: OutcomeChip(words, 'effect', decision['effect']),
              ),
              ProseText(
                inLanguage(strings, decision['reason_en'], decision['reason_ar']) ?? '',
                style: Theme.of(context).textTheme.bodyMedium,
              ),
              if (words.maybe(strings, 'what_to_do', decision['finding']) case final toDo?)
                ProseText(toDo, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
        ),
      ),
      _since(context, strings, decision, words),
      WorkOn(rowsOf(decision['work']), auth: desk.auth),
      _tried(context, strings, decision, words),
      HowReached(
        desk: desk,
        words: words,
        title: strings('legal.guardrail.how'),
        answer: mapOf(decision['trace']),
        entity: mapOrNull(decision['entity']),
        companies: rowsOf(decision['companies']),
      ),
    ];
  }

  /// What was tried, by whom, and for whom.
  Widget _tried(BuildContext context, Strings strings, Json decision, GuardrailWords words) {
    String t(String key) => strings('legal.guardrail.$key');
    final formats = formatsOf(context);
    final summary = mapOf(decision['summary']);
    final companies = rowsOf(decision['companies']);

    return Panel(
      title: t('whatWasDone'),
      rows: [
        PanelRow(
          children: [
            if (formats.range('${summary['from'] ?? ''}', '${summary['to'] ?? ''}')
                case final period?)
              Fact(t('period'), period),
            if (summary['format'] case final format?) Fact(t('format'), '$format'.toUpperCase()),
            Fact(t('who'), named(whoTried(strings, words, decision))),
            Fact(t('when'), formats.dateTime('${decision['decided_at']}')),
            if (nameOf(strings, decision['entity']) case final entity?)
              Fact(t('entity'), named(entity)),
            if (companies.isNotEmpty) Fact(t('companies'), namesOf(context, companies)),
          ],
        ),
      ],
    );
  }

  /// What people did about it: the request to let it go ahead, and what was given and taken back.
  Widget _since(BuildContext context, Strings strings, Json decision, GuardrailWords words) {
    String t(String key) => strings('legal.guardrail.$key');
    final theme = Theme.of(context);
    final approvals = rowsOf(decision['approvals']);
    final releases = rowsOf(decision['releases']);
    final waits = decision['effect'] == 'held' && decision['asked'] != null && releases.isEmpty;
    final next = waits ? nextIfNobodyAnswers(context, decision) : null;
    final own = waits && mapOf(decision['may'])['own'] == true && answersTo(decision).isEmpty;
    final mayAskMore = waits && desk.mayAskMore && decision['escalated'] != true;

    return Panel(
      title: t('becameOf'),
      note: approvals.isEmpty && releases.isEmpty ? t('nothingSince') : null,
      rows: [
        for (final asked in approvals) _asked(context, strings, asked),
        for (final release in releases) _released(context, strings, release, words),
      ],
      foot: next == null && !own && !mayAskMore
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                if (own) ProseText(t('yourOwn'), style: theme.textTheme.bodyMedium),
                if (next != null) ProseText(next, style: theme.textTheme.bodyMedium),
                if (mayAskMore)
                  ActRow([
                    RecordAct(t('askMore'), () async {
                      await desk.guardrails.askMorePeople(id);

                      return true;
                    }),
                  ]),
              ],
            ),
    );
  }

  Widget _asked(BuildContext context, Strings strings, Json asked) {
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(strings('legal.guardrail.releaseOnce'), style: theme.textTheme.labelLarge),
          end: ApprovalChip(asked['status']),
        ),
        ProseText(
          together(strings, [
            named(nameOf(strings, asked['decided_by'])),
            isolated(formatsOf(context).dateTime('${asked['decided_at'] ?? asked['asked_at']}')),
          ]),
          style: theme.textTheme.bodySmall,
        ),
      ],
    );
  }

  Widget _released(BuildContext context, Strings strings, Json release, GuardrailWords words) {
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String at(Object? moment) => isolated(formatsOf(context).dateTime('${moment ?? ''}'));
    final theme = Theme.of(context);
    final stands = release['standing'] == true;
    final to = nameOf(strings, release['granted_to']);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            words.word(strings, 'release_kind', release['kind']),
            style: theme.textTheme.labelLarge,
          ),
          end: StatusChip(
            t(
              release['revoked_at'] != null
                  ? 'takenBack'
                  : stands
                  ? 'stillLasts'
                  : 'ranOut',
            ),
            tone: stands ? PremierColors.of(context).positive : null,
          ),
        ),
        if (words.maybe(strings, 'basis', release['basis']) case final basis?)
          ProseText(basis, style: theme.textTheme.bodyMedium),
        QuoteText('${release['reason']}'),
        ProseText(
          t(to == null ? 'givenToAll' : 'givenTo', {
            'by': named(nameOf(strings, release['granted_by'])),
            'to': named(to),
            'at': at(release['granted_at']),
            'until': at(release['expires_at']),
          }),
          style: theme.textTheme.bodySmall,
        ),
        if (release['revoked_at'] != null) ...[
          ProseText(
            t('takenBackBy', {
              'by': named(nameOf(strings, release['revoked_by'])),
              'at': at(release['revoked_at']),
            }),
            style: theme.textTheme.bodySmall,
          ),
          QuoteText('${release['revoked_reason']}'),
        ],
        if (stands && desk.mayTakeBack)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ActRow([
              RecordAct.asking(t('takeBack'), () => takeBackSheet(context, desk, release)),
            ]),
          ),
      ],
    );
  }
}
