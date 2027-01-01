/// What the business does about its advisers: inviting one, writing down a licence it was shown,
/// engaging them, asking what they think, answering what they ask for, and ending it.
///
/// Every list a form offers comes with the page it is opened from, so the two clients ask alike.
/// Nothing is sent from here. A link is shown to whoever made it, once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart' show isAReason;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'form_asks.dart' show today;
import 'paper_pieces.dart';

/// The day after which nothing of this kind may still be open, as a day of a calendar.
DateTime? dayIn(Object? iso) => iso == null ? null : DateTime.tryParse('${iso}T00:00:00Z');

// ─── Who they are ───

/// Invites somebody from outside, and shows the link they choose their password with. Answers with
/// the adviser, or null where nobody was invited. [meta] is what `GET /legal/advisors` said beside
/// its list.
Future<Json?> inviteAdviser(BuildContext context, AuthController auth, Json meta) async {
  final strings = Strings.of(context);
  final days = (meta['invitation_days'] as num?)?.toInt() ?? 0;
  String t(String key, [Json? args]) => strings('legal.adviser.invite.$key', args);

  final invited = await showSheet<Answered>(
    context,
    FormSheet(
      title: t('title'),
      body: t('body', {'days': strings.plural('legal.shared.days', days)}),
      action: t('act'),
      held: {'locale': strings.isArabic ? 'ar' : 'en'},
      asks: (_) => [
        FormAsk.words('name', t('name'), required: true),
        FormAsk.choice(
          'role',
          t('role'),
          offered(strings, mapOf(meta['choices'])['roles']),
          required: true,
        ),
        FormAsk.own(
          'signs_in_as',
          t('signIn'),
          (value, onChanged, error) => SignInField(
            value: value,
            onChanged: onChanged,
            error: error,
            label: t('signIn'),
            hint: t('signInHint'),
          ),
          required: true,
        ),
        FormAsk.choice('locale', t('language'), [
          ('ar', 'العربية', null),
          ('en', 'English', null),
        ], required: true),
      ],
      send: (answers) {
        final name = '${answers['signs_in_as']}'.trim();

        return AdvisersRepository(auth.api).invite({
          'name': '${answers['name']}'.trim(),
          // An address is known by its sign. Everything else is a name to sign in with.
          name.contains('@') ? 'email' : 'username': name,
          'role': answers['role'],
          'locale': answers['locale'],
        });
      },
    ),
  );
  if (invited == null || !context.mounted) return null;
  await showInvitationLink(context, invited);

  return invited.data;
}

/// The link of an invitation, which is in the answer that made it and in no other.
Future<void> showInvitationLink(BuildContext context, Answered invited) {
  final strings = Strings.of(context);

  return showLinkOnce(
    context,
    title: strings('legal.adviser.invite.link', {'name': named(invited.data['name'])}),
    link: '${invited.data['link'] ?? ''}',
    lines: [
      if (mapOf(invited.data['invitation'])['expires_at'] case final until?)
        strings('legal.adviser.invite.linkBody', {
          'at': isolated(formatsOf(context).dateTime('$until')),
        }),
      ?saidIn(strings, invited.meta['note']),
    ],
  );
}

/// Taking an invitation back, which is asked about because the link stops working at once.
Widget withdrawInvitationSheet(Strings strings, AuthController auth, Json adviser) => FormSheet(
  title: strings('legal.adviser.invite.takeBack'),
  about: isolated('${adviser['name'] ?? ''}'),
  body: strings('legal.adviser.invite.takeBackBody', {'name': named(adviser['name'])}),
  action: strings('legal.adviser.invite.takeBack'),
  danger: true,
  send: (_) async {
    await AdvisersRepository(auth.api).withdraw(idOf(adviser['id']));

    return true;
  },
);

/// A licence or a membership somebody here has seen with their own eyes.
Widget licenceSheet(BuildContext page, AuthController auth, Json adviser, Json choices) {
  final strings = Strings.of(page);
  final asking = Asking(page, auth);
  String t(String key) => strings('legal.adviser.licence.$key');

  return ReadySheet<List<Choice>>(
    load: asking.places,
    builder: (context, places) => AskSheet(
      title: t('record'),
      about: isolated('${adviser['name'] ?? ''}'),
      action: t('save'),
      mayWait: const {'body_ar'},
      asks: (_) => [
        FormAsk.choice(
          'discipline',
          strings('legal.adviser.engage.field'),
          offered(strings, choices['disciplines']),
          required: true,
        ),
        pickAsk('jurisdiction_id', t('place'), choices: places, required: true),
        FormAsk.words('body', t('body'), required: true),
        FormAsk.words('body_ar', t('bodyAr')),
        FormAsk.words('number', t('numberLabel'), required: true),
        FormAsk.day('valid_from', t('from'), required: true),
        FormAsk.day('valid_until', t('until'), hint: t('untilHint')),
        FormAsk.words('attested_on', t('what'), hint: t('whatHint'), lines: 2, required: true),
      ],
      send: (body) async {
        await AdvisersRepository(auth.api).addLicence(idOf(adviser['id']), body);

        return true;
      },
    ),
  );
}

