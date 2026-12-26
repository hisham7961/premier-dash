/// Whoever is chosen in the office: who it is, how they stand and why, what they do with the steps that were
/// done, what comes next, what came out, who stands over them, and what the reader may do. All of it is one
/// answer of the server, and every act goes through the page or the sheet that has it.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf, together;
import '../../../../state/app_state.dart';
import '../../../office/office_session.dart';
import '../../../office/sign_mark.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../parts/amounts.dart';
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/put_to_rest.dart';
import '../parts/who.dart';
import '../work/give_work.dart' show giveWork;
import '../workforce_page.dart';
import 'office_pieces.dart';
import 'office_words.dart';

class FigureCard extends StatefulWidget {
  const FigureCard(
    this.session, {
    super.key,
    required this.subject,
    required this.auth,
    required this.filters,
    required this.opens,
  });

  final OfficeSession session;
  final OfficeSubject subject;
  final AuthController auth;
  final FiltersController filters;
  final Opens opens;

  @override
  State<FigureCard> createState() => _FigureCardState();
}

class _FigureCardState extends State<FigureCard> {
  final _asked = GlobalKey<AsyncSectionState<Json>>();
  Json? _told;

  /// How they stood when they were asked about last.
  late String _stood;

  Figure get _figure => widget.session.figure!;
  int? get _deployment =>
      _figure['being'] == 'ai' ? int.tryParse('${_figure['id']}'.substring(1)) : null;
  String get _standing => jsonEncode([
    for (final key in ['state', 'since', 'doing', 'waiting']) _figure[key],
  ]);

  @override
  void initState() {
    super.initState();
    _stood = _standing;
  }

  @override
  void didUpdateWidget(FigureCard old) {
    super.didUpdateWidget(old);
    // Whoever stands otherwise than before has another answer. What stood here stays until it is there.
    if (_stood == _standing) return;
    _stood = _standing;
    WidgetsBinding.instance.addPostFrameCallback((_) => _asked.currentState?.refresh().ignore());
  }

  Future<Json> _ask() async {
    final told = await widget.session.repository.figure('${_figure['id']}');
    if (mounted) setState(() => _told = told);
    return told;
  }

  Future<void> _changed() async {
    await Future.wait([widget.session.watch.again(), ?_asked.currentState?.refresh()]);
  }

  bool _may(String act) => listOf(_figure['may']).contains(act);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final figure = widget.session.figure;
    if (figure == null) return const SizedBox.shrink();
    final who = Somebody.from(figure)!;
    final doing = mapOrNull(figure['doing']);
    final (done, known) = (doing?['steps_done'] as num?, doing?['steps_known'] as num?);
    final hands = handsOf(figure);

    return ChosenCard(
      title: who.being(strings),
      onClose: widget.session.close,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 14,
          children: [
            WhoFace(who, size: 68),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 3,
                children: [
                  if (widget.opens(figure['to'] as String?) case final open?)
                    LinkText(isolated(who.name(strings)), onTap: open)
                  else
                    ProseText(isolated(who.name(strings)), style: theme.titleMedium),
                  if ([?who.title(strings), ?who.department(strings)] case final about
                      when about.isNotEmpty)
                    QuietWords(together(strings, [for (final one in about) isolated(one)])),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 7,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(top: 1),
                        child: SignMark(signOf(figure), size: 19),
                      ),
                      Expanded(
                        child: ProseText(
                          saidIn(strings, figure['said']) ?? '',
                          style: theme.titleSmall,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
        if (saidIn(strings, figure['why']) case final why?) ProseText(why, style: theme.bodyMedium),
        if (figure['since'] != null || figure['last_heard'] != null)
          SinceWhen(
            since: figure['since'],
            sinceThere: figure['since_there'],
            heard: figure['last_heard'],
            heardThere: figure['last_heard_there'],
            isStale: widget.session.watch.isOld,
          ),
        if (saidIn(strings, figure['elsewhere']) case final elsewhere?) QuietWords(elsewhere),
        if (doing != null)
          _part(
            context,
            officeSay(strings, figure['is_at_work'] == true ? 'panel.task' : 'panel.taskOf'),
            [
              LinkText(isolated('${doing['title']}'), onTap: widget.opens(doing['to'] as String?)),
              if (done != null && known != null && known > 0)
                ExcludeSemantics(
                  child: ProgressBar(percent: done / known * 100, height: 7, showsTheWhole: true),
                ),
              QuietWords(
                saidIn(strings, doing['steps_said']) ?? strings('workforce.parts.steps.unknown'),
              ),
              if (saidIn(strings, doing['step']) case final step?)
                ProseText(
                  '${officeSay(strings, 'panel.now')} ${isolated(step)}',
                  style: theme.bodyMedium,
                ),
            ],
          )
        else if (hands == Hands.nothing)
          QuietWords(officeSay(strings, 'panel.nothing'))
        else if (hands == Hands.waiting)
          QuietWords(doingOf(strings, figure)!),
        ..._acts(context, who.name(strings), doing),
        AsyncSection<Json>(
          key: _asked,
          rows: 3,
          load: _ask,
          builder: (context, told) => _rest(context, told),
        ),
      ],
    );
  }

  static Widget _part(BuildContext context, String title, List<Widget> children) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 5,
    children: [
      Semantics(header: true, child: Text(title, style: Theme.of(context).textTheme.titleSmall)),
      ...children,
    ],
  );

