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
import '../parts/words.dart' show PartsBelow;
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'officer_day.dart';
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
          ProseText(told(context, 'subtitle'), style: Theme.of(context).textTheme.bodySmall),
          RecordSection(
            load: desk.repository.officer,
            builder: (context, officer) => _whole(context, officer, desk),
          ),
        ],
      ];
    },
  );

  Widget _whole(BuildContext context, Json officer, OfficerDesk desk) {
    final (today, proposed) = (mapOrNull(officer['today']), mapOrNull(officer['proposed']));
    final duties = rowsOf(mapOf(officer['choices'])['duties']);

    return PartsBelow([
      BehindIt.of(
        'officer',
        'strategy',
        company: idOf(desk.subject.company['id']),
        auth: widget.auth,
        filters: widget.filters,
        child: _Stands(officer, desk: desk),
      ),
      if (proposed != null) MandateWaiting(proposed, desk: desk),
      if (today == null)
        SectionCard(
          title: told(context, 'day.noneTitle'),
          child: ProseText(told(context, 'day.none')),
        )
      else ...[
        OfficerDay(today, desk: desk, mayAnswer: mapOf(officer['may'])['answer_steps'] == true),
        OfficerDays(desk: desk),
      ],
      OfficerLists(mapOf(officer['lists']), duties: {for (final one in duties) one['key']}),
      OfficerMandate(officer, desk: desk),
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
  const _Stands(this.officer, {required this.desk});

  final Json officer;
  final OfficerDesk desk;

  @override
  Widget build(BuildContext context) {
    final state = officer['state'];
    final pause = mapOrNull(officer['pause']);
    final acts = _acts(context);

    return LeadFigure(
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
        if (sentence(context, officer['limit_reached']) case final reached?)
          NoteBox(tone: Urgency.warning, title: told(context, 'limit'), lines: [reached]),
        if (acts.isNotEmpty)
          ActBar(firm: state == 'paused', first: acts.first, others: acts.sublist(1)),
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
