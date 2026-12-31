/// What an adviser from outside does on their own pages: says what they think of a record, puts their
/// name under it, asks for what they miss, writes a note and brings a paper in.
///
/// None of it settles anything here. A verdict is kept beside the version it was given on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/file_source.dart' show ChosenFile;
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'asked_pieces.dart' show AnswerInSight;
import 'choosing.dart';
import 'form_asks.dart' show today;
import 'paper_pieces.dart';

/// Accepting this puts a name under it, and something on record lets this adviser's stand there. A
/// version that came after the question cannot be signed by answering it: that has to be asked anew.
bool maySign(Json review) =>
    review['needs_a_signature'] == true &&
    mapOf(review['versions'])['moved_since_asked'] != true &&
    rowsOf(mapOf(review['meta'])['cannot_sign']).isEmpty;

/// The licence a signature given today would name.
String licenceLine(BuildContext context, Json licence) {
  final strings = Strings.of(context);

  return together(strings, [
    isolated(inLanguage(strings, licence['body'], licence['body_ar']) ?? ''),
    strings('legal.adviser.licence.number', {'number': isolated('${licence['number'] ?? ''}')}),
    if (licence['valid_until'] case final until?)
      strings('legal.portal.sign.until', {'date': isolated(formatsOf(context).date('$until'))}),
  ]);
}

/// Everything an answer says beside the verdict: the remarks, and the version they are about.
Json _about(Json review, Json answers) => {
  'remarks': switch ('${answers['remarks'] ?? ''}'.trim()) {
    '' => null,
    final words => words,
  },
  // Where it has moved on since the page was opened, the server says so and keeps nothing.
  'seen': mapOf(review['versions'])['now'],
};

/// An opinion about a record, which signs nothing.
Widget verdictSheet(BuildContext page, Desk desk, Json review) {
  final strings = Strings.of(page);
  String t(String key) => strings('legal.portal.review.$key');
  final signed = review['needs_a_signature'] == true;

  return FormSheet(
    title: t('yourAnswer'),
    about: isolated(subjectName(strings, review['subject'])),
    action: t('send'),
    asks: (answers) => [
      FormAsk.own(
        'verdict',
        t('verdicts'),
        (value, onChanged, error) => AnswerInSight(
          label: t('verdicts'),
          choices: [
            for (final one in ['reviewed', 'queried', if (!signed) 'accepted'])
              (one, t('verdict.$one'), t('means.$one')),
          ],
          value: value,
          onChanged: onChanged,
          hint: signed ? t('signedApart') : null,
          error: error,
        ),
        required: true,
      ),
      FormAsk.words(
        'remarks',
        t('remarks'),
        hint: t(answers['verdict'] == 'queried' ? 'sayWhat' : 'remarksHint'),
        lines: 4,
        required: answers['verdict'] == 'queried',
      ),
    ],
    send: (answers) async {
      await portalOf(desk).answer(idOf(review['id']), 'verdict', {
        'verdict': answers['verdict'],
        ..._about(review, answers),
      });
      if (page.mounted) sayDone(page, t('said'));

      return true;
    },
  );
}

/// Puts the adviser's name under a version of a rule or under one file, on the licence it rests on.
Widget signSheet(BuildContext page, Desk desk, Json review) {
  final strings = Strings.of(page);
  final kind = '${mapOf(review['subject'])['kind']}';
  final licence = mapOrNull(mapOf(review['meta'])['signs_as']);
  String t(String key) => strings('legal.portal.review.$key');

  return FormSheet(
    title: t('sign.$kind'),
    body: '${t('means.signed')} ${t('signNote')}',
    action: t('signIt'),
    head: [
      Tile(
        title: isolated(subjectName(strings, review['subject'])),
        about: subjectLine(page, review['subject']),
        rank: Rank.lead,
        child: Builder(
          builder: (context) => licence == null
              ? const SizedBox.shrink()
              : ProseText(
                  strings('legal.adviser.signedAs', {'as': licenceLine(page, licence)}),
                  style: context.type.titleSmall,
                ),
        ),
      ),
    ],
    asks: (_) => [FormAsk.words('remarks', t('remarks'), hint: t('remarksHint'), lines: 4)],
    send: (answers) async {
      await portalOf(desk).answer(
        idOf(review['id']),
        kind == 'report' ? 'report-approval' : 'rule-signature',
        _about(review, answers),
      );
      if (page.mounted) sayDone(page, t('said'));

      return true;
    },
  );
}