  List<Widget> _acts(BuildContext context, String name, Json? doing) {
    final strings = Strings.of(context);
    final deployment = _deployment;
    final work = mapOrNull(_told?['work']);
    // What did not succeed or is done cannot be paused any more.
    final isOver = const {'failed', 'done'}.contains(_figure['state']);
    final talk = _may('talk') && deployment != null
        ? widget.opens('/workforce/employees/$deployment?part=talk')
        : null;
    Widget act(String key, VoidCallback onTap, {bool isFirst = false}) {
      final words = Text(officeSay(strings, 'panel.$key'));

      return isFirst
          ? FilledButton(onPressed: onTap, child: words)
          : OutlinedButton(onPressed: onTap, child: words);
    }

    final all = [
      if (talk != null) act('talk', talk, isFirst: true),
      if (_may('give_work'))
        act('give', () async {
          await giveWork(
            context,
            auth: widget.auth,
            filters: widget.filters,
            to: '${_figure['id']}',
          );
          if (mounted) await _changed();
        }),
      if (_may('pause') && deployment != null)
        act('pause', () => _toRest(scope: 'employee', target: deployment, name: name)),
      if (_may('pause') && doing != null && !isOver)
        act(
          'pauseWork',
          () => _toRest(scope: 'run', target: idOf(doing['order']), name: '${doing['title']}'),
        ),
      // Only the work the server spoke of is called off, and only where it says that this may be done.
      if (doing != null &&
          work?['order'] == doing['order'] &&
          listOf(work?['may']).contains('cancel'))
        act('stop', () => _callOff(doing, work!, name)),
    ];

    return [if (all.isNotEmpty) Wrap(spacing: 8, runSpacing: 8, children: all)];
  }

  Future<void> _toRest({required String scope, required int target, required String name}) async {
    await putToRest(
      context,
      widget.subject.desk,
      scope: scope,
      kind: 'pause',
      target: target,
      name: name,
    );
    if (mounted) await _changed();
  }

