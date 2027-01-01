/// The strategy adviser of one company: how it stands, what it did and what asks for an answer, what it may do by
/// itself and on whose authority. `?run=` opens one of its days and `?mandate=` one of its mandates, each on a page
/// of its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/figures.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/asking.dart' show LinkStart, saidIn;
import '../parts/record.dart';
import '../parts/told.dart';
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import '../../../kit/kit.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'officer_day.dart';
import 'officer_lead.dart';
import 'officer_mandate.dart';
import 'officer_words.dart';

class OfficerScreen extends StatefulWidget {
  const OfficerScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `{'run': '31'}` or `{'mandate': '4'}` where a link names one.
  final Map<String, String> at;

  @override
  State<OfficerScreen> createState() => _OfficerScreenState();
}

class _OfficerScreenState extends State<OfficerScreen> {
  late final _start = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.officer',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = OfficerDesk(auth: widget.auth, filters: widget.filters, subject: subject);
      final at = _start.of(subject);
      final (run, mandate) = (numberIn(at, 'run'), numberIn(at, 'mandate'));

      return [
        if (run != null)
          _OneDay(run, desk: desk)
        else if (mandate != null)
          RecordSection(
            load: () async {
              final (:one, :officer) = await desk.repository.mandateAndItsAdviser(mandate);

              return {'one': one, 'officer': officer};
            },
            builder: (context, read) =>
                OneMandate(mapOf(read['one']), desk: desk, officer: mapOrNull(read['officer'])),
          )
        else ...[
          RecordSection(
            load: desk.repository.officer,
            builder: (context, officer) => _whole(context, officer, desk),
          ),
        ],
      ];
    },
  );

  /// What asks for a yes and how it stands answer first; what it may do and on whose authority stand beside them.
  Widget _whole(BuildContext context, Json officer, OfficerDesk desk) {
    final (today, proposed) = (mapOrNull(officer['today']), mapOrNull(officer['proposed']));
    final duties = rowsOf(mapOf(officer['choices'])['duties']);
    final mayAnswer = mapOf(officer['may'])['answer_steps'] == true;
    final asks = mayAnswer && today != null ? asksOf(today) : const <Json>[];
    final mandateFirst =
        asks.isEmpty && mapOf(proposed?['approval'])['may_answer'] == true && proposed != null;

    Widget lead([Cuts? grip]) => _Stands(officer, desk: desk, grip: grip);
    Widget? waits([Cuts? grip]) => asks.isNotEmpty
        ? AsksForAYes(asks, desk: desk, grip: grip)
        : mandateFirst
        ? MandateWaiting(proposed, desk: desk, officer: officer, isFirst: true, grip: grip)
        : null;

    return Sides([
      if (waits() == null)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => waits(grip)!)
      else ...[
        lead(),
        waits()!,
      ],
      if (proposed != null && !mandateFirst) MandateWaiting(proposed, desk: desk, officer: officer),
      Aside(
        BehindIt.of(
          'officer',
          'strategy',
          company: idOf(desk.subject.company['id']),
          auth: widget.auth,
          filters: widget.filters,
          child: today == null
              ? Tile(
                  title: told(context, 'day.noneTitle'),
                  child: ProseText(told(context, 'day.none')),
                )
              : OfficerDay(
                  today,
                  desk: desk,
                  mayAnswer: mayAnswer,
                  isAnsweredAbove: asks.isNotEmpty,
                ),
        ),
      ),
      Aside(OfficerLists(mapOf(officer['lists']), duties: {for (final one in duties) one['key']})),
      Aside(OfficerMandate(officer, desk: desk, hasDays: today != null)),
    ]);
  }
}

/// A day out of the list of them.
class _OneDay extends StatelessWidget {
  const _OneDay(this.run, {required this.desk});

  final int run;
  final OfficerDesk desk;

  @override
  Widget build(BuildContext context) => RecordSection(
    load: () async {
      final (run: day, :mayAnswer) = await desk.repository.day(run);

      return {'day': day, 'may_answer': mayAnswer};
    },
    missing: told(context, 'day.missing'),
    builder: (context, read) =>
        OfficerDay(mapOf(read['day']), desk: desk, mayAnswer: read['may_answer'] == true),
  );
}

/// How it stands now, since when and by whom, and the acts that hold at once: pause, stop, let it go on.
class _Stands extends StatelessWidget {
  const _Stands(this.officer, {required this.desk, this.grip});

  final Json officer;
  final OfficerDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final state = officer['state'];
    final pause = mapOrNull(officer['pause']);
    final acts = _acts(context);

    return LeadFigure(
      grip: grip,
      label: told(context, 'stands.label'),
      verdict: told(context, 'stands.$state'),
      answer: [
        ProseText(told(context, 'means.$state')),
        if (pause != null)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(told(context, 'rests.since'), value: moment(context, pause['since'])),
              if (state != 'stopped')
                FactRow(
                  told(context, 'rests.until'),
                  value: dayOf(context, pause['until']) ?? told(context, 'rests.open'),
                ),
              if (pause['by'] case final String who)
                FactRow(told(context, 'rests.by'), value: isolated(who)),
              if (pause['because'] case final String because when because.isNotEmpty)
                FactRow(told(context, 'rests.because'), value: isolated(because)),
            ],
          ),
        if (mapOrNull(officer['today']) case final today?)
          Later<Json>(
            beside: today,
            load: () => desk.repository.days(1),
            failed: (context, missed) => missed,
            builder: (context, found) => switch (rowsOf(found?['data'])) {
              final days when days.length > 1 => DaysOfWork(days, desk: desk),
              _ => const SizedBox.shrink(),
            },
          ),
        if (sentence(context, officer['limit_reached']) case final reached?)
          NoteBox(tone: Urgency.warning, title: told(context, 'limit'), lines: [reached]),
        if (acts.isNotEmpty)
          ActBar(firm: state == 'paused', first: acts.first, others: acts.sublist(1)),
      ],
      // Beside the corner of what waits, where nothing else stands.
      scope: [
        if (desk.tap(context, '/strategy/workspace?entity=${desk.subject.company['id']}')
            case final open?)
          LinkLine(told(context, 'ask'), open),
      ],
    );
  }

  List<PageAct> _acts(BuildContext context) {
    final (may, state) = (mapOf(officer['may']), officer['state']);
    final repository = desk.repository;
    String t(String key) => told(context, 'acts.$key');
    final because = noteAsk('because', t('because'), required: false);

    return [
      if (may['resume'] == true && state == 'paused')
        askAct(
          t('resume'),
          body: t('resumeBody'),
          asks: () async =>
              (_) => const <FormAsk>[],
          send: (_) => repository.resume(),
          done: t('resumed'),
        ),
      if (may['pause'] == true && state != 'paused')
        askAct(
          t('pause'),
          title: t('pauseTitle'),
          body: t('pauseBody'),
          asks: () async =>
              (_) => [FormAsk.day('until', t('until'), hint: t('untilHint')), because],
          send: (answers) {
            final said = saidIn(answers);

            return repository.pause(
              until: said['until'] as String?,
              because: said['because'] as String?,
            );
          },
          done: t('paused'),
        ),
      if (may['stop'] == true)
        askAct(
          t('stop'),
          title: t('stopTitle'),
          body: t('stopBody'),
          danger: true,
          asks: () async =>
              (_) => [because],
          send: (answers) => repository.stop(because: saidIn(answers)['because'] as String?),
          done: t('stopped'),
        ),
    ];
  }
}
