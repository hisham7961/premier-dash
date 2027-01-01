/// One matter with everybody who saw it: what each of them says and from when, why it stands where it does, and what
/// may be done with it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show daysBetween, howFar;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/choice_menu.dart' show legalEntityName;
import '../../../widgets/figure_text.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/company_words.dart' show dayIn, todayHere;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../legal/area_pieces.dart' show SmallWords;
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/said.dart';
import '../../strategy/parts/score.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show saidIn;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show ViewFigure;

News _newsOf(Object? severity) => switch (severity) {
  'critical' => News.critical,
  'high' => News.watch,
  _ => News.calm,
};

class AlertScreen extends StatefulWidget {
  const AlertScreen(this.alert, {super.key, required this.auth, required this.filters});

  /// Its key as an address has it.
  final String alert;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<AlertScreen> createState() => _AlertScreenState();
}

class _AlertScreenState extends State<AlertScreen> {
  /// Whose it is, as it was read last. Under another company the server has nothing by this name, and that it no longer
  /// wants a hand would then be said of a matter that still does.
  Json? _whose;

  String get alert => widget.alert;
  AuthController get auth => widget.auth;
  FiltersController get filters => widget.filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.alert',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final repository = TowerRepository(subject.desk);

      return [
        AsyncSection<Json?>(
          key: ValueKey('${subject.desk}$alert'),
          rows: 6,
          panel: true,
          // Closed, or never this reader's: the server does not say which, and asking again changes neither.
          load: () async {
            try {
              final told = await repository.alert(alert);
              _whose = subject.companies.single;

              return told;
            } on ApiException catch (cause) {
              if (cause.status == 404) return null;
              rethrow;
            }
          },
          builder: (context, told) => told == null
              ? _Gone(
                  legalLink(
                    context,
                    '/enterprise?view=tower.alerts&entity=${subject.companies.single['id']}',
                    auth: auth,
                    filters: filters,
                  ),
                  of: _whose?['id'] == subject.companies.single['id'] ? null : _whose,
                )
              : _Matter(
                  told,
                  act: (act, [said = const {}]) => repository.act(alert, act, said),
                  opens: (link) => legalLink(context, link, auth: auth, filters: filters),
                ),
        ),
      ];
    },
  );
}

/// Nothing is left to stand here, and the way to what still wants a hand.
class _Gone extends StatelessWidget {
  const _Gone(this.way, {this.of});

  final VoidCallback? way;

  /// The company that has it, where another one is in view.
  final Json? of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      child: Blank(
        title: of == null
            ? strings('enterprise.tower.gone')
            : strings('enterprise.ground.phone.ofAnother', {
                'company': isolated(legalEntityName(strings, of!)),
              }),
        body: of == null ? null : strings('enterprise.ground.phone.ofAnotherSays'),
        sign: of == null ? Signs.checkCircle : Signs.building,
        act: way == null
            ? null
            : Act(strings('enterprise.tower.toAll'), kind: ActKind.main, onPressed: way),
      ),
    );
  }
}

/// The matter and how long it has stood, on black; who has it and what may be done, gripping into it on lime; then who
/// saw it and why it stands where it does.
class _Matter extends StatelessWidget {
  const _Matter(this.one, {required this.act, required this.opens});

  final Json one;
  final Future<void> Function(String act, [Json said]) act;
  final VoidCallback? Function(String? link) opens;

