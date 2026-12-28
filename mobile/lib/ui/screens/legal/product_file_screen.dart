/// One product in one market, for one of our entities: how it stands, what the market asks, and
/// everything on file to show for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FactRow, StateChip;
import 'dated_records.dart' show periodOf;
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_parts.dart' show CaseWork;
import 'product_class_acts.dart';
import 'product_file_acts.dart';
import 'product_markets_screen.dart';
import 'product_trade.dart';

class ProductFileScreen extends StatelessWidget {
  const ProductFileScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.products.title'),
      load: () => ProductFilesRepository(auth.api).file(id),
      words: () async => true,
      notFound: (
        title: strings('legal.products.file.missing'),
        body: strings('legal.products.file.missingWhy'),
      ),
      open: (id) => ProductFileScreen(auth: auth, filters: filters, id: id),
      regions: (context, file, _) {
        final acts = ProductFileActs(context, auth, file);
        final product = mapOf(file['product']);
        final market = nameOf(strings, file['market']) ?? '';

        return [
          RecordHead(
            title: strings('legal.products.file.title', {
              'product': named(product['name']),
              'market': market,
            }),
            lines: [
              strings('legal.products.file.as', {
                'role': strings('legal.products.role.${file['role']}'),
                'entity': named(file['legal_entity']),
              }),
            ],
          ),
          for (final limit in rowsOf(file['restrictions']))
            if (limit['in_force'] == true)
              NoteBox(
                tone: Urgency.warning,
                title: strings('legal.products.file.limitKind.${limit['kind']}'),
                lines: [named(inLanguage(strings, limit['summary'], limit['summary_ar']))],
              ),
          ?soldHere(context, file),
          _Standing(file, acts: acts),
          _Asks(file, acts: acts),
          if (acts.mayAssign || rowsOf(file['tasks']).isNotEmpty)
            CaseWork(
              strings('legal.products.file.work'),
              rowsOf(file['tasks']),
              auth: auth,
              add: acts.mayAssign ? acts.assign : null,
            ),
          FoldedParts([
            _classes(context, file, acts),
            _papers(context, file, acts),
            _people(context, file, acts),
            if (rowsOf(mapOf(file['site_certification'])['certificates']).isNotEmpty ||
                rowsOf(file['parties']).any((held) => held['site'] != null))
              _siteCertificates(context, file, acts),
            _label(context, file, acts),
            _claims(context, file, acts, auth: auth, filters: filters),
            _safety(context, file, acts),
            _limits(context, file, acts),
          ]),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: LinkText(
              strings('legal.products.file.allMarkets'),
              onTap: () => openPage<void>(
                context,
                ProductMarketsScreen(auth: auth, filters: filters, id: idOf(file['product_id'])),
              ),
            ),
          ),
        ];
      },
    );
  }
}

/// How it stands, why, and what the answer rests on.
class _Standing extends StatelessWidget {
  const _Standing(this.file, {required this.acts});

  final Json file;
  final ProductFileActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final status = mapOf(file['status']);
    final research = mapOf(file['research']);
    final classes = [
      for (final row in rowsOf(file['classifications']))
        if (row['standing'] == 'now') isolated('${row['scheme']} ${row['code']}'),
    ];
    final answer = 'legal.products.file.selling.${file['supports_selling']}';
    final open = (mapOf(file['requirements'])['outstanding'] as num?)?.toInt() ?? 0;
    final holder = file['parties_withheld'] == true && status['holder_is_recorded'] == true
        ? strings('legal.shared.withheld')
        : status['holder_name'] as String?;
    String said(String key) => strings('legal.products.file.$key');

    return StandingLead(
      label: strings('legal.products.file.standing'),
      standing: strings('legal.products.state.${status['status']}'),
      signal: standingSignal(status['status']),
      why: inLanguage(strings, status['reason'], status['reason_ar']),
      answer: [
        ProseText(
          file['supports_selling'] == 'not_yet' ? strings.plural(answer, open) : strings(answer),
          style: theme.textTheme.titleMedium,
        ),
      ],
      notes: [
        for (final caveat in rowsOf(status['caveats']))
          inLanguage(strings, caveat['text'], caveat['text_ar']) ?? '',
      ],
      facts: [
        if (holder != null) Fact(said('holder'), isolated(holder)),
        if (status['expires_on'] case final String on)
          Fact(said('until'), formatsOf(context).date(on)),
        Fact(
          said('class'),
          classes.isEmpty ? strings('legal.shared.notRecorded') : together(strings, classes),
          quiet: classes.isEmpty,
        ),
        Fact(
          said('research'),
          strings('legal.products.file.researchState.${research['state']}'),
          note: switch (inLanguage(strings, research['note'], research['note_ar'])) {
            final words? => named(words),
            null => null,
          },
        ),
        ...tradeFacts(context, file),
        ActRow([if (acts.mayWrite) RecordAct.asking(said('updateResearch'), acts.research)]),
      ],
    );
  }
}

