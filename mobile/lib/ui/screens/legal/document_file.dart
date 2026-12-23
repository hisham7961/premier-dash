/// The file of a paper: its versions, how long it is kept, what became of it and who opened it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/page_certainty.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'document_rows.dart';
import 'paper_pieces.dart';
import 'document_part.dart';
import 'document_screen.dart';
import 'redacted_copy_screen.dart';

class PaperFile extends PaperPart {
  PaperFile(super.page) : super.of();

  ({String title, String? said, List<Widget> children}) versions() {
    final versions = rowsOf(paper['version_chain']).reversed.toList();
    String name(Json version) => w('versions.name', {'n': version['version']});

    return (
      title: w('versions.title'),
      said: name(paper),
      children: [
        for (final version in versions)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 7),
            child: FigureRow(
              start: version['id'] == paper['id']
                  ? Text('${name(version)}. ${w('versions.open')}.', style: textTheme.titleMedium)
                  : LinkText(
                      name(version),
                      onTap: () => openPage<void>(
                        context,
                        DocumentScreen(desk: desk, id: idOf(version['id'])),
                      ),
                    ),
              end: ProseText(
                w('versions.added', {'date': dayOf(version['recorded_at'])}),
                style: textTheme.bodySmall,
              ),
            ),
          ),
      ],
    );
  }

  /// Another copy can be made of it: the reader may have the file, there is one, and they file papers.
  bool get mayBeRedacted => paper['may_be_redacted'] == true && RedactedCopyScreen.isFor(desk);

  /// The copies made of it with words taken out, and making another.
  ({String title, String? said, List<Widget> children}) redactedCopies() => (
    title: strings('legal.redaction.copies'),
    said: null,
    children: [
      if (listOf(paper['redacted_copies']).isEmpty) line(strings('legal.redaction.noCopies')),
      for (final copy in rowsOf(paper['redacted_copies']))
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 7),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              LinkText(
                titleOf(strings, copy) ?? w('nameWithheld'),
                onTap: () =>
                    openPage<void>(context, DocumentScreen(desk: desk, id: idOf(copy['id']))),
              ),
              ProseText(
                strings('legal.redaction.madeOn', {'date': dayOf(copy['made_at'])}),
                style: textTheme.bodySmall,
              ),
            ],
          ),
        ),
      if (mayBeRedacted) ...[
        const SizedBox(height: 10),
        ActRow([
          RecordAct(strings('legal.redaction.makeOne'), () async {
            await openPage<void>(context, RedactedCopyScreen(desk: desk, id: id));

            return true;
          }),
        ]),
      ],
    ],
  );

  /// What each hold that has ended was for, and what ended it. That a reason is withheld is said
  /// once.
  List<Widget> _pastHolds() {
    final past = rowsOf(paper['past_holds']);

    return [
      if (past.isNotEmpty) ...[
        const SizedBox(height: 14),
        Text(
          w('keep.pastHolds'),
          style: textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
        ),
      ],
      for (final hold in past) ...[
        const SizedBox(height: 8),
        Text(
          w('keep.heldFrom', {
            'from': dayOf(mapOf(hold['placed'])['at']),
            'to': dayOf(hold['ended_at']),
          }),
          style: textTheme.bodyMedium?.copyWith(color: textTheme.bodyLarge?.color),
        ),
        if (mapOf(hold['placed']) case final placed)
          line(
            whoDecided(switch (placed) {
              {'reason_withheld': true} => 'heldByOnly',
              {'reason': String _} => 'heldBy',
              _ => 'placedOnly',
            }, placed),
          ),
        line(switch (mapOrNull(hold['lifted'])) {
          null => w('keep.replaced'),
          final lifted => whoDecided(lifted['reason'] == null ? 'liftedOnly' : 'liftedBy', lifted),
        }),
      ],
    ];
  }

  /// How long the file is kept, and the hold that stops anything from removing it. Both cost an
  /// authority of their own; a reader without it is told where things stand.
  ({String title, String? said, List<Widget> children}) keeping() {
    final held = paper['legal_hold'] == true;
    final until = paper['retain_until'];
    final waits = paper['removal_waits_for'];
    final kept = gone
        ? w('keep.removed', {'date': dayOf(paper['bytes_discarded_at'])})
        : until != null
        ? w(waits != null ? 'keep.waits.$waits' : 'keep.until', {'date': dayOf(until)})
        : w('keep.none');

    FormSheet why(String act, {String? body, required Json Function(String reason) payload}) =>
        reasonSheet(
          strings,
          title: w('keep.$act'),
          body: body,
          send: (reason) => onPaper(act == 'retire' ? 'retirement' : 'hold', payload(reason)),
        );

    return (
      title: w('keep.title'),
      said: held ? w('keep.held', {'date': dayOf(paper['legal_hold_at'])}) : kept,
      children: [
        if (held) ...[
          line(
            w(paper['legal_hold_reason_withheld'] == true ? 'keep.heldByOnly' : 'keep.heldBy', {
              'who': named(paper['legal_hold_by']),
              'reason': named(paper['legal_hold_reason']),
            }),
          ),
          const SizedBox(height: 6),
          line(kept),
        ],
        ..._pastHolds(),
        const SizedBox(height: 10),
        ActRow([
          if (desk.mayKeep) ...[
            if (held || !gone)
              RecordAct.asking(
                w(held ? 'keep.lift' : 'keep.hold'),
                () => why(
                  held ? 'lift' : 'hold',
                  // Lifting it can cost the file the same night, which has to be said before.
                  body: waits == 'hold' ? w('keep.liftBody', {'date': dayOf(until)}) : null,
                  payload: (reason) => {'legal_hold': !held, 'reason': reason},
                ),
              ),
            if (!gone) ...[
              RecordAct.asking(
                w('keep.set'),
                () => daySheet(
                  strings,
                  title: w('keep.title'),
                  label: w('keep.date'),
                  day: until,
                  ahead: true,
                  send: (day) => onPaper('retention', {'retain_until': day}),
                ),
              ),
              if (until != null)
                RecordAct(
                  w('keep.clear'),
                  () => onPaper('retention', {'retain_until': null}),
                  quiet: true,
                ),
            ],
          ],
          if (desk.mayFile && active)
            RecordAct.asking(
              w('keep.retire'),
              () => why(
                'retire',
                body: w('keep.retireBody'),
                payload: (reason) => {'reason': reason},
              ),
              quiet: true,
            ),
        ]),
      ],
    );
  }

  /// The file itself: what became of it, whether it was scanned, and how a reader can tell that the
  /// copy they were handed is the one that was filed.
  ({String title, String? said, List<Widget> children}) about() {
    final reading = rowsOf(paper['readings']).firstOrNull;
    final reader = reading?['recogniser'] ?? reading?['reader'];
    final same = rowsOf(paper['same_file_as']);
    // A file the malware scan holds is what the note at the top of the page is about.
    final shut = isShut(paper);
    final recognition = mapOrNull(file?['recognition']);
    // Something looked for words in it and proposes what it found. The words of a draft were there
    // before its paper.
    final wasRead = draft == null;
    final proposes = wasRead && file?['readable'] == true;
    final sentences = file == null
        ? [w('about.none')]
        : [
            // Words that came out of a picture are announced at the top of the page.
            if (proposes && recognition == null) '${file!['sentence']}',
            if (proposes && listOf(paper['values']).isEmpty) w('values.none'),
            for (final remark in listOf(file!['remarks'])) '$remark',
            if (!shut) ?mapOrNull(file!['scan'])?['sentence'] as String?,
          ];

    return (
      title: w('about.title'),
      said: w('file.${fileKey(paper)}'),
      children: [
        for (final sentence in sentences)
          Padding(padding: const EdgeInsets.only(bottom: 6), child: line(sentence)),
        if (paperChips(context, paper) case final chips when chips.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 6),
            child: Wrap(spacing: 6, runSpacing: 6, children: chips),
          ),
        if (file != null) ...[
          Fact(
            w('about.name'),
            paper['masked'] == true ? w('file.withheld') : isolated('${paper['original_name']}'),
            quiet: paper['masked'] == true,
          ),
          if (paper['bytes'] case final num bytes)
            Fact(w('about.size'), isolated(formatsOf(context).fileSize(bytes.toInt()))),
          if (reading?['pages'] case final num pages)
            Fact(w('about.pages'), formatsOf(context).count(pages)),
          if (reader != null && wasRead)
            Fact(
              w('about.readBy'),
              w('about.reader', {
                'name': named(reader),
                'version': reading?['recogniser_version'] ?? reading?['reader_version'] ?? '',
              }),
            ),
          if (reading != null && wasRead) Fact(w('about.readAt'), dayOf(reading['read_at'])),
          // A file that was removed is not stored in any way.
          if (paper['encrypted_at_rest'] case final bool sealed)
            Fact(w('about.storage'), w(sealed ? 'about.sealed' : 'about.unsealed')),
          if (paper['sha256'] case final String sum) _Fingerprint(strings, sum),
          if (recognition != null) PageCertainty(recognition),
        ],
        if (same.isNotEmpty) ...[
          const SizedBox(height: 6),
          line(w('about.same')),
          for (final other in same)
            LinkText(
              titleOf(strings, other) ?? w('nameWithheld'),
              onTap: () =>
                  openPage<void>(context, DocumentScreen(desk: desk, id: idOf(other['id']))),
            ),
        ],
        if (desk.mayFile &&
            paper['bytes_available'] == true &&
            !shut &&
            wasRead &&
            file?['state'] != 'waiting') ...[
          const SizedBox(height: 10),
          ActRow([RecordAct(w('about.again'), () => onPaper('readings'))]),
        ],
      ],
    );
  }

  ({String title, String? said, List<Widget> children}) history() {
    String did(Json row) => strings.or(
      'legal.document.history.${'${row['action']}'.split('.').last}',
      w('history.other'),
    );

    return (
      title: w('history.title'),
      said: null,
      children: [
        for (final row in rowsOf(paper['access_history']))
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  did(row),
                  style: textTheme.bodyMedium?.copyWith(color: textTheme.bodyLarge?.color),
                ),
                FigureRow(
                  start: Text(isolated('${row['actor'] ?? ''}'), style: textTheme.bodySmall),
                  end: Text(
                    isolated(formatsOf(context).dateTime('${row['at']}')),
                    style: textTheme.bodySmall,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// The sum that says a copy is the file that was filed, to compare or to take away.
class _Fingerprint extends StatelessWidget {
  const _Fingerprint(this.strings, this.sum);

  final Strings strings;
  final String sum;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Text(
            strings('legal.document.about.fingerprint', {'name': isolated('SHA-256')}),
            style: theme.textTheme.bodyMedium,
          ),
          SelectableText(
            sum,
            textDirection: TextDirection.ltr,
            style: theme.textTheme.bodySmall?.copyWith(
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}
