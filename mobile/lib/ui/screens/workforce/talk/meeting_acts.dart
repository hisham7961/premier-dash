/// What a person does in one meeting: every act the server offers, with what it has to ask, sent with the state
/// that was read. Whoever joins a meeting that keeps words is asked first, and a no goes out as a no.
library;

import '../../../../core/formats.dart';
import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart' show PageAct, settledOn;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../work/work_words.dart' show isBlank;
import 'talk_words.dart';

/// Who takes part, and beneath them what each AI employee among them has to find out.
List<FormAsk> askWho(Strings strings, List<Json> people, Json said) => [
  severalAsk(
    'who',
    talkSay(strings, 'call.whoLegend'),
    whoChoices(strings, people.where((one) => one['held'] == null)),
    required: true,
  ),
  for (final (index, one) in _employees(said).indexed)
    FormAsk.words(
      'asked_${one.$1}',
      talkSay(strings, 'call.findOut', {'name': one.$2}),
      hint: index == 0 ? talkSay(strings, 'call.findOutHint') : null,
      lines: 2,
    ),
];

List<Choice> _chosen(Json said) => said['who'] as List<Choice>? ?? const [];
Iterable<Choice> _employees(Json said) => _chosen(said).where((one) => isAnEmployee(one.$1));

/// `{people: [7], employees: [{id: 12, asked_for}]}` out of what [askWho] was answered with.
Json whoIsAsked(Json said) => {
  'people': [
    for (final one in _chosen(said))
      if (!isAnEmployee(one.$1)) numberOf(one.$1),
  ],
  'employees': [
    for (final one in _employees(said))
      {
        'id': numberOf(one.$1),
        if ('${said['asked_${one.$1}'] ?? ''}'.trim() case final words when words.isNotEmpty)
          'asked_for': words,
      },
  ],
};

/// The one that goes on comes first.
const _inOrder = [
  'agree',
  'write',
  'open',
  'join',
  'confirm',
  'invite',
  'ask_an_employee',
  'move',
  'end',
  'leave',
  'decline',
  'call_off',
];

/// The acts of a meeting that are its reader's now. [now] is the meeting as it was read last: after a refusal
/// because it had changed, that is how it stands. A time is typed
/// by the [clock] of the office.
List<PageAct> meetingActs(
  Strings strings,
  TalkRepository talk,
  Json meeting, {
  required Json Function() now,
  required PlaceClock clock,
}) {
  final may = listOfActs(meeting);
  final id = meeting['id'] as int;
  final keeps = meeting['keeps_words'] == true;
  String t(String key) => talkSay(strings, 'meeting.do.$key');
  String done(String act) => talkPhone(strings, 'done.$act');
  Json seen([Json more = const {}]) => {'seen': now()['seen'], ...more};
  Json starts(Json said) => {'starts_at': ?instantOf(clock, said['starts_at'])};
  final why = noteAsk('why', t('why'));

  PageAct press(String act, Json Function() body) => pressAct(
    talkSay(strings, 'meeting.acts.$act'),
    send: () => talk.act(id, act, body()),
    done: done(act),
  );
  PageAct asks(
    String act,
    List<FormAsk> fields,
    Json Function(Json said) body, {
    String? says,
    Json held = const {},
    bool danger = false,
  }) => askAct(
    talkSay(strings, 'meeting.acts.$act'),
    title: t('$act.title'),
    record: isBlank(meeting['subject']) ? null : isolated('${meeting['subject']}'),
    action: t('$act.do'),
    body: says,
    held: held,
    danger: danger,
    asks: () async =>
        (_) => fields,
    send: (said) => talk.act(id, act.replaceAll('_', '-'), body(said)),
    done: done(act),
  );
  final mayAskEmployees = may.contains('ask_an_employee') || meeting['state'] != 'open';

  PageAct act(String which) => switch (which) {
    'write' => layAct(strings, talk, meeting),
    'join' when keeps => asks(
      which,
      [
        FormAsk.choice('agrees', t('join.question'), [
          for (final one in const ['yes', 'no']) (one, t('join.$one'), null),
        ], required: true),
      ],
      (said) => {'agrees_to_keep': said['agrees'] == 'yes'},
      says: t('join.keeps'),
    ),
    'join' => press(which, () => const {'agrees_to_keep': false}),
    'leave' => press(which, () => const {}),
    'open' => press(which, seen),
    'agree' => asks(
      which,
      [momentAsk('starts_at', t('startsAt'), hint: t('agree.hint'))],
      (said) => seen(starts(said)),
      says: t('agree.body'),
      held: {'starts_at': momentHeld(clock, meeting['starts_at'])},
    ),
    'decline' => asks(which, [why], (said) => seen({'why': said['why']})),
    'move' => asks(
      which,
      [momentAsk('starts_at', t('startsAt'), required: true)],
      (said) => seen(starts(said)),
      held: {'starts_at': momentHeld(clock, meeting['starts_at'])},
    ),
    'call_off' => asks(which, [why], (said) => seen({'why': said['why']}), danger: true),
    'end' => asks(which, const [], (_) => const {}, says: t(keeps ? 'end.bodyKeeps' : 'end.body')),
    'confirm' => asks(
      which,
      const [],
      // The minutes that were read, and not those that stand when it is pressed.
      (_) => {'digest': mapOf(meeting['minutes'])['digest']},
      says: t('confirm.body'),
    ),
    _ => _inviteAct(strings, talk, meeting, which, employees: mayAskEmployees),
  };

  return [
    for (final which in _inOrder)
      if (may.contains(which) && !(which == 'ask_an_employee' && may.contains('invite')))
        act(which),
  ];
}