Widget removeLicenceSheet(Strings strings, AuthController auth, Json adviser, Json licence) =>
    whySheet(
      strings,
      title: strings('legal.adviser.licence.takeOff'),
      about: isolated('${adviser['name'] ?? ''}'),
      body: strings('legal.adviser.licence.takeOffBody', {
        'body': named(inLanguage(strings, licence['body'], licence['body_ar'])),
      }),
      send: (why) =>
          AdvisersRepository(auth.api).removeLicence(idOf(adviser['id']), idOf(licence['id']), why),
    );

/// A colleague's word that the account is the adviser's own, which a signature rests on as well. What
/// else opens the account is asked about with it.
Widget vouchSheet(Strings strings, AuthController auth, Json adviser) {
  String t(String key) => strings('legal.adviser.vouch.$key');

  return FormSheet(
    title: t('act'),
    about: isolated('${adviser['name'] ?? ''}'),
    body: [
      t('body'),
      for (final one in rowsOf(mapOf(adviser['vouching'])['linked'])) ?saidIn(strings, one),
    ].join(' '),
    action: t('act'),
    asks: (_) => [FormAsk.words('how', t('how'), hint: t('howHint'), lines: 3, required: true)],
    send: (answers) async {
      await AdvisersRepository(auth.api).vouch(idOf(adviser['id']), '${answers['how']}'.trim());

      return true;
    },
  );
}

Widget takeVouchingBackSheet(Strings strings, AuthController auth, Json adviser) => whySheet(
  strings,
  title: strings('legal.adviser.vouch.takeBack'),
  about: isolated('${adviser['name'] ?? ''}'),
  body: strings('legal.adviser.vouch.takeBackBody', {'name': named(adviser['name'])}),
  send: (why) => AdvisersRepository(auth.api).takeVouchingBack(idOf(adviser['id']), why),
);

/// Ends something for a reason, which is kept with it.
Widget whySheet(
  Strings strings, {
  required String title,
  required String body,
  String? about,
  required Future<void> Function(String why) send,
}) => FormSheet(
  title: title,
  about: about,
  body: body,
  action: title,
  danger: true,
  asks: (_) => [FormAsk.words('reason', strings('legal.adviser.why'), lines: 2, required: true)],
  send: (answers) async {
    await send('${answers['reason']}'.trim());

    return true;
  },
);

// ─── What they are engaged for ───