/// What the approved rules of this market ask of the product, and what its file shows for each: what
/// is still open first.
class _Asks extends StatelessWidget {
  const _Asks(this.file, {required this.acts});

  final Json file;
  final ProductFileActs acts;

  /// Somebody is asked to see to it. What it is and what was found are proposed.
  Widget _assign(Strings strings, Json ask) {
    final title = [
      ?inLanguage(strings, ask['title'], ask['title_ar']),
      ?asksAbout(strings, ask),
    ].join(': ');
    final found = [
      ?inLanguage(strings, ask['finding_text'], ask['finding_text_ar']),
      ...whyOpen(strings, ask),
    ].join(' ');

    return acts.assign({'title': asTyped(title), 'detail': asTyped(found)});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asks = mapOf(file['requirements']);
    final open = (asks['outstanding'] as num?)?.toInt() ?? 0;
    final known = asks['researched'] == true;

    return Panel(
      title: strings('legal.products.file.asks'),
      note: !known
          ? null
          : open == 0
          ? strings('legal.products.file.asksDone')
          : strings.plural('legal.products.file.asksNote', open),
      rows: [
        if (!known) NothingYet(strings('legal.products.file.asksUnknown')),
        if (known)
          for (final ask in asksInOrder(asks['rows']))
            RecordRow(
              title: inLanguage(strings, ask['title'], ask['title_ar']) ?? '',
              end: StateChip(
                strings('legal.products.file.states.${ask['state']}'),
                requirementSignal(ask['state']),
              ),
              lines: [
                asksAbout(strings, ask),
                inLanguage(strings, ask['finding_text'], ask['finding_text_ar']),
                ...whyOpen(strings, ask),
              ],
              children: [
                if (acts.mayAssign && isOpen(ask))
                  ActRow([
                    RecordAct.asking(
                      strings('legal.products.file.assign'),
                      () => _assign(strings, ask),
                      quiet: true,
                    ),
                  ]),
              ],
            ),
        for (final scheme in schemesWithoutAClass(file))
          NothingYet(strings('legal.products.file.classAsked', {'scheme': named(scheme)})),
        for (final rule in rowsOf(asks['ambiguous']))
          NothingYet(strings('legal.products.file.contested', {'rules': named(rule['rule_key'])})),
      ],
    );
  }
}

typedef _Part = ({String title, String? said, List<Widget> children});

/// What of these somebody can be asked to renew, by its number, each with its day.
Map<int, Json> _endsOf(Json file, String what, ProductFileActs acts) =>
    acts.mayAssign ? endingSoon(file, what) : const {};

List<Widget> _divided(List<Widget> rows) => [
  for (final (index, row) in rows.indexed) ...[if (index > 0) const Divider(), row],
];

/// A row inside a folded part, which has its own edge already.
class _Row extends StatelessWidget {
  const _Row({required this.title, this.end, this.lines = const [], this.children = const []});

  final String title;
  final Widget? end;
  final List<String?> lines;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final name = ProseText(
      title,
      style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 9),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          if (end case final last?) FigureRow(start: name, end: last) else name,
          for (final line in lines.nonNulls)
            if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
          ...children,
        ],
      ),
    );
  }
}

/// How the market classes it, one class for each scheme on any day. What it was before stays, and so
/// does a class recorded by mistake, with what became of it in place of its days.
_Part _classes(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final classes = rowsOf(file['classifications']);
  final sheets = ProductClassActs(context, acts.auth, file);
  String said(String key) => strings('legal.products.file.$key');

  Widget one(Json row) {
    final counts = row['standing'] != 'put_right' && row['standing'] != 'taken_back';
    final since = switch (periodOf(context, row)) {
      '' => '${said('holds')}: ${strings('legal.shared.notRecorded')}',
      final period => period,
    };

    return _Row(
      title: isolated('${row['scheme']} ${row['code']}'),
      lines: [
        if (counts)
          since
        else if (row['standing'] == 'put_right')
          said('classPutRight')
        else if (row['taken_back_because'] == null)
          said('classTaken')
        else
          strings('legal.products.file.classTakenBecause', {
            'why': named(row['taken_back_because']),
          }),
        if (row['source'] != null) '${said('readIn')}: ${named(row['source'])}',
      ],
      children: [
        ActRow([
          if (acts.mayWrite && counts)
            RecordAct.asking(
              strings('legal.shared.correct'),
              () => sheets.correct(row),
              quiet: true,
            ),
          if (acts.mayWrite && counts && row['effective_to'] == null)
            RecordAct.asking(strings('legal.shared.end'), () => sheets.end(row), quiet: true),
        ]),
      ],
    );
  }

  return (
    title: said('classes'),
    said: recorded(strings, classes.length),
    children: [
      if (classes.isEmpty) ProseText(said('classesNone')),
      ..._divided([for (final row in classes) one(row)]),
      ActRow([if (acts.mayWrite) RecordAct.asking(said('addClass'), sheets.add)]),
    ],
  );
}

