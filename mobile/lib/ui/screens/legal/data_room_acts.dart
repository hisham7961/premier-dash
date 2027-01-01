/// What can be done about a room of papers for somebody outside: making it, putting papers in,
/// agreeing to it going out, making a link for one person and taking one back, and ending it.
///
/// Nothing is sent from here. A link is shown to whoever made it, once, and what a room cannot do is
/// said before there is one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart' show isAReason;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'paper_pieces.dart';

/// Papers can go in and links can be made while it is one of these.
bool roomIsLive(Json room) => const {'preparing', 'not_begun', 'open'}.contains(room['state']);

/// What of it nobody has agreed to yet.
List<Json> notReleased(Json room) => [
  for (final paper in rowsOf(room['documents']))
    if (paper['released'] != true) paper,
];

/// Makes a room, or changes one that nobody has agreed to. [meta] is what came with the page.
/// Answers with the room.
Widget roomSheet(BuildContext page, Desk desk, Json meta, {Json? room}) {
  final strings = Strings.of(page);
  final latest = isolated(formatsOf(page).date('${meta['latest_end'] ?? ''}'));
  String t(String key, [Json? args]) => strings('legal.room.$key', args);

  return FormSheet(
    title: t(room == null ? 'make.title' : 'change'),
    // What a room cannot do is known before there is one.
    body: room == null ? saidIn(strings, meta['limits']) : null,
    action: room == null ? t('make.act') : strings('app.save'),
    held: room == null
        ? {'from': meta['today']}
        : {
            for (final name in const ['name', 'recipient', 'purpose', 'from', 'until'])
              name: room[name],
          },
    asks: (answers) => [
      FormAsk.words('name', t('name'), required: true),
      FormAsk.words('recipient', t('recipient'), hint: t('recipientHint'), required: true),
      FormAsk.words('purpose', t('purpose'), hint: t('purposeHint'), lines: 2, required: true),
      FormAsk.day('from', t('from'), required: true, to: dayIn(meta['latest_end'])),
      FormAsk.day(
        'until',
        t('until'),
        hint: t('untilHint', {'date': latest, 'zone': clockOf(strings, meta)}),
        required: true,
        from: dayIn(answers['from'] ?? meta['today']),
        to: dayIn(meta['latest_end']),
      ),
    ],
    settle: (name, answers) {
      final (from, until) = (answers['from'] as String?, answers['until'] as String?);
      if (name == 'from' && from != null && until != null && until.compareTo(from) < 0) {
        answers['until'] = null;
      }
    },
    wrong: (name, answers) =>
        name == 'purpose' && !isAReason(answers['purpose'] as String?) ? t('purposeLeast') : null,
    send: (answers) {
      final body = {
        for (final MapEntry(key: name, :value) in answers.entries)
          name: value is String ? value.trim() : value,
      };

      return room == null ? roomsOf(desk).make(body) : roomsOf(desk).change(idOf(room['id']), body);
    },
  );
}

/// Puts a paper of the register in, with what may be done with it there.
Widget putInSheet(BuildContext page, Desk desk, Json room) {
  final strings = Strings.of(page);
  final asking = Asking(page, desk.auth);
  final meta = mapOf(room['meta']);
  final most = meta['most_downloads'];
  String t(String key, [Json? args]) => strings('legal.room.paper.$key', args);

  return AskSheet(
    title: t('putIn'),
    body: t('putInBody', {
      'kinds': formatsOf(
        page,
      ).list([for (final kind in listOf(meta['can_be_shared'])) isolated('$kind'.toUpperCase())]),
    }),
    action: t('putIn'),
    asks: (answers) => [
      asking.paper(desk.entityId, name: 'document_id', label: t('which'), required: true),
      FormAsk.choice(
        'allows',
        t('allows'),
        offered(strings, mapOf(meta['choices'])['allows']),
        required: true,
      ),
      if (answers['allows'] == 'download')
        FormAsk.words(
          'download_limit',
          t('limit'),
          hint: t('limitHint', {'most': isolated('$most')}),
          number: true,
          required: true,
        ),
    ],
    send: (body) => roomsOf(desk).addPaper(idOf(room['id']), {
      ...body,
      if (body['download_limit'] case final limit?) 'download_limit': int.tryParse('$limit'),
    }),
  );
}

Widget takeOutSheet(Strings strings, Desk desk, Json room, Json paper) => FormSheet(
  title: strings('legal.room.paper.takeOut'),
  body: strings('legal.room.paper.takeOutBody', {
    'paper': named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
  }),
  action: strings('legal.room.paper.takeOut'),
  danger: true,
  send: (_) => roomsOf(desk).removePaper(idOf(room['id']), idOf(paper['id'])),
);