/// Asks the business for work to be done, or for a paper or a figure that is missing. [about] is the
/// record it came up over.
Widget askForSheet(BuildContext page, Desk desk, {Json? about}) {
  final strings = Strings.of(page);
  String t(String key, [Json? args]) => strings('legal.portal.ask.$key', args);

  return ReadySheet<Json>(
    load: portalOf(desk).show,
    builder: (context, start) => AskSheet(
      title: t('title'),
      body: about == null ? t('body') : t('about', {'what': named(subjectName(strings, about))}),
      action: t('act'),
      // Left alone it goes to whoever engaged them, and no closing waits for it.
      mayWait: const {'asked_of', 'closing_period_id'},
      asks: (_) => [
        FormAsk.choice(
          'kind',
          t('kind'),
          offered(strings, mapOf(start['meta'])['request_kinds']),
          required: true,
        ),
        FormAsk.words('title', t('what'), hint: t('whatHint'), required: true),
        FormAsk.words('detail', t('detail'), lines: 3),
        FormAsk.day('needed_on', t('neededOn'), from: dayIn(today()), to: dayIn(start['until'])),
        pickAsk(
          'asked_of',
          t('of'),
          hint: t('ofHint'),
          choices: [
            for (final one in rowsOf(start['contacts']))
              ('${one['id']}', isolated('${one['name']}'), null),
          ],
        ),
        // The closings of the books, where the engagement opens those: one can be made to wait for the
        // answer.
        if (rowsOf(start['closings']) case final closings when closings.isNotEmpty)
          pickAsk(
            'closing_period_id',
            t('closing'),
            hint: t('closingHint'),
            choices: [
              for (final one in closings)
                (
                  '${one['id']}',
                  isolated(saidOf(strings, one['name']) ?? '${one['id']}'),
                  saidOf(strings, one['books']),
                ),
            ],
          ),
      ],
      send: (body) async {
        await portalOf(desk).ask({
          ...body,
          if (about != null) ...{'subject_kind': about['kind'], 'subject_id': about['id']},
        });
        if (page.mounted) sayDone(page, t('said'));

        return true;
      },
    ),
  );
}

/// A note of the adviser's own. Who else reads it depends on how it is marked.
Widget ownNoteSheet(BuildContext page, Desk desk, Json meta) => noteSheet(
  Strings.of(page),
  mayMark: meta['may_mark'] == true,
  markMeans: saidIn(Strings.of(page), meta['privileged_notes']),
  send: portalOf(desk).write,
);

/// Brings a paper in. The business keeps it, and says itself what kind of paper it is.
Widget bringSheet(BuildContext page, Desk desk, Json meta) {
  final strings = Strings.of(page);
  final largest = (meta['max_bytes'] as num?)?.toInt();
  final formats = formatsOf(page);
  String t(String key, [Json? args]) => strings('legal.portal.papers.$key', args);

  return FormSheet(
    title: t('bring'),
    body: t('bringBody', {'size': isolated(formats.fileSize(largest))}),
    action: t('bring'),
    doing: strings('legal.document.upload.saving'),
    asks: (_) => [
      FormAsk.file(
        'file',
        strings('legal.document.upload.file'),
        [for (final kind in listOf(meta['accepted_extensions'])) '$kind'],
        hint: formats.list([
          for (final kind in listOf(meta['accepted_extensions'])) '$kind'.toUpperCase(),
        ]),
      ),
      FormAsk.words('title', t('name'), hint: t('nameHint')),
    ],
    wrong: (name, answers) => switch ((name, answers['file'])) {
      ('file', null) => strings('legal.document.upload.none'),
      ('file', final ChosenFile chosen) when largest != null && chosen.bytes > largest => strings(
        'legal.document.upload.tooLarge',
      ),
      _ => null,
    },
    send: (answers) async {
      final again = await portalOf(desk)
          .bring(answers['file'] as ChosenFile, {'title': answers['title']});
      if (page.mounted) sayDone(page, t(again ? 'again' : 'said'));

      return true;
    },
  );
}