  /// How many of those who saw it stand in sight.
  static const _inSight = 4;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(
            above: (grip) => _lead(context, grip),
            below: (grip) => _hand(context, grip),
            beneath: [_seen(context), _why(context, strings)],
          )
        else ...[
          _lead(context, null),
          _hand(context, null),
          Sides([_seen(context), Aside(_why(context, strings))]),
        ],
      ],
    );
  }

  String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
      strings('enterprise.tower.$key', args);

  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => _t(strings, key);
    final today = todayHere();
    final since = one['since'] as String?;
    final due = one['due'] as String?;
    final days = since == null ? null : math.max(0, daysBetween(since, today));
    final worth = one['worth'];
    final title = saidBy(strings, one['title']) ?? '';
    final isTaken = mapOf(one['may'])['take'] == true;
    final link = isTaken ? opens(one['link'] as String?) : null;
    final way = link == null ? null : WordLink.on(t('openThere'), onPressed: link);

    final sure = [if (saidBy(strings, one['sure']) case final said?) (t('sure'), said)];
    // Beside the corner that is taken out there is room for one thing: the way, or the last of what is known.
    final isAtFoot = grip != null && way == null;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                NewsMark(
                  saidBy(strings, one['severity_said']) ?? '',
                  news: _newsOf(one['severity']),
                ),
                NewsMark(_putOffUntil(strings) ?? saidBy(strings, one['state_said']) ?? ''),
              ],
            ),
            // Half a line is said large, a whole sentence is read.
            Text(
              isolateFiguresInProse(title),
              style: title.length > 48 ? context.type.titleMedium : FigureSize.head.words(context),
            ),
            if (saidBy(strings, one['says']) case final says?) SmallWords([says]),
            if (worth != null || days != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(
                    worth != null ? t('worth') : '${t('since')} ${dayIn(strings, since)}',
                    style: context.type.labelLarge,
                  ),
                  if (worth != null)
                    ViewFigure(Metric.from(worth), style: FigureSize.lead.style(context))
                  else if (days == 0)
                    Text(strings('legal.when.today'), style: FigureSize.lead.words(context))
                  else
                    ViewFigure(
                      Metric.from({
                        'state': 'ok',
                        'value': '$days',
                        'meta': const {'unit': 'days'},
                      }),
                      style: FigureSize.lead.words(context),
                    ),
                ],
              ),
            if (due != null)
              InHue(
                (hues) => daysBetween(today, due) < 0 ? hues.coral : hues.sky,
                child: DaysAround(
                  [
                    DayOf(
                      t('due'),
                      daysBetween(today, due),
                      says: howFar(strings, daysBetween(today, due)),
                      about: dayIn(strings, due),
                    ),
                  ],
                  says: '${t('due')} ${dayIn(strings, due)}',
                  today: strings('legal.when.today'),
                ),
              ),
            Pairs([
              if (worth != null && since != null) (t('since'), dayIn(strings, since)!),
              if (listOf(one['areas']) case final areas when areas.isNotEmpty)
                (
                  t('areas'),
                  [for (final area in areas) saidBy(strings, area) ?? '']
                      .join(strings.isArabic ? '، ' : ', '),
                ),
              if (!isAtFoot) ...sure,
            ]),
            if (grip != null)
              AboveGrip(grip, child: way ?? (isAtFoot ? Pairs(sure) : null))
            else if (way != null)
              Align(alignment: AlignmentDirectional.centerStart, child: way),
          ],
        ),
      ),
    );
  }

  /// Who has it, and what may be done: the act stands where it is seen what it changes. Where it cannot be taken here,
  /// the way to where it is kept is the act.
  Widget _hand(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _t(strings, key, args);
    final may = mapOf(one['may']);
    final kept = opens((one['link'] ?? may['closed_where']) as String?);
    final first = may['take'] == true
        ? _press(t, 'take')
        : kept == null
        ? null
        : PageAct.taking(t('openThere'), (_) async {
            kept();
            return null;
          });
    final others = [
      if (may['wake'] == true) _press(t, 'wake'),
      if (may['put_off'] == true) _putOff(strings, t),
      if (may['close'] == true) _close(context, strings, t),
    ];

    // Two share a line as long as their words have room in half of it.
    final isOneLine =
        first != null &&
        others.length == 1 &&
        MediaQuery.textScalerOf(context).scale(1) < 1.2 &&
        others.followedBy([first]).every((act) => act.label.length < 18);

    return Tile(
      rank: first == null && others.isEmpty ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('who'))),
            if (one['who'] case final who?)
              NameText('$who', style: FigureSize.high.words(context))
            else
              Text(t('nobody'), style: FigureSize.high.words(context)),
            if (may['closed_where'] != null) SmallWords([t('endsElsewhere')]),
            if (isOneLine)
              ActBar(isEven: true, first: first, others: others)
            else ...[
              if (first != null) ActBar(first: first),
              if (others.isNotEmpty) ActBar(isEven: others.length < 3, others: others),
            ],
          ],
        ),
      ),
    );
  }

  /// Until when it lies, where it is put off and everybody who told it says the same day.
  String? _putOffUntil(Strings strings) {
    if (one['state'] != 'put_off') return null;
    final days = {for (final its in rowsOf(one['told'])) its['until'] as String?};

    return days.length == 1 && days.single != null ? _until(strings, days.single) : null;
  }

  String _until(Strings strings, Object? day) =>
      '${_t(strings, 'putOffUntil')} ${dayIn(strings, '$day')}';

  /// All of them tell the same matter, so each says only what it says otherwise: a graver or a lighter word, or more.
  Widget _seen(BuildContext context) {
    final strings = Strings.of(context);
    final told = rowsOf(one['told']);
    final known = [
      for (final said in [one['title'], one['says']]) ?saidBy(strings, said),
    ];

    Widget row(Json its) {
      final until = its['until'];
      final own = [
        for (final said in [its['title'], its['says']]) ?_besides(saidBy(strings, said), known),
        if (until != null && _putOffUntil(strings) == null) _until(strings, until),
      ];
      final open = opens(its['link'] as String?);
      final read = its['as_of'];

      return EntryRow(
        name: saidBy(strings, its['from']) ?? '',
        about: own.isEmpty ? null : own.join('\n'),
        state: its['severity'] == one['severity']
            ? null
            : NewsMark(saidBy(strings, its['severity_said']) ?? '', news: _newsOf(its['severity'])),
        figureText: read == null ? null : formatsOf(context).momentInList('$read'),
        goesOn: open != null,
        onTap: open,
      );
    }

    return RowPanel(
      title: _t(strings, 'seenBy'),
      about: told.length > 1 ? _t(strings, 'seenBySays') : null,
      children: [
        for (final its in told.take(_inSight)) row(its),
        if (told.length > _inSight)
          FoldRow(
            name: strings('enterprise.center.catalogue.showAll'),
            figureText: isolated('+${formatsOf(context).count(told.length - _inSight)}'),
            within: (_) => Column(children: [for (final its in told.skip(_inSight)) row(its)]),
          ),
      ],
    );
  }

  /// [said] without what is known already: nothing, where it says the same, and what stands before it, where it only
  /// goes before the same words.
  static String? _besides(String? said, List<String> known) {
    if (said == null || known.contains(said)) return null;
    for (final one in known) {
      if (said.endsWith(': $one')) return said.substring(0, said.length - one.length - 2);
    }

    return said;
  }

  Widget _why(BuildContext context, Strings strings) {
    final rank = mapOf(one['rank']);
    final names = mapOf(rank['names']);
    final weights = opens('/enterprise/tower/weights?entity=${mapOf(one['company'])['id']}');
    final version = _t(strings, 'version', {'version': rank['version']});

    return ScoreCard(
      title: _t(strings, 'whyHere'),
      score: mapOf(rank['score']),
      partName: (key) => saidBy(strings, names[key]) ?? key,
      about: [
        if (rank['first'] == true) SmallWords([_t(strings, 'alwaysFirst')]),
        SaidLines(rank['why']),
      ],
      foot: [
        if (weights == null)
          SmallWords([version])
        else
          EntryRow(
            name: _t(strings, 'pages.weights'),
            figureText: version,
            goesOn: true,
            onTap: weights,
          ),
      ],
    );
  }

  PageAct _press(String Function(String, [Map<String, Object?>?]) t, String which) =>
      pressAct(t(which), send: () => act(which), done: t('done.$which'));

  PageAct _putOff(Strings strings, String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('putOff'),
    record: saidBy(strings, one['title']),
    body: t(one['severity'] == 'critical' ? 'putOffStays' : 'putOffMeans'),
    about: one['key'],
    asks: () async =>
        (_) => [
          FormAsk.day(
            'until',
            t('until'),
            hint: t('untilHint', {'day': dayIn(strings, one['last_day'])}),
            required: true,
            to: DateTime.tryParse('${one['last_day']}'),
          ),
          noteAsk('why', t('why')),
        ],
    send: (answers) => act('put-off', saidIn(answers)),
    done: t('done.putOff'),
  );

  /// Closed it is gone from the list, and there is nothing left to stand here.
  PageAct _close(
    BuildContext context,
    Strings strings,
    String Function(String, [Map<String, Object?>?]) t,
  ) => askAct(
    t('close'),
    record: saidBy(strings, one['title']),
    body: t('closeMeans'),
    about: one['key'],
    asks: () async =>
        (_) => [
          FormAsk.choice('verdict', t('verdict'), [
            for (final its in rowsOf(one['verdicts']))
              ('${its['key']}', saidBy(strings, its['said']) ?? '', null),
          ], required: true),
          noteAsk('why', t('why')),
        ],
    send: (answers) => act('close', saidIn(answers)),
    done: t('done.close'),
    after: () => Navigator.of(context).maybePop(),
  );
}
