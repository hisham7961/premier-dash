/// What one source can tell, each kind with how far it came as a line of days, and what can be asked of it now; its
/// readings, and the rows that were not taken in.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import 'account_acts.dart' show giveSource, takeSourceBack;
import 'connect_parts.dart';

/// What one source can tell. All kinds stand on the same days, so that one that is behind or begins later is seen before it
/// is read. What they agree on is said once over them, and a kind says only what is not true of its neighbours.
class StreamsOf extends StatelessWidget {
  const StreamsOf(
    this.source, {
    super.key,
    required this.of,
    this.isOnTheWay = false,
    this.isAlone = false,
    this.companies,
    this.isOfOne = false,
    this.now,
    this.grip,
    this.saidAbove,
  });

  /// Why it is as it is, where the page has said it in the same window and it is the only source there.
  final String? saidAbove;

  /// What the server told of its kinds, where the page has read it and says over them until when all of it is complete and
  /// why it is not read. The kinds then stand in the piece of the page, with no ground of their own.
  final Json? now;

  /// What grips into that piece.
  final Cuts? grip;

  /// The page has named the one company all of its sources belong to.
  final bool isOfOne;

  final Json source;
  final ConnectRepository of;

  /// Its account is not switched on yet, which is the next step and nothing that hinders this one.
  final bool isOnTheWay;

  /// The page is of this source alone and has said its name.
  final bool isAlone;

  /// Those it can be given to, where whose it is can be changed here.
  final List<Json>? companies;

  @override
  Widget build(BuildContext context) => now != null
      ? _told(context, now!)
      : AsyncSection<Json>(
          key: ValueKey('streams${source['id']}'),
          called: isolated('${source['name']}'),
          rows: 4,
          load: () => of.streams(source['id']),
          builder: _told,
        );