/// Engages an adviser for the business a desk is about. [advisers] are those the reader may name,
/// and [meta] what `GET …/engagements` said beside its list.
Widget engageSheet(BuildContext page, Desk desk, List<Json> advisers, Json meta) {
  final strings = Strings.of(page);
  final choices = mapOf(meta['choices']);
  final disciplines = rowsOf(choices['disciplines']);
  final latest = '${meta['latest_end'] ?? ''}';
  String t(String key, [Json? args]) => strings('legal.adviser.engage.$key', args);

  // What this reader may not see themselves is not theirs to open, and the server refuses it. It is
  // left out of the lists, and said beneath them.
  final beyond = {for (final one in listOf(meta['beyond_you'])) '$one'};
  List<Choice> theirs(Object? all) => offered(strings, all, only: (key) => !beyond.contains(key));
  String under(String hint, Object? all) =>
      [hint, if (rowsOf(all).any((one) => beyond.contains(one['key']))) t('beyond')].join(' ');

  // The last answer is for one that this reader has never had to do with: known by name alone.
  const another = 'another';
  final known = <Choice>[
    for (final one in advisers)
      if (one['active'] == true)
        ('${one['id']}', isolated('${one['name']}'), nameOf(strings, one['role'])),
    (another, t('another'), t('anotherMeans')),
  ];

  List<FormAsk> asks(Json answers) => [
    pickAsk('adviser_id', t('who'), choices: known, required: true),
    if ((answers['adviser_id'] as Choice?)?.$1 == another)
      FormAsk.own(
        'signs_in_as',
        strings('legal.access.signIn'),
        (value, onChanged, error) => SignInField(value: value, onChanged: onChanged, error: error),
        required: true,
      ),
    FormAsk.choice('discipline', t('field'), offered(strings, disciplines), required: true),
    FormAsk.words('purpose', t('purpose'), hint: t('purposeHint'), lines: 2, required: true),
    FormAsk.day(
      'from',
      t('from'),
      required: true,
      from: dayIn(meta['today'] ?? today()),
      to: dayIn(meta['latest_end']),
    ),
    FormAsk.day(
      'until',
      t('until'),
      hint: t('untilHint', {'date': isolated(formatsOf(page).date(latest))}),
      required: true,
      from: dayIn(answers['from'] ?? meta['today'] ?? today()),
      to: dayIn(meta['latest_end']),
    ),
    severalAsk(
      'areas',
      t('parts'),
      theirs(choices['areas']),
      hint: under(t('partsHint'), choices['areas']),
      required: true,
    ),
    severalAsk(
      'opens',
      t('kinds'),
      theirs(choices['categories']),
      hint: under(
        (answers['opens'] as List<Choice>? ?? const []).any((one) => one.$1 == 'accounting')
            ? saidIn(strings, mapOf(meta['notes'])['accounts']) ?? ''
            : t('kindsHint'),
        choices['categories'],
      ),
    ),
    if (!beyond.contains('copies'))
      FormAsk.yes('copies', t('mayCopy'), hint: t('copiesHint'))
    else
      FormAsk.own(
        'copies',
        t('mayCopy'),
        (_, _, _) => SwitchListTile(
          title: Text(t('mayCopy')),
          subtitle: Text('${t('copiesHint')} ${t('noCopies')}'),
          contentPadding: EdgeInsets.zero,
          value: false,
          onChanged: null,
        ),
      ),
  ];

  return FormSheet(
    title: t('title'),
    body: [
      t('body', {'entity': named(desk.entityName(strings))}),
      if (meta['needs_a_second_person'] == true) t('second'),
    ].join(' '),
    action: t(meta['needs_a_second_person'] == true ? 'ask' : 'act'),
    held: {'from': meta['today'] ?? today()},
    asks: asks,
    // What stays closed unless somebody opens it. Where this reader may not, that is said openly.
    mayWait: beyond.isEmpty ? const {'opens', 'copies'} : const {},
    settle: (name, answers) {
      // What such an adviser usually reads, to begin from. It is changed like any other answer.
      if (name == 'discipline') {
        final usual = disciplines
            .where((one) => one['key'] == answers['discipline'])
            .map((one) => listOf(one['usual_areas']))
            .firstOrNull;
        if (usual != null) {
          answers['areas'] = [
            for (final one in theirs(choices['areas']))
              if (usual.contains(one.$1)) one,
          ];
        }
      }
      final (from, until) = (answers['from'] as String?, answers['until'] as String?);
      if (name == 'from' && from != null && until != null && until.compareTo(from) < 0) {
        answers['until'] = null;
      }
    },
    wrong: (name, answers) =>
        name == 'purpose' && !isAReason(answers['purpose'] as String?) ? t('purposeLeast') : null,
    send: (answers) async {
      final body = sendable(asks(answers), answers);
      if (body['adviser_id'] == another) body.remove('adviser_id');
      final answer = await engagementsOf(desk)
          .engage({'opens': const <String>[], ...body, 'copies': answers['copies'] == true});
      if (page.mounted) {
        sayDone(page, t(answer.meta['waits_for_approval'] == true ? 'waits' : 'done'));
      }

      return true;
    },
  );
}

Widget endEngagementSheet(Strings strings, Desk desk, Json engagement) => whySheet(
  strings,
  title: strings('legal.adviser.end.title'),
  body: strings('legal.adviser.end.body', {'name': named(mapOf(engagement['adviser'])['name'])}),
  send: (why) => engagementsOf(desk).end(idOf(engagement['id']), why),
);

/// What of the center each kind of question is about, which is what the engagement has to open.
const _askedIn = {
  'obligation': 'obligations',
  'filing': 'filings',
  'rule_version': 'rules',
  'report': 'reports',
};

/// The kinds of record an adviser can be asked about under these terms. A report is a file, so it
/// takes an engagement that lets them have copies.
List<String> askableKinds(Json engagement) => [
  for (final MapEntry(key: kind, value: area) in _askedIn.entries)
    if (listOf(engagement['areas']).contains(area) &&
        (kind != 'report' || engagement['copies'] == true))
      kind,
];