  Future<void> _callOff(Json doing, Json work, String name) async {
    final strings = Strings.of(context);
    final order = idOf(doing['order']);
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: strings('workforce.parts.stop.stopTitle.work', {
          'name': isolated('${doing['title']}'),
        }),
        body: strings('workforce.parts.stop.stopBody.work'),
        action: officeSay(strings, 'panel.stop'),
        danger: true,
        asks: (_) => [reasonAsk(strings)],
        send: (answers) async {
          final now = mapOrNull(_told?['work']);
          try {
            await widget.session.repository.callOff(
              order,
              idOf((now?['order'] == order ? now : work)!['seen']),
              reasonIn(answers) ?? '',
            );
          } on ApiException catch (cause) {
            // It has moved on: the sheet says so, and the next try is made upon what holds now.
            if (cause.status == 409 && mounted) await _changed();
            rethrow;
          }
          return true;
        },
      ),
    );
    if (done != null && mounted) await _changed();
  }

  Widget _rest(BuildContext context, Json told) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final doing = mapOrNull(_figure['doing'])?['order'];
    final steps = rowsOf(told['steps']);
    final gathering = mapOrNull(told['gathering']);
    final cost = mapOrNull(told['cost']);
    final spent = [
      for (final key in const ['actual', 'estimated'])
        for (final one in rowsOf(cost?[key])) (key, one),
    ];
    final over = [
      for (final key in const ['manager', 'reviewer', 'answers_for_it'])
        if (told[key] != null) (key, told[key]),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        for (final one in rowsOf(told['approvals']))
          if (widget.opens(one['to'] as String?) case final open?)
            LinkText(officeSay(strings, 'panel.decide'), onTap: open),
        for (final one in rowsOf(told['reviews']))
          if (widget.opens(one['to'] as String?) case final open?)
            LinkText(
              officeSay(strings, switch (one) {
                {'is_yours': true} => 'panel.reviewYours',
                {'what': 'gives'} => 'panel.reviewGives',
                _ => 'panel.reviewGets',
              }),
              onTap: open,
            ),
        if (gathering != null)
          _part(context, officeSay(strings, 'panel.meeting'), [
            LinkText(
              isolated(
                (gathering['subject'] as String?) ?? officeSay(strings, 'panel.meetingClosed'),
              ),
              onTap: widget.opens(gathering['to'] as String?),
            ),
          ]),
        if (steps.isNotEmpty)
          Folded(
            title: strings.plural('workforce.office.panel.steps', steps.length, {
              'n': steps.length,
            }),
            bare: true,
            children: [for (final one in steps) _Step(one)],
          ),
        for (final (key, list) in [
          ('next', rowsOf(told['doing']).where((one) => one['id'] != doing)),
          ('heldUp', rowsOf(told['held_up']).where((one) => one['id'] != doing)),
          ('done', rowsOf(told['done'])),
        ])
          if (list.isNotEmpty)
            _part(context, officeSay(strings, 'panel.$key'), [
              FirstFew(
                count: list.length,
                most: 3,
                builder: (context, shown, more) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in list.take(shown)) ...[
                      LinkText(
                        isolated('${one['title']}'),
                        onTap: widget.opens(one['to'] as String?),
                      ),
                      QuietWords(
                        together(strings, [
                          saidIn(strings, one['stage_said']) ?? '',
                          if (one['at'] != null) momentOf(context, one['at']),
                        ]),
                      ),
                    ],
                    ...more,
                  ],
                ),
              ),
            ]),
        if (rowsOf(told['timeline']) case final events when events.isNotEmpty)
          _part(context, officeSay(strings, 'panel.timeline'), [
            FirstFew(
              count: events.length,
              most: 5,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 7,
                children: [
                  for (final one in events.take(shown))
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        ProseText(saidIn(strings, one['said']) ?? '', style: theme.bodyMedium),
                        QuietWords(momentOf(context, one['at'], one['there'])),
                      ],
                    ),
                  ...more,
                ],
              ),
            ),
          ]),
        if (over.isNotEmpty || told['level'] != null)
          _part(context, officeSay(strings, 'panel.over'), [
            for (final (key, who) in over) ...[
              QuietWords(officeSay(strings, 'panel.$key')),
              WhoLine(who, size: 32),
            ],
            if (told['level'] != null) QuietWords(levelTold(strings, told['level'])),
          ]),
        if (cost != null)
          _part(context, officeSay(strings, 'panel.cost'), [
            for (final (key, one) in spent)
              Wrap(
                spacing: 6,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  MoneyText(one['amount'], currency: one['currency'] as String?),
                  QuietWords(officeSay(strings, 'panel.spent.$key')),
                ],
              ),
            if (spent.isEmpty) QuietWords(officeSay(strings, 'panel.spent.none')),
            if (cost['unknown'] case final num many when many > 0)
              QuietWords(
                strings.plural('workforce.office.panel.spent.unknown', many.toInt(), {'n': many}),
              )
            else if (cost['unknown'] == true)
              QuietWords(officeSay(strings, 'panel.spent.notAll')),
          ]),
      ],
    );
  }
}

class _Step extends StatelessWidget {
  const _Step(this.step);
  final Json step;

  static const _icons = <String, IconData>{
    'done': Icons.check_rounded,
    'kept': Icons.check_rounded,
    'running': Icons.play_arrow_rounded,
    'waiting': Icons.schedule_rounded,
    'skipped': Icons.remove_rounded,
    'asks': Icons.help_outline_rounded,
    'needs_approval': Icons.hourglass_empty_rounded,
    'refused': Icons.block_rounded,
    'failed': Icons.error_outline_rounded,
    'stopped': Icons.stop_rounded,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = mapOrNull(step['state_text']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 10,
        children: [
          UprightIcon(_icons[step['state']] ?? Icons.question_mark_rounded, size: 18),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(isolated(inLanguage(strings, step['title'], step['title_ar']) ?? '')),
                QuietWords(inLanguage(strings, state?['text'], state?['text_ar']) ?? ''),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
