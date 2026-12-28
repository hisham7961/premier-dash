/// What one source can tell, each kind with how far it came as a line of days, and what can be asked of it now; its
/// readings, and the rows that were not taken in.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import 'connect_parts.dart';

class StreamsOf extends StatelessWidget {
  const StreamsOf(
    this.source, {
    super.key,
    required this.of,
    this.isOnTheWay = false,
    this.isAlone = false,
  });

  final Json source;
  final ConnectRepository of;

  /// Its account is not switched on yet, which is the next step and nothing that hinders this one.
  final bool isOnTheWay;

  /// The page is of this source alone and has said its name.
  final bool isAlone;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey('streams${source['id']}'),
    rows: 4,
    load: () => of.streams(source['id']),
    builder: (context, now) {
      final strings = Strings.of(context);
      final stands = mapOrNull(now['why_not']);

      return RowsCard(
        title: isAlone
            ? centerSay(strings, 'account.parts.reading')
            : isolated('${source['name']}'),
        note: isAlone
            ? null
            : formatsOf(context).facts([
                wordOf(strings, source, 'kind_label'),
                if (source['company'] != null) isolated(namedOf(strings, source['company'])),
                '${source['currency'] ?? ''}',
              ]),
        head: [
          if (stands != null && !isOnTheWay)
            ProseText('${centerSay(strings, 'reading.whyNot')}: ${told(strings, stands)}'),
        ],
        rows: [for (final one in rowsOf(now['data'])) _stream(context, one, stands)],
        empty: centerSay(strings, 'phone.nothingAsked'),
      );
    },
  );

  Widget _stream(BuildContext context, Json one, Json? stands) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'reading.$key', args);
    String at(Object? moment) => isolated(formats.dateTime('$moment'));
    final coverage = mapOf(one['coverage']);
    final offers = mapOf(one['offers']);
    final holes = rowsOf(coverage['holes']);
    final aside = idOf(coverage['kept_aside']);
    final isOn = one['is_on'] == true;

    final (first, others) = _acts(strings, one, coverage, offers, holes);

    return RowTile(
      title: told(strings, one['dataset']),
      chips: [coverageChip(strings, coverage['state'])],
      lines: [
        if (holes.isNotEmpty)
          '${t('missing')}: ${formats.list([for (final hole in holes.take(3)) gapOf(strings, formats, hole)])}',
        if (coverage['why'] != null && codeOf(coverage['why']) != codeOf(stands))
          told(strings, coverage['why']),
        if (one['every_minutes'] ?? offers['usual_minutes'] case final every? when isOn)
          '${t('every')}: ${rhythmOf(strings, idOf(every))}',
        if (coverage['to'] != null)
          t('lag', {
            'at': coverage['to_there'] == null
                ? at(coverage['to'])
                : isolated(formats.dateTimeThere('${coverage['to_there']}')),
          }),
        if (isOn && one['next_at'] != null && stands == null)
          t('nextAt', {'at': at(one['next_at'])}),
        if (aside > 0) strings.plural('enterprise.center.reading.aside', aside),
      ],
      acts: others,
      children: [
        if (coverage['to'] != null)
          Padding(
            padding: const EdgeInsets.only(top: 8, bottom: 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                if (coverage['from'] != null) DaysLine(coverage),
                if (coverage['from'] == null)
                  ProseText(t('fromTheStart'))
                else
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      for (final end in const ['from', 'to'])
                        Text(
                          isolated(
                            formats.date(
                              '${coverage[end == 'from' ? 'first_day' : 'last_day'] ?? coverage[end]}',
                            ),
                          ),
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                    ],
                  ),
              ],
            ),
          ),
        if (first != null) ActBar(others: [first]),
      ],
    );
  }

  /// What leads on stands on the row itself, and the others behind its mark.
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

/// The readings of an account or of one source: what was read and how, what came, and why one did not end.
class RunsOf extends StatelessWidget {
  const RunsOf(this.about, {super.key, required this.of});

  /// `{account}` or `{source}`, by its number.
  final Map<String, String> about;
  final ConnectRepository of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'runs.$key', args);

    return CenterList(
      title: centerSay(strings, 'account.parts.runs'),
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['queued', 'running', 'whole', 'partial', 'stopped', 'failed'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) => of.runs({...about, ...narrowed}, page),
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
      row: (run) {
        final came = mapOf(run['rows']);
        int n(String key) => idOf(came[key]);

        return RowTile(
          title: told(strings, run['dataset']),
          chips: [runChip(strings, run['state'])],
          lines: [
            formats.facts([
              told(strings, run['mode']),
              if (run['from'] != null) isolated(formats.date('${run['from']}')),
              if (run['to'] != null) isolated(formats.date('${run['to']}')),
            ]),
            if (codeOf(run['state']) != 'queued')
              n('seen') == 0
                  ? t('nothingNew')
                  : t('rows', {
                      'seen': formats.count(n('seen')),
                      'fresh': formats.count(n('fresh')),
                      'changed': formats.count(n('changed')),
                    }),
            if (n('refused') > 0) strings.plural('enterprise.center.runs.refused', n('refused')),
            if (n('gone') > 0) strings.plural('enterprise.center.runs.gone', n('gone')),
            if (run['why'] != null) told(strings, run['why']),
            isolated(formats.dateTime('${run['ended_at'] ?? run['began_at'] ?? run['asked_at']}')),
          ],
          acts: [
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
          ],
        );
      },
    );
  }
}

/// The rows that came and were not taken in: why, in words, and what can be done about each.
class RefusedOf extends StatelessWidget {
  const RefusedOf(this.about, {super.key, required this.of});

  final Map<String, String> about;
  final ConnectRepository of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'refused.$key', args);

    return CenterList(
      title: centerSay(strings, 'account.parts.refused'),
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['open', 'played', 'given_up'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) => of.refused({...about, ...narrowed}, page),
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
      head: (rows, _) => rows.isEmpty
          ? const SizedBox.shrink()
          : Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
              child: ProseText(t('subtitle')),
            ),
      row: (row) => RowTile(
        title: row['key'] == null ? t('noKey') : isolated('${row['key']}'),
        lines: [
          row['field'] == null
              ? told(strings, row['why'])
              : '${inLanguage(strings, mapOf(row['field_label'])['en'], mapOf(row['field_label'])['ar']) ?? isolated('${row['field']}')}: ${told(strings, row['why'])}',
          formats.facts([
            told(strings, row['dataset']),
            strings.plural('enterprise.center.refused.timesN', idOf(row['times'])),
            t('last', {'at': isolated(formats.dateTime('${row['last_at']}'))}),
          ]),
        ],
        acts: [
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
        ],
      ),
    );
  }
}