  Widget _told(BuildContext context, Json now) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'reading.$key', args);
    final stands = mapOrNull(now['why_not']);
    final all = rowsOf(now['data']);
    final read = [
      for (final one in all)
        if (codeOf(mapOf(one['coverage'])['state']) != 'not_read') one,
    ];
    // Said once over all that are read, where all of them say it.
    String? alike(String? Function(Json one) of) {
      final said = read.map(of).toSet();
      return read.length > 1 && said.length == 1 ? said.single : null;
    }

    // Of one kind alone the page over it has said the moment already.
    final isSaid = this.now != null && read.length == 1;
    final shared = (
      why: alike((one) => _why(strings, one, stands)),
      rhythm: alike((one) => _rhythm(strings, one)),
      upTo: isSaid
          ? _upTo(strings, formats, read.single)
          : alike((one) => _upTo(strings, formats, one)),
      state:
          read.length > 1 &&
              {for (final one in all) codeOf(mapOf(one['coverage'])['state'])}.length == 1
          ? codeOf(mapOf(read.first['coverage'])['state'])
          : null,
    );
    final over = DaysLine.spanOf([for (final one in read) mapOf(one['coverage'])]);
    final whose = [
      if (companies case final companies?) ...[
        if (listOf(source['may']).contains('give')) giveSource(strings, of, source, companies),
        if (listOf(source['may']).contains('take_back')) takeSourceBack(strings, of, source),
      ],
    ];
    final kind = isAlone
        ? null
        : formats.facts([
            wordOf(strings, source, 'kind_label'),
            if (source['company'] != null && !isOfOne)
              isolated(namedOf(strings, source['company'])),
            '${source['currency'] ?? ''}',
            if (companies != null) '${source['zone'] ?? ''}',
          ]);
    final said = [
      if (source['held_back_at'] != null && companies != null)
        '${centerSay(strings, 'account.heldBack')}. ${wordOf(strings, source, 'held_back_why') ?? ''}',
      if (stands != null && !isOnTheWay) '${t('whyNot')}: ${told(strings, stands)}',
      ?shared.upTo,
      if (shared.rhythm != null) t('allRead', {'every': shared.rhythm}),
      if (shared.why != saidAbove) ?shared.why,
    ];

    if (this.now != null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (shared.state != null && shared.state != 'whole')
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: coverageMark(strings, mapOf(read.first['coverage'])['state']),
            ),
          if (shared.why case final why?) ProseText(why, style: context.type.bodySmall),
          if (all.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in all) _stream(context, one, stands, over, shared)],
            ),
          if (over != null) _ends(context, over, read),
          AboveGrip(
            grip,
            child: Text(
              all.isEmpty
                  ? centerSay(strings, 'phone.nothingAsked')
                  : shared.rhythm == null
                  ? ''
                  : t('allRead', {'every': shared.rhythm}),
              style: context.type.bodySmall,
            ),
          ),
        ],
      );
    }

    return RowPanel(
      title: isAlone ? centerSay(strings, 'account.parts.reading') : isolated('${source['name']}'),
      about: kind,
      foot: over == null && whose.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (over != null) _ends(context, over, read),
                if (whose.isNotEmpty) Ways(whose),
              ],
            ),
      children: [
        // What all of them say, once.
        if (said.isNotEmpty || shared.state != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                if (shared.state != null)
                  coverageMark(strings, mapOf(read.first['coverage'])['state']),
                for (final one in said) ProseText(one, style: context.type.bodySmall),
              ],
            ),
          ),
        for (final one in all) _stream(context, one, stands, over, shared),
        if (all.isEmpty) Blank(title: centerSay(strings, 'phone.nothingAsked'), room: Room.row),
      ],
    );
  }

  /// The first of all the days, and the last: that of the answer where one of them is behind it.
  Widget _ends(BuildContext context, (int, int) over, List<Json> read) {
    final formats = formatsOf(context);
    final days = [
      for (final one in read)
        if (mapOf(one['coverage']) case final its when its['from'] != null && its['to'] != null)
          ('${its['first_day'] ?? its['from']}', '${its['last_day'] ?? its['to']}'),
    ];
    final last = days
        .map((one) => one.$2)
        .reduce((one, other) => one.compareTo(other) > 0 ? one : other);
    final reached = DateTime.tryParse(last)?.millisecondsSinceEpoch ?? over.$2;
    final isBehind = over.$2 - reached > const Duration(days: 2).inMilliseconds;
    final style = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final way = Directionality.of(context);

    return Row(
      textDirection: TextDirection.ltr,
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      spacing: Space.four,
      children: [
        for (final day in [
          formats.date(
            days
                .map((one) => one.$1)
                .reduce((one, other) => one.compareTo(other) < 0 ? one : other),
          ),
          isBehind ? centerSay(Strings.of(context), 'phone.today') : formats.date(last),
        ])
          Flexible(
            child: Text(isolated(day), style: style, textDirection: way),
          ),
      ],
    );
  }

  static String? _why(Strings strings, Json one, Json? stands) {
    final why = mapOf(one['coverage'])['why'];
    return why == null || codeOf(why) == codeOf(stands) ? null : told(strings, why);
  }

  static String? _rhythm(Strings strings, Json one) =>
      switch (one['every_minutes'] ?? mapOf(one['offers'])['usual_minutes']) {
        final every? when one['is_on'] == true => rhythmOf(strings, idOf(every)),
        _ => null,
      };

  static String? _upTo(Strings strings, Formats formats, Json one) {
    final coverage = mapOf(one['coverage']);
    if (coverage['to'] == null) return null;

    return centerSay(strings, 'reading.lag', {
      'at': coverage['to_there'] == null
          ? isolated(formats.dateTime('${coverage['to']}'))
          : isolated(formats.dateTimeThere('${coverage['to_there']}')),
    });
  }

  Widget _stream(
    BuildContext context,
    Json one,
    Json? stands,
    (int, int)? over,
    ({String? why, String? rhythm, String? upTo, String? state}) shared,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'reading.$key', args);
    final coverage = mapOf(one['coverage']);
    final holes = rowsOf(coverage['holes']);
    final aside = coverage['kept_aside'] == null ? 0 : idOf(coverage['kept_aside']);
    final (first, others) = _acts(strings, one, coverage, mapOf(one['offers']), holes);
    final hasDays = coverage['from'] != null && coverage['to'] != null;
    final missing = holes.isEmpty
        ? null
        : '${t('missing')}: ${formats.list([for (final hole in holes.take(3)) gapOf(strings, formats, hole)])}';
    final facts = <(String, String)>[
      if (hasDays && over != null) ...[
        (t('from'), isolated(formats.date('${coverage['first_day'] ?? coverage['from']}'))),
        (t('to'), isolated(formats.date('${coverage['last_day'] ?? coverage['to']}'))),
      ],
      if (shared.rhythm == null)
        if (_rhythm(strings, one) case final every?) (t('every'), every),
    ];
    final more = [
      if (one['is_on'] == true && one['next_at'] != null && stands == null)
        t('nextAt', {'at': isolated(formats.dateTime('${one['next_at']}'))}),
    ];
    final name = told(strings, one['dataset']);
    final state = shared.state == null ? coverageMark(strings, coverage['state']) : null;
    final about = [
      if (shared.upTo == null) ?_upTo(strings, formats, one),
      if (shared.why == null) ?_why(strings, one, stands),
      if (coverage['to'] != null && coverage['from'] == null) t('fromTheStart'),
      if (aside > 0) strings.plural('enterprise.center.reading.aside', aside),
    ];
    final beneath = !hasDays && missing == null && first == null
        ? null
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (hasDays) DaysLine(coverage, over: over),
              if (missing != null) ProseText(missing, style: context.type.bodySmall),
              if (first != null) ActBar(others: [first]),
            ],
          );
    if (facts.isEmpty && more.isEmpty && others.isEmpty) {
      return EntryRow(
        name: name,
        about: about.isEmpty ? null : about.join('\n'),
        state: state,
        beneath: beneath,
      );
    }

    return FoldRow(
      name: name,
      about: about.isEmpty ? null : about.join('\n'),
      state: state,
      beneath: beneath,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (facts.isNotEmpty) Pairs(facts),
          for (final one in more) ProseText(one, style: context.type.bodySmall),
          if (others.isNotEmpty) Ways(others),
        ],
      ),
    );
  }

  /// What leads on stands on the row itself, and the others where the row opens.
  (PageAct?, List<PageAct>) _acts(
    Strings strings,
    Json one,
    Json coverage,
    Json offers,
    List<Json> holes,
  ) {
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'reading.$key', args);
    final may = listOf(one['may']);
    final what = {'what': told(strings, one['dataset'])};
    final id = source['id'];
    final about = '$id${codeOf(one['dataset'])}';
    List<FormAsk> span({bool required = true}) => [
      FormAsk.day('from', t('first'), required: required),
      FormAsk.day('to', t('last'), required: required),
    ];
    Json spanIn(Json answers) => {
      for (final key in const ['from', 'to'])
        if ('${answers[key] ?? ''}'.isNotEmpty) key: answers[key],
    };
    PageAct days(String label, {Json held = const {}}) => askAct(
      label,
      title: t('daysTitle', what),
      action: label,
      about: about,
      held: held,
      asks: () async =>
          (_) => span(),
      send: (answers) => of.ask(id, one, {'mode': 'backfill', ...spanIn(answers)}),
      done: t('asked'),
    );
    final isNew = codeOf(coverage['state']) == 'not_read';

    final fill = may.contains('read_days') && holes.isNotEmpty
        // The first gap is offered as it stands, so that what is missing is one press away.
        ? days(t('fill'), held: {'from': holes.first['first_day'], 'to': holes.first['last_day']})
        : null;
    // What its connector does not tell any more has no rhythm to choose. It can be turned off, and that is all.
    final off = may.contains('choose') && offers.isEmpty
        ? sureAct(
            t('turnOff'),
            title: t('chooseTitle', what),
            body: t('turnOffSays'),
            about: about,
            send: () => of.choose(id, one, isOn: false),
            done: t('turnedOff'),
          )
        : null;
    final choose = may.contains('choose') && off == null
        ? askAct(
            t(isNew ? 'choose' : 'change'),
            title: t('chooseTitle', what),
            action: centerSay(strings, 'steps.save'),
            about: about,
            held: {
              'is_on': isNew || one['is_on'] == true ? 'yes' : 'no',
              'every_minutes': '${one['every_minutes'] ?? offers['usual_minutes']}',
              'from_day': one['from_day'],
            },
            asks: () async =>
                (answers) => [
                  FormAsk.choice('is_on', t('isOn'), [
                    ('yes', centerSay(strings, 'yes'), null),
                    ('no', centerSay(strings, 'no'), null),
                  ], required: true),
                  if (answers['is_on'] == 'yes') ...[
                    FormAsk.choice('every_minutes', t('rhythm'), [
                      for (final minutes in rhythmsOf(offers, one['every_minutes'] as int?))
                        ('$minutes', rhythmOf(strings, minutes), null),
                    ], required: true),
                    if (offers['is_by_days'] == true)
                      FormAsk.day('from_day', t('fromDay'), hint: t('fromHint.all')),
                  ],
                ],
            send: (answers) => of.choose(
              id,
              one,
              isOn: answers['is_on'] == 'yes',
              every: int.tryParse('${answers['every_minutes']}'),
              from: '${answers['from_day'] ?? ''}'.isEmpty ? null : '${answers['from_day']}',
            ),
            done: t('chosen'),
          )
        : null;

    return (
      fill ?? (isNew ? choose : null),
      [
        if (may.contains('read_now'))
          sureAct(
            t('now'),
            body: told(strings, one['dataset']),
            about: about,
            send: () => of.ask(id, one, {'mode': 'incremental'}),
            done: t('asked'),
          ),
        if (!isNew) ?choose,
        ?off,
        if (may.contains('read_days')) days(t('days')),
        if (may.contains('compare'))
          askAct(
            t('compare'),
            title: t('compareTitle', what),
            body: t('compareSays'),
            about: about,
            asks: () async =>
                (_) => [
                  if (offers['is_by_days'] == true) ...span(required: false),
                  FormAsk.yes('is_believed', t('believed')),
                ],
            send: (answers) => of.ask(id, one, {
              'mode': 'reconcile',
              ...spanIn(answers),
              'is_believed': answers['is_believed'] == true,
            }),
            done: t('asked'),
          ),
        if (may.contains('read_again'))
          askAct(
            t('again'),
            title: t('againTitle', what),
            body: t('againSays'),
            about: about,
            asks: () async =>
                (_) => span(required: false),
            send: (answers) => of.readAgain(id, one, spanIn(answers)),
            done: t('asked'),
          ),
      ],
    );
  }
}

