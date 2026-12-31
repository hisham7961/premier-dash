/// What somebody makes of a brief, wherever it is read: a task or a question for the people who decide,
/// and a file of it among their reports.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, named;
import '../../../kit/field.dart' show NamedField;
import '../../../kit/segments.dart' show Segments;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/paper_pieces.dart' show shareDownload;
import '../parts/asked_acts.dart';
import '../parts/asking.dart' show saidIn;
import '../parts/said.dart' show shareOf;
import 'office_parts.dart';

const fileFormats = ['pdf', 'xlsx', 'csv'];

const _decisions = [
  'market_entry',
  'pricing',
  'investment',
  'new_offer',
  'market_shift',
  'discontinue',
  'supplier_change',
  'other',
];

/// Asks what should come of it. [fact] is the point it comes out of, or null for the brief as a whole.
PageAct followUpAct(BuildContext context, Json brief, OfficeDesk desk, {Json? fact}) {
  String t(String key) => say(context, 'acts.$key');
  final said = fact == null ? null : sentence(context, fact['said']);

  return askAct(
    t('followUp'),
    title: t('followUpTitle'),
    body: said,
    action: t('send'),
    done: t('sent'),
    asks: () async {
      final people = await desk.repository.people();

      return (answers) => [
        // Both stand in sight: which of the two it is decides everything that is asked after it.
        FormAsk.own(
          'how',
          t('how'),
          required: true,
          (how, onChanged, wrong) => NamedField(
            t('how'),
            wrong: wrong,
            child: Segments(
              isWide: true,
              choices: [
                for (final one in const ['task', 'decision']) (one, t(one)),
              ],
              chosen: '${how ?? ''}',
              onChoose: onChanged,
            ),
          ),
        ),
        if (answers['how'] == 'task') ...[
          noteAsk('title', t('what')),
          noteAsk('detail', t('detail'), required: false),
          FormAsk.choice('for', t('for'), hint: t('forAnybody'), [
            for (final one in people) ('${one['id']}', named(one['name']), null),
          ]),
          FormAsk.day('target_on', t('until')),
        ],
        if (answers['how'] == 'decision') ...[
          if (fact == null) noteAsk('question', t('question')),
          FormAsk.choice('kind', t('about'), required: true, [
            for (final one in _decisions) (one, t('kinds.$one'), null),
          ]),
          FormAsk.day('decide_by', t('decideBy')),
        ],
      ];
    },
    send: (answers) {
      // What was answered before the other of the two was chosen is not sent.
      Json only(List<String> names) => saidIn({for (final name in names) name: answers[name]});

      return answers['how'] == 'task'
          ? desk.repository.giveTask(brief['id'], {
              ...only(const ['title', 'target_on']),
              if ([?said, ?saidIn(answers)['detail']] case final all when all.isNotEmpty)
                'detail': all.join('\n\n'),
              'for': ?shareOf(answers['for'])?.toInt(),
            })
          : desk.repository.bringDecision(brief['id'], {
              ...only(['kind', 'decide_by', if (fact == null) 'question']),
              if (fact != null) 'fact': fact['key'],
            });
    },
  );
}

/// The brief as one of the reader's reports, handed to the phone's own sheet. [made] hears of the report
/// before it is fetched.
Future<String?> takeAlong(
  BuildContext context,
  Json brief,
  OfficeDesk desk,
  String format, {
  Future<void> Function(Object? id)? made,
}) async {
  final later = Strings.of(context)('exports.queuedNote');
  final report = await desk.repository.file(brief['id'], format);
  await made?.call(report['id']);
  final token = Uri.tryParse('${report['download_url'] ?? ''}')?.pathSegments.lastOrNull ?? '';
  // It is among the reports and not finished: there is nothing to hand over yet.
  if (token.isEmpty) return later;
  if (context.mounted) {
    await shareDownload(
      context,
      desk.auth,
      '/exports/download/$token',
      '${sentence(context, brief['title']) ?? ''}.$format',
    );
  }

  return null;
}

/// One act for each kind of file.
List<PageAct> fileActs(BuildContext context, Json brief, OfficeDesk desk) => [
  for (final format in fileFormats)
    PageAct.taking(say(context, 'acts.file', {'format': say(context, 'acts.files.$format')}), (
      page,
    ) async {
      if (await takeAlong(page, brief, desk, format) case final words? when page.mounted) {
        sayDone(page, words);
      }

      return null;
    }),
];

/// A brief of a list that somebody may still take on.
bool isTaken(Json brief) => mapOf(brief['marks'])['acknowledged_at'] != null;

/// Who took it on and when, or that nobody has.
String takenBy(BuildContext context, Json marks) {
  final when = marks['acknowledged_at'];
  if (when == null) return say(context, 'acts.notTaken');

  return marks['is_mine'] == true
      ? say(context, 'acts.takenByYou', {'at': at(context, when)})
      : say(context, 'acts.takenBy', {
          'name': named(marks['acknowledged_by'] ?? notKnown(context)),
          'at': at(context, when),
        });
}

/// Taking it on ends the asking for everybody.
PageAct takeOnAct(BuildContext context, Object? brief, OfficeDesk desk) => pressAct(
  say(context, 'acts.acknowledge'),
  send: () => desk.repository.takeOn(brief),
  done: say(context, 'acts.acknowledged'),
);