/// Asks what an adviser thinks of one record.
Widget askReviewSheet(BuildContext page, Desk desk, Json engagement) {
  final strings = Strings.of(page);
  final formats = formatsOf(page);
  String t(String key) => strings('legal.adviser.ask.$key');
  final kinds = askableKinds(engagement);

  return AskSheet(
    title: t('title'),
    body: saidIn(strings, mapOf(engagement['meta'])['verdicts']),
    action: t('act'),
    held: {if (kinds.length == 1) 'kind': kinds.single},
    settle: (name, answers) {
      if (name == 'kind') answers['subject_id'] = null;
    },
    asks: (answers) {
      final kind = answers['kind'] as String?;

      return [
        FormAsk.choice('kind', t('kind'), [
          for (final one in kinds) (one, t('kinds.$one'), null),
        ], required: true),
        if (kind != null)
          pickAsk(
            'subject_id',
            t('which'),
            hint: kind == 'report' ? t('ownReports') : null,
            required: true,
            search: (words) async => [
              for (final row in await engagementsOf(
                desk,
              ).askable(idOf(engagement['id']), kind, words))
                (
                  '${row['id']}',
                  inLanguage(strings, row['title'], row['title_ar']) ?? '${row['id']}',
                  lineAbout(strings, formats, row),
                ),
            ],
          ),
        FormAsk.words('question', t('question'), hint: t('questionHint'), lines: 3),
        FormAsk.day(
          'wanted_by',
          t('wantedBy'),
          from: dayIn(today()),
          to: dayIn(engagement['until']),
        ),
      ];
    },
    send: (body) async {
      await engagementsOf(desk).ask(idOf(engagement['id']), body);

      return true;
    },
  );
}

/// Answers what an adviser asked for: with words, with a paper of the register, or with both.
Widget answerRequestSheet(BuildContext page, Desk desk, Json request) {
  final strings = Strings.of(page);
  final asking = Asking(page, desk.auth);
  String t(String key) => strings('legal.adviser.answer.$key');

  return AskSheet(
    title: t('title'),
    about: written('${request['title'] ?? ''}'),
    action: t('act'),
    oneOf: const [
      {'answer', 'document_id'},
    ],
    asks: (_) => [
      FormAsk.words(
        'answer',
        t('words'),
        hint: request['is_for_a_closing'] == true ? t('forClosing') : null,
        lines: 3,
      ),
      asking.paper(desk.entityId, name: 'document_id', label: t('paper'), hint: t('paperHint')),
    ],
    send: (body) async {
      await engagementsOf(desk).answer(idOf(request['engagement_id']), idOf(request['id']), body);

      return true;
    },
  );
}

/// A note beside the work, read by both sides. [send] is whose note it is.
Widget noteSheet(
  Strings strings, {
  required bool mayMark,
  required String? markMeans,
  required Future<void> Function(Json body) send,
}) {
  String t(String key) => strings('legal.adviser.note.$key');

  return FormSheet(
    title: t('write'),
    action: t('add'),
    held: const {'privileged': false},
    asks: (_) => [
      FormAsk.words('body', t('body'), lines: 4, required: true),
      if (mayMark) FormAsk.yes('privileged', t('privileged'), hint: markMeans),
    ],
    send: (answers) async {
      await send({
        'body': '${answers['body']}'.trim(),
        'privileged': answers['privileged'] == true,
      });

      return true;
    },
  );
}

/// What a file for an adviser is made for. Each purpose brings its own tables.
const packPurposes = ['tax_review', 'audit', 'legal_review'];

/// Makes one file with what an adviser needs to begin on, and hands it to this phone. Nobody else
/// is given it.
Future<Object?> makePack(BuildContext context, Desk desk) async {
  final strings = Strings.of(context);
  String t(String key) => strings('legal.adviser.pack.$key');

  final made = await showSheet<Json>(
    context,
    AskSheet(
      title: t('title'),
      body: t('body'),
      action: t('act'),
      asks: (answers) => [
        FormAsk.choice('purpose', t('for'), [
          for (final one in packPurposes) (one, t('purposes.$one'), null),
        ], required: true),
        FormAsk.day('from', t('from'), required: true, to: dayIn(today())),
        FormAsk.day('to', t('to'), hint: t('atMost'), required: true, from: dayIn(answers['from'])),
      ],
      send: engagementsOf(desk).makePack,
    ),
  );
  if (made == null || !context.mounted) return null;

  final token = Uri.parse('${made['download_url'] ?? ''}').pathSegments.lastOrNull;
  if (token == null) {
    sayDone(context, t('notReady'));

    return null;
  }

  return shareFile(
    context,
    desk,
    '/exports/download/$token',
    'adviser-pack-${made['id']}.${made['format']}',
  );
}

/// The name somebody signs in with, which is not a word and is not to be corrected into one.
class SignInField extends StatelessWidget {
  const SignInField({
    super.key,
    required this.value,
    required this.onChanged,
    required this.error,
    this.label,
    this.hint,
  });

  final Object? value;
  final ValueChanged<Object?> onChanged;
  final String? error;
  final String? label;
  final String? hint;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return TextFormField(
      initialValue: '${value ?? ''}',
      onChanged: onChanged,
      autocorrect: false,
      enableSuggestions: false,
      keyboardType: TextInputType.emailAddress,
      textDirection: TextDirection.ltr,
      decoration: InputDecoration(
        labelText: label ?? strings('legal.access.signIn'),
        helperText: hint ?? strings('legal.access.signInHint'),
        helperMaxLines: 3,
        errorText: error,
        errorMaxLines: 3,
      ),
    );
  }
}