/// The registrations, licences and certificates kept for it here.
_Part _papers(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final papers = rowsOf(file['documents']);
  final ends = _endsOf(file, 'document', acts);
  String said(String key) => strings('legal.products.file.$key');

  Widget paper(Json row) {
    // An approval with no expiry on record has none recorded, which is not the same as having none.
    final until = switch (row['expires_on']) {
      final String on => '${said('expiresOn')} ${formats.date(on)}',
      _ when row['status'] == 'approved' => said('noExpiry'),
      _ => null,
    };
    final covers = switch (row['matches_the_current_version']) {
      'versions_agree' => said('coversThis'),
      'versions_differ' => said('coversOther'),
      'version_binding_unknown' => said('coversUnknown'),
      _ => null,
    };

    return _Row(
      title: strings('legal.products.file.paperKind.${row['kind']}'),
      end: StateChip(
        strings('legal.products.file.paperStatus.${row['status']}'),
        paperSignal(row['status']),
      ),
      lines: [
        together(strings, [named(row['number']), named(row['standard_reference'])]),
        inTurn([inLanguage(strings, row['authority'], row['authority_ar']), until]),
        if (covers != null) '${said('covers')}: $covers',
      ],
      children: [
        ActRow([
          if (acts.mayWrite)
            RecordAct.asking(said('changePaper'), () => acts.changePaper(row), quiet: true),
          if (ends[row['id']] case final end?)
            RecordAct.asking(
              said('assignRenewal'),
              () => acts.renew(end, row['number']),
              quiet: true,
            ),
        ]),
      ],
    );
  }

  return (
    title: said('papers'),
    said: recorded(strings, papers.length),
    children: [
      if (papers.isEmpty) ProseText(said('papersNone')),
      ..._divided([for (final row in papers) paper(row)]),
      ActRow([if (acts.mayWrite) RecordAct.asking(said('addPaper'), acts.addPaper)]),
    ],
  );
}

