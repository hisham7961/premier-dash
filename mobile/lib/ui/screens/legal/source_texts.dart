/// The texts on record of one source: which days each covers, how it was held against the original, and what may be done
/// about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart';

/// One that was accepted is never edited. A later text is recorded beside it and replaces it.
class SourceTexts extends StatelessWidget {
  const SourceTexts({
    super.key,
    required this.desk,
    required this.source,
    required this.meta,
    required this.done,
    this.grip,
  });

  final Desk desk;
  final Json source;
  final Json meta;
  final Cuts? grip;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
    final texts = rowsOf(source['versions']);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Semantics(header: true, child: Headline(w('texts')))),
          if (texts.isEmpty) ProseText(w('textsNone')),
          for (final (at, text) in texts.indexed) _text(context, strings, text, isFirst: at == 0),
          if (desk.keepsSources)
            ActRow([
              RecordAct.asking(w('recordText'), () => _recordSheet(strings, texts)),
            ], done: done),
        ],
      ),
    );
  }

  /// The latest stands open, and so does one that waits for somebody.
  Widget _text(BuildContext context, Strings strings, Json text, {required bool isFirst}) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
    final said = mapOf(text['worded']);
    final request = mapOrNull(text['request']);
    final label = '${text['version_label']}';
    final isOpen = const {'draft', 'pending_review'}.contains(text['status']);
    final comparison = mapOrNull(text['comparison']);

    return FoldRow(
      name: isolated(label),
      isOpen: isFirst || isOpen,
      about: together(strings, [
        if (text['article_section'] case final String article) isolated(article),
        daysCovered(strings, text['effective_from'], text['effective_to']),
      ]).ifAny,
      // That it was accepted is what a text on record is.
      state: text['status'] == 'accepted'
          ? null
          : NewsMark(
              saidOf(strings, said['status']) ?? '',
              news: switch (text['status']) {
                'rejected' => News.critical,
                _ when isOpen => News.watch,
                _ => News.calm,
              },
            ),
      within: (context) {
        final small = context.type.bodySmall;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ProseText(
              together(strings, [
                if (text['status'] == 'accepted') saidOf(strings, said['status']),
                // How it was compared is a sentence of its own that may begin with a name; the state alone goes on small.
                comparison == null
                    ? amidLine(howChecked(strings, text))
                    : howChecked(strings, text),
              ]),
              style: small,
            ),
            if (text['published_on'] case final String day) LabelledDay(w('publishedOn'), day),
            if (comparison?['note'] case final String differs)
              Text(isolated(differs), style: context.type.bodyMedium),
            if (comparison?['compared_with_url'] case final String url)
              // An address is held to be copied, and runs from left to right in either language.
              Directionality(
                textDirection: TextDirection.ltr,
                child: SelectableText(url, style: small),
              ),
            if (picturesIn(strings, text) case final missing?) ProseText(missing, style: small),
            if (text['original_text'] == null)
              if (text['evidence_reference'] case final String where)
                Text(isolated(where), style: small),
            if (request != null)
              ProseText(
                w('requestOpen', {
                  'name': named(request['asked_by']),
                  'date': isolated(formatsOf(context).date(request['asked_at'] as String?)),
                }),
                style: small,
              ),
            ActRow(_actsOn(context, strings, text, label), done: done),
          ],
        );
      },
    );
  }

  List<RecordAct> _actsOn(BuildContext context, Strings strings, Json text, String label) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
    final words = text['original_text'];
    final beside = besideTheWords(strings, text);
    final name = {'name': named(label)};

    RecordAct decide(
      String act,
      String says,
      List<FormAsk> asks, {
      required String title,
      String? body,
      bool quiet = false,
      bool danger = false,
    }) => RecordAct.asking(
      says,
      () => FormSheet(
        title: title,
        body: body,
        action: says,
        danger: danger,
        asks: (_) => asks,
        send: (answers) => desk.law
            .decideText(
              idOf(source['id']),
              idOf(text['id']),
              act,
              filledIn([for (final ask in asks) ask.name], answers),
            )
            .then((_) => true),
      ),
      quiet: quiet,
    );

    final note = FormAsk.words('note', w('note'), lines: 3);

    return [
      if (words is String || beside.isNotEmpty)
        RecordAct(w('read'), () async {
          await openPage<void>(
            context,
            TextScreen(
              title: label,
              facts: [
                isolated(nameOf(strings, source) ?? ''),
                daysCovered(strings, text['effective_from'], text['effective_to']),
                howChecked(strings, text),
              ],
              parts: beside,
              load: () async => {
                'words': words,
                'picture_pages': text['picture_pages'],
                if (text['confidence'] case final sure?)
                  'note': w('readBySoSure', {'sure': isolated('${sureness(sure)}%')}),
              },
            ),
          );

          return null;
        }, quiet: true),
      // A text that was refused or taken back is used for nothing, so nobody has to compare it.
      if (desk.keepsSources && !const {'rejected', 'withdrawn'}.contains(text['status']))
        RecordAct.asking(
          w('compare'),
          () => _compareSheet(strings, text, name),
          quiet: text['is_verified'] == true,
        ),
      if (desk.decidesOnTexts)
        ...switch (text['status']) {
          'draft' || 'pending_review' => [
            decide(
              'accept',
              w('accept'),
              [
                FormAsk.words(
                  'qualification',
                  w('qualification'),
                  hint: w('qualificationHint'),
                  required: true,
                ),
                note,
              ],
              title: w('acceptOf', name),
              body: w('acceptBody'),
            ),
            decide('reject', w('reject'), [note], title: w('rejectOf', name), quiet: true),
          ],
          'accepted' => [
            decide(
              'withdraw',
              w('withdraw'),
              [FormAsk.words('reason', w('why'), required: true, lines: 3)],
              title: w('withdrawOf', name),
              body: w('withdrawBody'),
              quiet: true,
              danger: true,
            ),
          ],
          _ => const [],
        },
    ];
  }

  /// How a text came out beside the original. It puts nothing in force, and no rule enters into
  /// force before somebody has said it.
  FormSheet _compareSheet(Strings strings, Json text, Map<String, String> name) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
    List<FormAsk> asks(Json answers) =>
        comparisonAsks(strings, answers, authoritative: source['is_authoritative'] == true);

    return FormSheet(
      title: w('compareOf', name),
      body: w('compareBody'),
      action: w('keepComparison'),
      asks: asks,
      send: (answers) => desk.law
          .compare(
            idOf(source['id']),
            idOf(text['id']),
            filledIn([for (final ask in asks(answers)) ask.name], answers),
          )
          .then((_) => w('comparisonKept')),
    );
  }

  FormSheet _recordSheet(Strings strings, List<Json> texts) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
    List<FormAsk> asks(Json answers) => textAsks(
      strings,
      answers,
      mayCopy: source['text_is_permitted'] == true,
      authoritative: source['is_authoritative'] == true,
      states: meta['verification_states'],
      kinds: meta['version_kinds'],
      earlier: [
        for (final text in texts)
          if (text['status'] == 'accepted') text,
      ],
    );

    return FormSheet(
      title: w('recordText'),
      action: w('recordText'),
      held: {
        'change_kind': firstCode(meta['version_kinds']),
        'verification_state': firstCode(meta['verification_states']),
      },
      asks: asks,
      mayWait: textMayWait,
      send: (answers) => desk.law
          .recordText(idOf(source['id']), textBody(asks(answers), answers))
          .then((_) => w('recorded')),
    );
  }
}
