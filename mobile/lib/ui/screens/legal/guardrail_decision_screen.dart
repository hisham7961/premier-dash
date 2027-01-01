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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'guardrail_gate.dart';
import 'guardrail_pieces.dart';
import 'guardrail_why.dart';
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
      regions: _parts,
    );
  }

  /// Whether somebody still has to answer it.
  static bool _waits(Json decision) =>
      decision['effect'] == 'held' &&
      decision['asked'] != null &&
      rowsOf(decision['releases']).isEmpty;

  List<Widget> _parts(BuildContext context, Json decision, GuardrailWords words) {
    final strings = Strings.of(context);

    final waits = _waits(decision);
    AtTheGate lead(Cuts? grip) => AtTheGate(
      name: words.subject(strings, decision),
      about: decision['what'] == null ? null : words.operation(strings, decision['operation']),
      at: atGateOf(decision['effect']),
      isTried: true,
      says: words.word(strings, 'effect', decision['effect']),
      because: [
        inLanguage(strings, decision['reason_en'], decision['reason_ar']),
        words.maybe(strings, 'what_to_do', decision['finding']),
      ],
      grip: grip,
    );
    Widget below(Cuts? grip) => waits
        ? _answer(context, strings, decision, words, grip)
        : _tried(context, strings, decision, words, grip);

    return [
      Sides([
        if (Gripping.isFor(context))
          Gripping(above: lead, below: below)
        else ...[
          lead(null),
          below(null),
        ],
        if (waits) Aside(_tried(context, strings, decision, words, null)),
        Aside(_since(context, strings, decision, words)),
        WorkOn(rowsOf(decision['work']), auth: desk.auth),
        // Beside what was tried on a tablet, where it is seen without a scroll.
        Aside(
          HowReached(
            desk: desk,
            words: words,
            title: strings('legal.guardrail.how'),
            answer: mapOf(decision['trace']),
            entity: mapOrNull(decision['entity']),
            companies: rowsOf(decision['companies']),
          ),
        ),
      ]),
    ];
  }

  /// The person it waits for: who stands there since when, and the answer. On the signal where this reader may give it.
  Widget _answer(
    BuildContext context,
    Strings strings,
    Json decision,
    GuardrailWords words,
    Cuts? grip,
  ) {
    String t(String key) => strings('legal.guardrail.$key');
    final isMine = answersTo(decision).isNotEmpty;
    final mayAskMore = desk.mayAskMore && decision['escalated'] != true;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (hues) => hues.orchid,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('waitingHere'))),
            ProseText(
              whoAndSince(context, words, decision).join('\n'),
              style: context.type.bodyMedium,
            ),
            ActRow([
              if (isMine)
                RecordAct.asking(
                  t('answer'),
                  () => AnswerSheet(desk, words, decision),
                  primary: true,
                ),
              if (mayAskMore)
                RecordAct(t('askMore'), () async {
                  await desk.guardrails.askMorePeople(id);

                  return true;
                }, quiet: isMine),
            ]),
          ],
        ),
      ),
    );
  }

  /// What was tried, by whom, and for whom.
  Widget _tried(
    BuildContext context,
    Strings strings,
    Json decision,
    GuardrailWords words,
    Cuts? grip,
  ) {
    String t(String key) => strings('legal.guardrail.$key');
    final formats = formatsOf(context);
    final summary = mapOf(decision['summary']);
    final companies = rowsOf(decision['companies']);

    return Tile(
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('whatWasDone'))),
            Pairs([
              if (formats.range('${summary['from'] ?? ''}', '${summary['to'] ?? ''}')
                  case final period?)
                (t('period'), period),
              if (summary['format'] case final format?) (t('format'), '$format'.toUpperCase()),
              // While it waits, who asks and since when stand with the answer.
              if (!_waits(decision)) ...[
                (t('who'), named(whoTried(strings, words, decision))),
                (t('when'), formats.dateTime('${decision['decided_at']}')),
              ],
              if (nameOf(strings, decision['entity']) case final entity?)
                (t('entity'), named(entity)),
              if (companies.isNotEmpty) (t('companies'), namesOf(context, companies)),
            ]),
          ],
        ),
      ),
    );
  }

  /// What people did about it: the request to let it go ahead, and what was given and taken back. Where nothing did, one
  /// line says so; one nobody waits for can still be put right.
  Widget _since(BuildContext context, Strings strings, Json decision, GuardrailWords words) {
    String t(String key) => strings('legal.guardrail.$key');
    final approvals = rowsOf(decision['approvals']);
    final releases = rowsOf(decision['releases']);
    final isAnswered = decision['effect'] != 'held' || releases.isNotEmpty;
    final putRight = (isAnswered || decision['asked'] == null) && answersTo(decision).isNotEmpty
        ? ActRow([RecordAct.asking(t('answer'), () => AnswerSheet(desk, words, decision))])
        : null;

    return RowPanel(
      title: t('becameOf'),
      about: approvals.isEmpty && releases.isEmpty ? t('nothingSince') : null,
      foot: putRight,
      children: [
        for (final asked in approvals) _asked(context, strings, asked),
        for (final release in releases) _released(context, strings, release, words),
      ],
    );
  }

  Widget _asked(BuildContext context, Strings strings, Json asked) => EntryRow(
    name: strings('legal.guardrail.releaseOnce'),
    about: together(strings, [
      named(nameOf(strings, asked['decided_by'])),
      isolated(formatsOf(context).dateTime('${asked['decided_at'] ?? asked['asked_at']}')),
    ]),
    figure: ApprovalChip(asked['status']),
  );

  Widget _released(BuildContext context, Strings strings, Json release, GuardrailWords words) {
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String at(Object? moment) => isolated(formatsOf(context).dateTime('${moment ?? ''}'));
    final stands = release['standing'] == true;
    final to = nameOf(strings, release['granted_to']);

    return EntryRow(
      name: words.word(strings, 'release_kind', release['kind']),
      about: words.maybe(strings, 'basis', release['basis']),
      state: NewsMark(
        t(
          release['revoked_at'] != null
              ? 'takenBack'
              : stands
              ? 'stillLasts'
              : 'ranOut',
        ),
        news: stands ? News.good : News.calm,
      ),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          QuoteText('${release['reason']}'),
          ProseText(
            t(to == null ? 'givenToAll' : 'givenTo', {
              'by': named(nameOf(strings, release['granted_by'])),
              'to': named(to),
              'at': at(release['granted_at']),
              'until': at(release['expires_at']),
            }),
            style: context.type.bodySmall,
          ),
          if (release['revoked_at'] != null) ...[
            ProseText(
              t('takenBackBy', {
                'by': named(nameOf(strings, release['revoked_by'])),
                'at': at(release['revoked_at']),
              }),
              style: context.type.bodySmall,
            ),
            QuoteText('${release['revoked_reason']}'),
          ],
          if (stands && desk.mayTakeBack)
            ActRow([
              RecordAct.asking(t('takeBack'), () => takeBackSheet(context, desk, words, release)),
            ]),
        ],
      ),
    );
  }
}