/// Who makes, brings in and answers for it here.
_Part _people(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final held = rowsOf(file['parties']);
  final ends = _endsOf(file, 'party', acts);
  String said(String key) => strings('legal.products.file.$key');

  Widget person(Json row) {
    final party = mapOf(row['party']);
    final site = mapOrNull(row['site']);
    final hidden = party['withheld'] == true;

    return _Row(
      title: strings('legal.products.role.${row['role']}'),
      lines: [
        if (!hidden) named(party['name']),
        countryName(strings, party['country_code']) ??
            (hidden ? strings('legal.shared.withheld') : null),
        if (site != null && site['withheld'] != true) '${said('site')}: ${named(site['name'])}',
        periodOf(context, row),
      ],
      children: [
        ActRow([
          if (acts.mayWrite && row['in_force'] == true && row['effective_to'] == null)
            RecordAct.asking(said('endRole'), () => acts.endRole(row), quiet: true),
          if (ends[row['id']] case final end?)
            RecordAct.asking(said('assignRenewal'), () => acts.renew(end), quiet: true),
        ]),
      ],
    );
  }

  return (
    title: said('people'),
    said: recorded(strings, held.length),
    children: [
      if (file['parties_withheld'] == true && held.isNotEmpty)
        ProseText(
          strings('legal.shared.namesWithheld'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      if (held.isEmpty) ProseText(said('peopleNone')),
      ..._divided([for (final row in held) person(row)]),
      ActRow([if (acts.mayWrite) RecordAct.asking(said('addParty'), acts.addParty)]),
    ],
  );
}

/// The certificates of the site it is made at that somebody read as reaching it.
_Part _siteCertificates(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final site = mapOf(file['site_certification']);
  final certificates = rowsOf(site['certificates']);
  final ends = _endsOf(file, 'site_certificate', acts);
  String said(String key) => strings('legal.products.file.$key');

  return (
    title: said('siteCertificates'),
    said: recorded(strings, certificates.length),
    children: [
      if (certificates.isEmpty)
        ProseText(inLanguage(strings, site['finding_text'], site['finding_text_ar']) ?? ''),
      ..._divided([
        for (final row in certificates)
          _Row(
            title: row['standard_reference'] == null
                ? strings('legal.products.parties.kind.${row['kind']}')
                : isolated('${row['standard_reference']}'),
            end: StateChip(
              strings(
                'legal.products.parties.${row['in_force'] == true ? 'inForce' : 'notInForce'}',
              ),
              row['in_force'] == true ? Signal.positive : Signal.danger,
            ),
            lines: [
              inTurn([
                named(row['number']),
                switch (row['expires_on']) {
                  final String on => '${said('expiresOn')} ${formats.date(on)}',
                  _ => said('noExpiry'),
                },
              ]),
              if (row['note'] != null) '${said('whatWasRead')}: ${named(row['note'])}',
            ],
            children: [
              if (ends[row['id']] case final end?)
                ActRow([
                  RecordAct.asking(
                    said('assignRenewal'),
                    () => acts.renew(end, row['number']),
                    quiet: true,
                  ),
                ]),
            ],
          ),
      ]),
      ActRow([if (acts.mayWrite) RecordAct.asking(said('coverCertificate'), acts.cover)]),
    ],
  );
}

/// The label as it is sold here: in which languages, what it shows, and what its review came to.
_Part _label(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final theme = Theme.of(context);
  final label = mapOf(file['label']);
  final faces = rowsOf(label['faces']);
  final reviewed = (label['reviewed_against'] as num?)?.toInt() ?? 0;
  String said(String key) => strings('legal.products.file.$key');

  String shows(Json face) => formatsOf(context).list([
    for (final element in listOf(face['elements'])) strings('legal.products.element.$element'),
  ]);

  return (
    title: said('label'),
    said: faces.isEmpty
        ? strings('legal.shared.nothingRecorded')
        : strings('legal.products.file.edition', {'n': label['edition']}),
    children: [
      if (faces.isEmpty)
        ProseText(said('labelNone'))
      else ...[
        ..._divided([
          for (final face in faces)
            _Row(
              title: languageName(strings, face['language']) ?? '',
              lines: [if (listOf(face['elements']).isNotEmpty) '${said('shows')}: ${shows(face)}'],
              children: [if (face['text'] case final String words) QuoteText(words)],
            ),
        ]),
        if (label['describes_the_current_formulation'] == false)
          ProseText(said('labelOld'), style: theme.textTheme.bodySmall),
        ProseText(
          reviewed > 0
              ? strings.plural('legal.products.file.labelReviewed', reviewed)
              : said('labelNoRule'),
          style: theme.textTheme.bodySmall,
        ),
      ],
      ActRow([if (acts.mayWrite) RecordAct.asking(said('addLabel'), acts.addLabel)]),
    ],
  );
}

/// What is claimed about it, and what this market makes of each claim. A verdict somebody proposed
/// is shown as a proposal, whoever or whatever proposed it: only one that was approved is the verdict.
_Part _claims(
  BuildContext context,
  Json file,
  ProductFileActs acts, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final strings = Strings.of(context);
  final theme = Theme.of(context);
  final claims = rowsOf(file['claims']);
  String said(String key) => strings('legal.products.file.$key');
  String verdict(Object? code) => strings('legal.products.file.verdict.$code');

  Widget offer(Json one) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        ProseText(
          strings('legal.products.file.suggestedVerdict', {'verdict': verdict(one['verdict'])}),
          style: theme.textTheme.labelLarge,
        ),
        for (final line in [
          if (one['provenance'] == 'ai_proposed') strings('legal.shared.suggested'),
          inLanguage(strings, one['rule_title'], one['rule_title_ar']),
          if (one['reasoning'] != null) named(one['reasoning']),
        ].nonNulls)
          ProseText(line, style: theme.textTheme.bodySmall),
        ApprovalStep(
          auth: auth,
          filters: filters,
          approval: mapOrNull(one['approval']),
          may: acts.mayDecide,
          ask: acts.askVerdict(one),
          carryOut: acts.approveVerdict(one),
          others: [if (acts.mayDecide) acts.rejectVerdict(one)],
        ),
      ],
    ),
  );

  return (
    title: said('claims'),
    said: recorded(strings, claims.length),
    children: [
      if (claims.isEmpty) ProseText(said('claimsNone')),
      ..._divided([
        for (final claim in claims)
          _Row(
            title: isolated(inLanguage(strings, claim['text'], claim['text_ar']) ?? ''),
            end: StateChip(verdict(claim['verdict']), verdictSignal(claim['verdict'])),
            lines: [
              if (mapOrNull(claim['in_force']) case final held?) ...[
                inLanguage(strings, held['rule_title'], held['rule_title_ar']),
                if (held['reasoning'] != null) named(held['reasoning']),
              ],
            ],
            children: [
              for (final one in rowsOf(claim['suggested'])) offer(one),
              ActRow([
                if (acts.mayWrite && acts.claimRules && rowsOf(claim['suggested']).isEmpty)
                  RecordAct.asking(said('suggest'), () => acts.propose(claim), quiet: true),
              ]),
            ],
          ),
      ]),
      if (claims.isNotEmpty && !acts.claimRules)
        ProseText(said('suggestNoRule'), style: theme.textTheme.bodySmall),
    ],
  );
}

