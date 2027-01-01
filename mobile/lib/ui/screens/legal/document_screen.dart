/// One paper: whether it still holds, what waits for a person in it, what it says and in which words, and what became of its
/// file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'compliance_paper.dart' show recordContract;
import 'document_acts.dart';
import 'document_file.dart';
import 'document_lead.dart';
import 'document_part.dart';
import 'document_readings.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

class DocumentScreen extends StatelessWidget {
  const DocumentScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<PaperWords>(
      title: strings('legal.document.title'),
      load: () => desk.papers.document(id),
      words: () => PaperWords.of(desk),
      open: (id) => DocumentScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.document.notFoundTitle'),
        body: strings('legal.document.notFoundBody'),
      ),
      regions: (context, paper, words) => _Paper(context, desk, paper, words).parts,
    );
  }
}

/// The parts of the page, in the order somebody reads them: how it stands with what waits for a person gripping into it, what
/// was read from it, what it belongs to, and what is seldom looked for folded away at the end.
class _Paper extends PaperPart {
  _Paper(super.context, super.desk, super.paper, super.words);

  List<Widget> get parts {
    final values = rowsOf(paper['values']);
    final clauses = rowsOf(paper['clauses']);
    final readings = PaperReadings(this);
    final onFile = PaperFile(this);
    final rests = mapOf(paper['relied_on_for']);
    final (uses, withheld) = (rowsOf(rests['entries']), (rests['withheld'] as num?)?.toInt() ?? 0);
    final waiting = readings.waiting;
    final isUnrecorded = _unrecorded(uses);
    // Where nothing waits to be checked, a contract nobody follows is what waits, and else what is recorded of the paper.
    final asksToFollow = waiting.isEmpty && isUnrecorded && desk.mayOblige;
    final lead = PaperLead(this);

    final next = <Widget>[
      if (values.isNotEmpty) ?readings.values(values, but: waiting.firstOrNull),
      // One that is privileged is given to no assistant, and a draft is no contract yet.
      if (clauses.isNotEmpty) readings.clauses(clauses, but: waiting.firstOrNull),
      if (waiting.isNotEmpty || asksToFollow) _details(null),
      if (uses.isNotEmpty || withheld > 0 || (isUnrecorded && !asksToFollow))
        _restsOn(uses, withheld, isUnrecorded: isUnrecorded && !asksToFollow),
      if (rowsOf(paper['links']).isNotEmpty) _links(),
      FoldedParts([
        if (rowsOf(paper['links']).isEmpty)
          (title: w('links.title'), said: w('links.none'), children: _link()),
        if (listOf(paper['version_chain']).length > 1) onFile.versions(),
        if (onFile.mayBeRedacted || listOf(paper['redacted_copies']).isNotEmpty)
          onFile.redactedCopies(),
        onFile.keeping(),
        onFile.about(),
        if (listOf(paper['access_history']).isNotEmpty) onFile.history(),
      ]),
    ];

    return [
      Following(
        going: file?['state'] == 'waiting',
        pause: Following.whileAFileWaits,
        again: (context) => RecordPage.of(context).again(),
        child: HeldTogether(
          above: lead.build,
          below: (grip) => waiting.isNotEmpty
              ? readings.first(waiting.first, grip)
              : asksToFollow
              ? _follow(grip)
              : _details(grip),
          beneath: [...next.take(1)],
        ),
      ),
      ...next.skip(1),
    ];
  }