/// What letting papers out is called: the room itself the first time, and what was put in it since
/// after that.
String releaseOf(Json room) => room['released_at'] == null ? 'release.title' : 'release.again';

/// Agrees to what is in the room going out, or asks somebody else to. Without a new last day it is
/// about the papers nobody has agreed to; with one it is about the room staying open for longer.
Widget releaseSheet(BuildContext page, Desk desk, Json room, {bool longer = false}) {
  final strings = Strings.of(page);
  final formats = formatsOf(page);
  final meta = mapOf(room['meta']);
  final alone = meta['agrees_alone'] == true;
  final latest = isolated(formats.date('${meta['latest_end'] ?? ''}'));
  String t(String key, [Json? args]) => strings('legal.room.$key', args);

  return FormSheet(
    title: t(longer ? 'extend.title' : releaseOf(room)),
    body: longer
        ? t('extend.body')
        : strings.plural('legal.room.release.body', notReleased(room).length, {
            'recipient': named(room['recipient']),
            'purpose': named(room['purpose']),
            'date': isolated(formats.date('${room['until'] ?? ''}')),
          }),
    action: alone ? t(longer ? 'extend.title' : 'release.act') : t('release.ask'),
    head: [
      if (!alone) ProseText(t('release.somebodyElse')),
      NoteBox(tone: Urgency.warning, title: t('limits'), lines: [?saidIn(strings, meta['limits'])]),
    ],
    asks: (_) => [
      if (longer)
        FormAsk.day(
          'until',
          t('until'),
          hint: t('untilHint', {'date': latest, 'zone': clockOf(strings, meta)}),
          required: true,
          from: dayIn(room['until']),
          to: dayIn(meta['latest_end']),
        ),
    ],
    send: (answers) async {
      final answer = await roomsOf(desk)
          .release(idOf(room['id']), until: answers['until'] as String?);
      final waits = mapOf(answer['meta'])['waits_for_approval'] == true;
      final again = room['released_at'] != null;
      if (page.mounted) {
        sayDone(
          page,
          t(switch (waits) {
            // One that is open stays open meanwhile, so nothing is said to stay in.
            true => again ? 'release.stays' : 'release.waits',
            false when longer => 'extend.said',
            false => again ? 'release.added' : 'release.done',
          }),
        );
      }

      return answer;
    },
  );
}

/// Makes a link for one person and shows it. Answers with true where there is one.
Future<Object?> makeRoomLink(BuildContext context, Desk desk, Json room) async {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final last = isolated(formats.date('${room['until'] ?? ''}'));
  String t(String key, [Json? args]) => strings('legal.room.link.$key', args);

  final made = await showSheet<Answered>(
    context,
    FormSheet(
      title: t('make'),
      body: t('body'),
      action: t('make'),
      head: [
        NoteBox(
          tone: Urgency.warning,
          title: strings('legal.room.limits'),
          lines: [?saidIn(strings, mapOf(room['meta'])['limits'])],
        ),
      ],
      asks: (_) => [
        FormAsk.words('holder', t('holder'), hint: t('holderHint'), required: true),
        FormAsk.day(
          'until',
          t('until'),
          hint: t('untilHint', {'date': last}),
          from: dayIn(mapOf(room['meta'])['today']),
          to: dayIn(room['until']),
        ),
      ],
      send: (answers) => roomsOf(desk).makeLink(idOf(room['id']), {
        'holder': '${answers['holder']}'.trim(),
        'until': ?answers['until'],
      }),
    ),
  );
  if (made == null || !context.mounted) return null;

  await showLinkOnce(
    context,
    title: t('title', {'who': named(made.data['holder'])}),
    link: '${made.data['link'] ?? ''}',
    lines: [
      ?saidIn(strings, made.meta['passing_it_on']),
      if (made.data['expires_at'] case final until?)
        t('untilAt', {'at': isolated(formats.dateTime('$until'))}),
    ],
  );

  return true;
}

Widget takeLinkBackSheet(Strings strings, Desk desk, Json room, Json link) => FormSheet(
  title: strings('legal.room.link.takeBack'),
  body: strings('legal.room.link.takeBackBody', {'who': named(link['holder'])}),
  action: strings('legal.room.link.takeBack'),
  danger: true,
  send: (_) => roomsOf(desk).takeLinkBack(idOf(room['id']), idOf(link['id'])),
);

Widget endRoomSheet(Strings strings, Desk desk, Json room) => FormSheet(
  title: strings('legal.room.end.title'),
  about: isolated('${room['name'] ?? ''}'),
  body: strings('legal.room.end.body'),
  action: strings('legal.room.end.title'),
  danger: true,
  asks: (_) => [FormAsk.words('reason', strings('legal.adviser.why'), lines: 2, required: true)],
  send: (answers) => roomsOf(desk).end(idOf(room['id']), '${answers['reason']}'.trim()),
);