/// The kinds of safety evidence a market may ask for. All of them are listed whichever are on file:
/// the ones that are not are what somebody has to see.
_Part _safety(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final kinds = safetyInOrder(file['safety']);
  final ends = _endsOf(file, 'safety_document', acts);
  String said(String key) => strings('legal.products.file.$key');

  return (
    title: said('safety'),
    said: recorded(strings, kinds.where((row) => row['state'] != 'absent').length),
    children: [
      ..._divided([
        for (final row in kinds)
          _Row(
            title: strings('legal.products.file.safetyKind.${row['kind']}'),
            // One that is not on file and that no rule here asks for is nothing to act on.
            end: row['state'] == 'absent' && row['required_by'] == null
                ? Text(
                    strings('legal.products.file.safetyState.absent'),
                    style: Theme.of(context).textTheme.bodySmall,
                  )
                : StateChip(
                    strings('legal.products.file.safetyState.${row['state']}'),
                    safetySignal(row),
                  ),
            lines: [
              if (row['title'] != null) named(row['title']),
              if (row['required_by'] != null) said('required'),
              if (row['reviewed_by'] != null)
                strings('legal.products.file.reviewedSays', {
                  'who': named(row['reviewed_by']),
                  'on': formats.date('${row['reviewed_on']}'),
                }),
              if (row['review_due_on'] != null)
                strings('legal.products.file.nextReview', {
                  'on': formats.date('${row['review_due_on']}'),
                }),
            ],
            children: [
              if (ends[row['document_id']] case final end?)
                ActRow([
                  RecordAct.asking(said('assignReview'), () => acts.renew(end), quiet: true),
                ]),
            ],
          ),
      ]),
      ActRow([if (acts.mayWrite) RecordAct.asking(said('addSafety'), acts.addSafety)]),
    ],
  );
}

/// Every limit on bringing it in, with the rule it rests on, those that ended included.
_Part _limits(BuildContext context, Json file, ProductFileActs acts) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final limits = rowsOf(file['restrictions']);
  String said(String key) => strings('legal.products.file.$key');

  return (
    title: said('limits'),
    said: recorded(strings, limits.length),
    children: [
      if (limits.isEmpty) ProseText(said(acts.importRules ? 'limitsNone' : 'limitNoRule')),
      ..._divided([
        for (final row in limits)
          _Row(
            title: strings('legal.products.file.limitKind.${row['kind']}'),
            lines: [named(inLanguage(strings, row['summary'], row['summary_ar']))],
            children: [
              if (row['quota_quantity'] != null)
                FactRow(
                  said('quota'),
                  value: named(
                    '${quantityOf(formats, row['quota_quantity'])} ${row['quota_unit']}',
                  ),
                ),
              FactRow(
                strings('legal.shared.rule'),
                value: inLanguage(strings, row['rule_title'], row['rule_title_ar']),
              ),
              FactRow(
                strings('legal.shared.from'),
                value: formats.date('${row['effective_from']}'),
              ),
              FactRow(
                strings('legal.shared.until'),
                value: row['effective_to'] == null
                    ? strings('legal.shared.openEnded')
                    : formats.date('${row['effective_to']}'),
              ),
            ],
          ),
      ]),
      ActRow([
        if (acts.mayWrite && acts.importRules) RecordAct.asking(said('addLimit'), acts.addLimit),
      ]),
    ],
  );
}