  /// What is recorded of it. What nobody recorded is named together at the end and takes no line each.
  Widget _details(Cuts? grip) {
    final isMasked = paper['masked'] == true;
    final reference = paper['reference'];
    final mayEnd = words.mayEnd(paper);
    final known = <(String, String?)>[
      // Of a paper with no day of its own the kind leads the page already.
      if (mayEnd ||
          !active ||
          paper['issued_on'] != null ||
          paper['classification_is_suggested'] == true)
        (w('kind'), words.kindOf(strings, paper)),
      (
        w('field.reference'),
        reference == null ? null : (isMasked ? w('file.withheld') : isolated('$reference')),
      ),
      // The day the page leads with is said there, and the end day besides under its line of time.
      if (paper['issued_on'] == null || mayEnd || !active)
        (w('field.issued'), _day(paper['issued_on'])),
      if (paper['expires_on'] != null && !(active && mayEnd))
        (w('field.ends'), _day(paper['expires_on'])),
      (w('field.country'), _name(paper['jurisdiction'])),
      (w('authority'), _name(paper['authority'])),
    ];
    final unknown = [
      for (final (name, said) in known)
        if (said == null) name,
    ];

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          BesideGrip(grip, child: Headline(w('details'))),
          Pairs([
            for (final (name, said) in known)
              if (said != null) (name, said),
            if (unknown.isNotEmpty)
              (
                w('field.notRecorded'),
                formatsOf(context)
                    .list([for (final (at, one) in unknown.indexed) at == 0 ? one : amidLine(one)]),
              ),
          ]),
          // What a draft is called is changed in the draft, and its paper follows it.
          if (desk.mayFile && !isMasked && draft == null)
            ActRow([RecordAct.asking(w('edit'), () => detailsSheet(strings, desk, words, paper))]),
        ],
      ),
    );
  }

  String? _day(Object? value) => value == null ? null : dayOf(value);

  String? _name(Object? thing) => switch (nameOf(strings, thing)) {
    final name? => isolated(name),
    null => null,
  };

  /// A contract nobody has recorded, on the signal: its days and duties are followed from its entry on the register.
  Widget _follow(Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.folder.nextStep'))),
          ProseText(w('contract.unrecorded'), style: context.type.bodyLarge),
          ActRow([
            RecordAct(w('contract.record'), () => recordContract(context, desk, id), primary: true),
          ]),
        ],
      ),
    ),
  );

  Widget _links() => RowPanel(
    title: w('links.title'),
    foot: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: _link()),
    children: [
      for (final link in rowsOf(paper['links']))
        EntryRow(
          name: _named(link),
          about: [
            w('linkKind.${link['kind']}'),
            for (final more in [besides(context, link['detail']), link['note']].nonNulls)
              isolated('$more'),
          ].join('\n'),
          onTap: _into(link['page']),
          beneath: !desk.mayFile
              ? null
              : ActRow([
                  RecordAct(
                    w('links.remove'),
                    () => desk.papers.unlink(id, idOf(link['id'])),
                    quiet: true,
                  ),
                ]),
        ),
    ],
  );

  /// Linking it to another record, and the rooms it was laid out in.
  List<Widget> _link() {
    // Nothing for whoever does not look after the rooms, and a draft is shown to nobody outside.
    final rooms = draft != null
        ? null
        : legalLink(
            context,
            '/legal/data-room?entity=${desk.entityId}&document=$id',
            auth: desk.auth,
            filters: desk.filters,
          );

    return [
      if (desk.mayFile)
        ActRow([
          RecordAct.asking(w('links.add'), () => LinkSheet(desk: desk, words: words, paper: paper)),
        ]),
      if (rooms != null) EntryRow(name: strings('legal.room.withThis'), goesOn: true, onTap: rooms),
    ];
  }

  /// A contract's days and duties are followed from its entry on the register of contracts, so one
  /// nobody has recorded there says so.
  bool _unrecorded(List<Json> uses) =>
      paper['classification'] == 'contract' &&
      active &&
      uses.every((use) => use['record_kind'] != 'contract');

  /// Replacing a paper leaves whatever was judged on it standing on the old text, so what rests on
  /// any of its versions is here. A part this account may not open is counted and not named.
  Widget _restsOn(List<Json> uses, int withheld, {required bool isUnrecorded}) => RowPanel(
    title: w('restsOn.title'),
    children: [
      if (isUnrecorded) ...[
        line(w('contract.unrecorded')),
        if (desk.mayOblige)
          ActRow([RecordAct(w('contract.record'), () => recordContract(context, desk, id))]),
      ],
      for (final use in uses)
        EntryRow(
          name: together(strings, [
            named(inLanguage(strings, use['title'], use['title_ar'])),
            named(use['period']),
          ]),
          about: [
            together(strings, [
              inLanguage(strings, use['sort'], use['sort_ar']),
              inLanguage(strings, use['area'], use['area_ar']),
            ]),
            if (use['on'] case final String on)
              strings('legal.compliance.evidence.addedOn', {'date': dayOf(on)}),
            if (use['accepted'] == false) w('restsOn.waiting'),
          ].join('\n'),
          beneath: use['document_id'] != id && use['version'] != null
              ? NewsMark(w('restsOn.otherVersion', {'n': use['version']}), news: News.watch)
              : null,
          onTap: _into(use['page']),
        ),
      if (withheld > 0) line(strings.plural('legal.document.restsOn.withheld', withheld)),
    ],
  );

  VoidCallback? _into(Object? page) =>
      legalLink(context, page as String?, auth: desk.auth, filters: desk.filters);

  String _named(Json record) => switch (titleOf(strings, record)) {
    final name? => isolated(name),
    null => w('links.withheld'),
  };
}