PageAct _inviteAct(
  Strings strings,
  TalkRepository talk,
  Json meeting,
  String which, {
  required bool employees,
}) {
  final minutes = mapOf(meeting['minutes']);
  final there = {
    for (final one in [...rowsOf(minutes['people']), ...rowsOf(minutes['employees'])])
      mapOf(one['who'])['id'],
  };

  return askAct(
    talkSay(strings, 'meeting.acts.$which'),
    title: talkSay(strings, 'call.inviteTitle'),
    action: talkSay(strings, 'call.inviteDo'),
    asks: () async {
      final people = [
        for (final one in await talk.work.whom())
          if (!there.contains(one['id']) && (employees || !isAnEmployee(one['id']))) one,
      ];

      return (said) => askWho(strings, people, said);
    },
    send: (said) => talk.act(meeting['id'] as int, 'invite', {
      for (final MapEntry(:key, :value) in whoIsAsked(said).entries)
        if ((value as List<Object?>).isNotEmpty) key: value,
    }),
    done: talkPhone(strings, 'done.invite'),
  );
}

/// Laying something before the meeting: words, a question, a decision, something to be done. It stands in the
/// minutes under what was chosen.
PageAct layAct(Strings strings, TalkRepository talk, Json meeting) {
  String t(String key) => talkSay(strings, 'meeting.say.$key');
  final mayGive = listOfActs(meeting).contains('give');

  return PageAct.asking(talkSay(strings, 'meeting.parts.write'), (page) async {
    final people = await talk.work.whom();
    if (!page.mounted) return;
    final sent = await showSheet<bool>(
      page,
      FormSheet(
        title: talkSay(strings, 'meeting.parts.write'),
        action: t('send'),
        // What becomes of it, and that nobody listens, is said where it is sent.
        follows: [
          talkSay(strings, 'meeting.${meeting['keeps_words'] == true ? 'writeKept' : 'writeGone'}'),
          heardHere(strings),
        ].join('\n'),
        held: const {'kind': 'said', 'belongs_to': 'here'},
        asks: (said) => [
          kindAsk('kind', t('kind'), [for (final kind in pointKinds) (kind, t('kinds.$kind'))]),
          FormAsk.words('words', t('asks.${said['kind'] ?? 'said'}'), required: true, lines: 3),
          if (said['kind'] == 'action') ...[
            pickAsk(
              'to',
              t('to'),
              required: true,
              hint: mayGive ? null : t('actionNote'),
              choices: whoChoices(strings, people.where((one) => one['held'] == null)),
            ),
            FormAsk.day('due_on', t('due')),
          ],
          if (said['kind'] == 'decision')
            FormAsk.choice('belongs_to', t('belongs'), [
              for (final where in const ['here', 'strategy', 'legal'])
                (where, t('belongsTo.$where'), null),
            ], required: true),
          severalAsk('refs', t('refs'), const [], search: recordsBy(strings, talk)),
        ],
        send: (said) async {
          final kind = said['kind'];
          final refs = pointedAt(said['refs']);
          await doneOrReadAgain(
            page,
            () => talk.act(meeting['id'] as int, 'items', {
              'kind': kind,
              'words': '${said['words']}'.trim(),
              if (kind == 'action') ...{'to': (said['to'] as Choice).$1, 'due_on': ?said['due_on']},
              if (kind == 'decision') 'belongs_to': said['belongs_to'],
              if (refs.isNotEmpty) 'refs': refs,
            }),
          );

          return true;
        },
      ),
    );
    if (sent == true && page.mounted) await settledOn(page, talkPhone(strings, 'done.lay'));
  });
}

/// The acts of one point of the minutes, those of the server and no others.
List<PageAct> pointActs(
  Strings strings,
  TalkRepository talk,
  int meeting,
  Json point, {
  required Object? Function() seen,
}) {
  String t(String key) => talkSay(strings, 'meeting.do.$key');
  String name(String act) => talkSay(strings, 'meeting.acts.$act');
  String done(String act) => talkPhone(strings, 'done.$act');
  final said = isolated('${point['words'] ?? ''}');
  final at = 'items/${point['id']}';

  PageAct decide({required bool isYes}) {
    final act = isYes ? 'approve' : 'refuse';

    return askAct(
      name(act),
      title: t('$act.title'),
      action: t('$act.do'),
      body: said,
      asks: () async =>
          (_) => [noteAsk('note', t(isYes ? 'note' : 'why'), required: !isYes)],
      send: (answers) => talk.act(meeting, '$at/decide', {
        'yes': isYes,
        'seen': seen(),
        if ('${answers['note'] ?? ''}'.trim() case final note when note.isNotEmpty) 'note': note,
      }),
      done: done(act),
    );
  }

  return [
    for (final act in listOfActs(point))
      ...switch (act) {
        'decide' => [decide(isYes: true), decide(isYes: false)],
        'give' => [
          pressAct(name('give'), send: () => talk.act(meeting, '$at/give'), done: done('give')),
        ],
        'answer' => [
          askAct(
            name('answer'),
            title: t('answer.title'),
            action: t('answer.do'),
            body: said,
            head: [QuietLine(heardHere(strings))],
            asks: () async =>
                (_) => [noteAsk('words', t('answer.label'))],
            send: (answers) => talk.act(meeting, 'items', {
              'kind': 'said',
              'answers': point['id'],
              'words': '${answers['words']}'.trim(),
            }),
            done: done('answer'),
          ),
        ],
        'take_back' => [
          pressAct(
            name('take_back'),
            send: () => talk.act(meeting, '$at/take-back'),
            done: done('take_back'),
          ),
        ],
        _ => const <PageAct>[],
      },
  ];
}