/// The readings of an account or of one source, the latest first: what was read and how, what came, and why one did not
/// end. With [whose] the last of them leads.
class RunsOf extends StatelessWidget {
  const RunsOf(this.about, {super.key, required this.of, this.whose, this.isPart = false});

  /// The switch of the page over them has their name.
  final bool isPart;

  /// `{account}` or `{source}`, by its number.
  final Map<String, String> about;
  final ConnectRepository of;

  /// Whose readings they are, where the page is of them alone.
  final String? whose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'runs.$key', args);

    return CenterList(
      // The page has its name already.
      title: whose == null && !isPart ? centerSay(strings, 'account.parts.runs') : '',
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['queued', 'running', 'whole', 'partial', 'stopped', 'failed'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) => of.runs({...about, ...narrowed}, page),
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
      leads: whose == null && !isPart
          ? null
          : (context, rows, its) {
              final list = RowPanel(
                children: [_line(its.line), for (final run in rows) _run(context, run)],
              );

              return rows.isEmpty || whose == null
                  ? list
                  : Sides.led([_LastReadings(rows, whose: whose!), list]);
            },
      row: (run) => _run(context, run),
    );
  }

  Widget _run(BuildContext context, Json run) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'runs.$key', args);
    final came = mapOf(run['rows']);
    int n(String key) => idOf(came[key]);
    final how = formats.facts([
      told(strings, run['mode']),
      if (run['from'] != null) isolated(formats.dayInList('${run['from']}')),
      if (run['to'] != null) isolated(formats.dayInList('${run['to']}')),
    ]);
    // What came of it stands behind how it was read, and both are one line.
    final what = codeOf(run['state']) == 'queued'
        ? null
        : formats.facts([
            n('seen') == 0
                ? amidLine(t('nothingNew'))
                : amidLine(
                    t('rows', {
                      'seen': formats.count(n('seen')),
                      'fresh': formats.count(n('fresh')),
                      'changed': formats.count(n('changed')),
                    }),
                  ),
            if (n('refused') > 0) strings.plural('enterprise.center.runs.refused', n('refused')),
            if (n('gone') > 0) strings.plural('enterprise.center.runs.gone', n('gone')),
          ]);
    final acts = [
      if (listOf(run['may']).contains('stop'))
        sureAct(
          t('stop'),
          title: t('stopTitle'),
          body: t('stopSays'),
          about: run['id'],
          send: () => of.stopRun(run),
          done: t('stopped'),
        ),
      if (listOf(run['may']).contains('go_on'))
        sureAct(t('goOn'), about: run['id'], send: () => of.goOnRun(run), done: t('wentOn')),
    ];

    final when = isolated(
      formats.momentInList('${run['ended_at'] ?? run['began_at'] ?? run['asked_at']}'),
    );
    // In large letters a moment beside the words leaves them half a line: it heads them instead, in every row alike.
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;

    return EntryRow(
      name: told(strings, run['dataset']),
      // One that came to its end is the usual one, and what came of it says so.
      state: codeOf(run['state']) == 'whole' ? null : runMark(strings, run['state']),
      figureText: isLarge ? null : when,
      about: [
        if (isLarge) when,
        what == null ? how : '$how: $what',
        if (run['why'] != null) told(strings, run['why']),
      ].join('\n'),
      beneath: acts.isEmpty ? null : Ways(acts),
    );
  }
}

/// The readings that are here as sockets on one cord, the newest at the right: one that came to its end is filled, one that
/// broke off is a ring in its colour.
class _LastReadings extends StatelessWidget {
  const _LastReadings(this.runs, {required this.whose});

  final List<Json> runs;
  final String whose;

  static const _most = 14;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final last = runs.first;
    String state(Json one) => told(strings, one['state']);
    final shown = runs.take(_most).toList().reversed.toList();

    return Tile(
      rank: Rank.lead,
      title: whose,
      about:
          '${told(strings, last['dataset'])}\n${isolated(formats.dateTime('${last['ended_at'] ?? last['began_at'] ?? last['asked_at']}'))}',
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Text(state(last), style: FigureSize.head.words(context)),
            if (last['why'] != null) ProseText(told(strings, last['why'])),
            Semantics(
              container: true,
              label:
                  '${centerSay(strings, 'phone.lastReadings')}: ${shown.map(state).join(strings.isArabic ? '، ' : ', ')}',
              child: ExcludeSemantics(
                child: Row(
                  textDirection: TextDirection.ltr,
                  children: [
                    for (final (at, one) in shown.indexed) ...[
                      if (at > 0)
                        Expanded(
                          child: SizedBox(
                            height: 2,
                            child: ColoredBox(color: context.shades.text3),
                          ),
                        ),
                      _socket(context, one, isLast: at == shown.length - 1),
                    ],
                  ],
                ),
              ),
            ),
            if (shown.length > 1)
              ProseText(centerSay(strings, 'phone.lastReadings'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  Widget _socket(BuildContext context, Json one, {required bool isLast}) {
    final hues = context.hues;
    final size = isLast ? Space.six : Space.four;
    final (ground, edge) = switch (codeOf(one['state'])) {
      'whole' => (hues.teal.hue, null),
      'failed' => (null, hues.coral.hue),
      'partial' || 'stopped' => (null, hues.amber.hue),
      _ => (null, null),
    };

    return SizedBox(
      width: size,
      height: size,
      child: DecoratedBox(decoration: bead(context, ground, edge: edge, width: 3)),
    );
  }
}

/// The rows that came and were not taken in: why, in words, and what can be done about each.
class RefusedOf extends StatelessWidget {
  const RefusedOf(
    this.about, {
    super.key,
    required this.of,
    this.isAlone = false,
    this.isPart = false,
  });

  /// The switch of the page over them has their name. What they are is still said with them.
  final bool isPart;

  /// The page is of them alone and has their name.
  final bool isAlone;

  final Map<String, String> about;
  final ConnectRepository of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'refused.$key', args);

    return CenterList(
      title: isAlone || isPart ? '' : centerSay(strings, 'account.parts.refused'),
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['open', 'played', 'given_up'])
            (state, t('states.$state'), null),
        ]),
      ],
      notes: (answer) => [if (!isAlone && rowsOf(answer['data']).isNotEmpty) t('subtitle')],
      ask: (narrowed, page) => of.refused({...about, ...narrowed}, page),
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
      leads: !isPart
          ? null
          : (context, rows, its) =>
                RowPanel(children: [_line(its.line), for (final row in rows) _row(context, row)]),
      row: (row) => _row(context, row),
    );
  }

  Widget _row(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'refused.$key', args);
    final acts = [
      if (listOf(row['may']).contains('play'))
        sureAct(t('play'), about: row['id'], send: () => of.play(row), done: t('played')),
      if (listOf(row['may']).contains('give_up'))
        askAct(
          t('leave'),
          title: t('leaveTitle', {
            'row': row['key'] == null ? t('noKey') : isolated('${row['key']}'),
          }),
          body: t('leaveSays'),
          asks: () async =>
              (_) => [whyAsk(strings)],
          send: (answers) => of.leaveOut(row, '${answers['why']}'.trim()),
          done: t('left'),
        ),
    ];

    return EntryRow(
      name: row['key'] == null ? t('noKey') : isolated('${row['key']}'),
      figureText: strings.plural('enterprise.center.refused.timesN', idOf(row['times'])),
      about: [
        row['field'] == null
            ? told(strings, row['why'])
            : '${inLanguage(strings, mapOf(row['field_label'])['en'], mapOf(row['field_label'])['ar']) ?? isolated('${row['field']}')}: ${told(strings, row['why'])}',
        formats.facts([
          told(strings, row['dataset']),
          t('last', {'at': isolated(formats.momentInList('${row['last_at']}'))}),
        ]),
      ].join('\n'),
      beneath: acts.isEmpty ? null : Ways(acts),
    );
  }
}

/// What a list is narrowed by, at the head of the piece that holds its rows.
Widget _line(Widget Function({int above}) of) => Padding(
  padding: const EdgeInsets.only(top: Space.three),
  child: of(above: 0),
);
