/// One thing that is asked of the business: who asks and where it is written, whether it applies,
/// and whether it is met.
///
/// Only an assessment says it is met: somebody looked, on a date, at documents that are named. A
/// document on its own changes nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/work.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_evidence.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_workflows.dart' show RunsAbout, beginSteps;
import 'paper_pieces.dart' show NamedAbove, QuoteText;
import 'place_parts.dart';
import 'work_pieces.dart';

class ComplianceRequirementScreen extends StatelessWidget {
  const ComplianceRequirementScreen({super.key, required this.desk, required this.id, this.area});

  final ComplianceDesk desk;
  final int id;

  /// The name of the area it is in, where whoever opened the page knew it.
  final String? area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ComplianceRecordPage(
      title: area ?? strings('legal.modules.${desk.workspace.name}'),
      titled: (answer) => said(strings, answer['data'], 'module_label'),
      load: () => desk.repository.requirement(id),
      notHere: strings('legal.compliance.requirement.notHere'),
      regions: (context, answer) {
        final asked = mapOf(answer['data']);
        final words = mapOf(mapOf(answer['meta'])['words']);
        final evidence = rowsOf(asked['evidence']);

        return [
          _Stands(desk, asked, words),
          if (rowsOf(asked['work']) case final work when work.isNotEmpty)
            WorkOn(work, auth: desk.auth),
          if (rowsOf(asked['runs']) case final runs when runs.isNotEmpty) RunsAbout(desk, runs),
          if (rowsOf(asked['assessments']) case final looks when looks.isNotEmpty)
            _Assessments(desk, looks, status: asked['status']),
          _WhereItSays(desk, asked, words),
          Tile(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                PartOfPlace(
                  name: strings('legal.compliance.requirement.controls'),
                  stands: said(strings, asked['controls']),
                  child: _Controls(desk, asked),
                ),
                PartOfPlace(
                  name: strings('legal.compliance.evidence.title'),
                  stands: evidence.isEmpty
                      ? strings('legal.compliance.evidence.none')
                      : strings.plural('legal.compliance.evidence.papers', evidence.length),
                  child: EvidenceCard(
                    desk,
                    evidence,
                    subject: 'compliance-requirements/$id',
                    note: strings('legal.compliance.requirement.documentsDoNotDecide'),
                    adding: strings('legal.compliance.evidence.onFile'),
                    mayAttach: asked['retired_at'] == null,
                  ),
                ),
              ],
            ),
          ),
        ];
      },
    );
  }
}

/// Where it stands and why, whose it is, and what may be done.
class _Stands extends StatelessWidget {
  const _Stands(this.desk, this.asked, this.words);

  final ComplianceDesk desk;
  final Json asked;
  final Json words;

  int get _id => idOf(asked['id']);

  DateTime? get _last => DateTime.tryParse('${asked['last_reviewed_on']}');
  DateTime? get _again => DateTime.tryParse('${asked['next_review_on']}');

  /// The day it is looked at again, where one is set for something the company has to do.
  String? get _looksAgain => asked['applicability'] == 'applies' && _last != null
      ? asked['next_review_on'] as String?
      : null;

  /// It is asked of the company, and either nobody has looked yet or the day to look again has come.
  bool get _isDue =>
      asked['retired_at'] == null &&
      asked['applicability'] == 'applies' &&
      (_last == null ||
          switch (asked['next_review_on']) {
            final String on => daysUntil(on) <= 0,
            _ => asked['status'] == 'needs_review',
          });

  @override
  Widget build(BuildContext context) {
    final hasNext =
        asked['retired_at'] == null && (_isDue || asked['due_on'] != null || _looksAgain != null);
    if (!hasNext) return _lead(context, null, hasActs: true);
    if (Gripping.isFor(context)) {
      return Gripping(above: (grip) => _lead(context, grip), below: (grip) => _next(context, grip));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [_lead(context, null), _next(context, null)],
    );
  }

  /// Where it stands, over the time from the last look to the next.
  Widget _lead(BuildContext context, Cuts? grip, {bool hasActs = false}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final standing = asked['retired_at'] == null;
    final owner = mapOf(asked['owner'])['name'];
    final reasons = [
      for (final key in [
        if (!standing) 'retired_because',
        'applicability_reason',
        'missing_facts',
        'status_reason',
      ])
        if (said(strings, asked, key) case final why when why.isNotEmpty) why,
      if (standing && asked['applicability'] != 'does_not_apply' && _last == null)
        strings('legal.compliance.requirement.notAssessed'),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              isolated(said(strings, asked, 'title')),
              about: [said(strings, asked, 'source_label'), desk.entityName(strings)],
            ),
            LeadWord(requirementChip(strings, asked).words),
            if (standing && asked['applicability'] == 'applies') ...[
              ReadingLane(
                read: _last,
                every: switch ((_last, _again)) {
                  (final last?, final again?) => again.difference(last).inDays,
                  _ => null,
                },
                isLate:
                    asked['next_review_on'] is String &&
                    daysUntil('${asked['next_review_on']}') < 0,
              ),
            ],
            for (final why in reasons) ProseText(why, style: context.type.bodyMedium),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ProseText(
                [
                  if (standing && asked['applicability'] == 'applies' && _last != null)
                    strings('legal.compliance.requirement.lastLook', {
                      'date': isolated(formats.date('${asked['last_reviewed_on']}')),
                    }),
                  strings('legal.compliance.ownedBy', {
                    'name': owner == null ? strings('legal.compliance.nobody') : isolated('$owner'),
                  }),
                  // What applies has the day of its next look on a tile of its own.
                  if (asked['applicability'] != 'applies' || !standing)
                    if (asked['next_review_on'] case final String on)
                      strings('legal.compliance.requirement.nextReview', {
                        'date': isolated(formats.date(on)),
                      }),
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            ),
            if (hasActs && desk.mayWrite && standing) _acts(strings),
          ],
        ),
      ),
    );
  }

  /// The look that is due, on the signal where the reader may make it; else the day it has to be done by, or the day
  /// of the next look, which is teal where all is in order.
  Widget _next(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final due = asked['due_on'] as String?;
    final again = asked['next_review_on'] as String?;
    final on = due ?? (_isDue ? null : _looksAgain);
    final left = on == null ? null : daysUntil(on);
    // Both days are told where both are set.
    final after = due == null || _isDue ? null : _looksAgain;
    final told = [
      if (left != null && due != null && asked['due_is_set_by_law'] == true)
        strings('legal.compliance.due.setByLaw'),
      if (left != null && after != null)
        strings('legal.compliance.requirement.nextReview', {
          'date': isolated(formatsOf(context).date(after)),
        }),
    ];

    return Tile(
      rank: _isDue && desk.mayWrite ? Rank.signal : Rank.usual,
      block: _isDue && desk.mayWrite
          ? null
          : left != null && left < 0
          ? (hues) => hues.coral
          : _isDue || due != null && left! <= 30
          ? (hues) => hues.amber
          : due == null && signalOf(asked['status']) == Signal.positive
          ? (hues) => hues.teal
          : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings(
                  left == null
                      ? 'legal.compliance.requirement.lookDue'
                      : due == null
                      ? 'legal.compliance.requirement.nextReviewOn'
                      : 'legal.compliance.requirement.dueOn',
                ),
                about: left != null
                    ? isolated(formatsOf(context).date(on!))
                    : again != null
                    ? farOff(strings, daysUntil(again))
                    : null,
              ),
            ),
            if (left != null) ...[
              LeadWord(farOff(strings, left)),
              if (told.isNotEmpty) ProseText(told.join('\n'), style: context.type.bodyMedium),
            ],
            if (desk.mayWrite) _acts(strings),
          ],
        ),
      ),
    );
  }

  Widget _acts(Strings strings) {
    final entered = asked['origin'] == 'entered';
    final applies = asked['applicability'] == 'applies';
    final repository = desk.repository;
    String word(String key) => strings('legal.compliance.requirement.$key');

    /// A change of state that nothing has to be said about.
    PageAct move(String key, Json change) => PageAct(word(key), (_) async {
      await repository.reviseRequirement(_id, change);

      return null;
    });

    /// One that needs a reason.
    PageAct because(String key, List<Question> questions, Json change) => PageAct.asking(
      word(key),
      (context) => desk.ask(
        context,
        title: word(key),
        about: isolated(said(strings, asked, 'title')),
        questions: questions,
        save: (sent) => repository.reviseRequirement(_id, {...change, ...sent}),
      ),
    );

    final assess = applies
        ? PageAct.asking(
            word('assess'),
            (context) => desk.ask(
              context,
              title: word('assess'),
              about: isolated(said(strings, asked, 'title')),
              note: word('assessNote'),
              questions: assessmentQuestions(
                strings,
                words,
                restsOnPolicy: mapOf(asked['source'])['policy'] != null,
              ),
              save: (sent) => repository.assess(_id, sent),
            ),
          )
        : null;

    // On the signal only while a look is due.
    return ActBar(
      first: assess,
      firm: _isDue,
      others: [
        PageAct.asking(
          strings('legal.compliance.revise'),
          (context) => desk.ask(
            context,
            title: word('revise'),
            about: isolated(said(strings, asked, 'title')),
            note: entered ? null : word('lawKeepsItsWords'),
            questions: requirementEdits(strings, asked),
            held: requirementHeld(asked),
            save: (sent) => repository.reviseRequirement(_id, sent),
          ),
        ),
        // One review at a time. The one that is open is given to somebody else beneath.
        if (!rowsOf(asked['work']).any(isOpenReview))
          reviewAct(desk, strings, 'compliance-requirements/$_id', area: asked['module']),
        beginSteps(desk, strings, {'compliance_requirement_id': _id}),
        if (asked['status'] == 'blocked')
          move('unblock', const {'status': 'unknown'})
        else if (applies)
          because('block', blockingQuestions(strings), const {'status': 'blocked'}),
        if (entered)
          asked['applicability'] == 'does_not_apply'
              ? move('takeUp', const {'applicability': 'applies'})
              : because('setAside', applicabilityQuestions(strings), const {
                  'applicability': 'does_not_apply',
                }),
      ],
    );
  }
}

/// Where a requirement is written: which law and version, whose contract, which document of which
/// platform, or who approved the policy. Each kind of source has facts of its own, and none of them
/// borrows another's.
class _WhereItSays extends StatelessWidget {
  const _WhereItSays(this.desk, this.asked, this.words);

  final ComplianceDesk desk;
  final Json asked;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final source = mapOf(asked['source']);
    final cited = rowsOf(source['citations']);
    final about = mapOrNull(asked['about']);
    final policy = mapOrNull(source['policy']);
    final area = said(strings, asked, 'module_label');
    String word(String key) => strings('legal.compliance.requirement.$key');

    final facts = [
      for (final (label, value) in _facts(context, source))
        if (value.isNotEmpty) (label, value),
    ];

    return Tile(
      title: word('whereItSays'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (facts.isNotEmpty) Pairs(facts),
          if (asked['source_class'] == 'statute')
            for (final passage in [
              for (final one in cited)
                together(strings, [
                  said(strings, one, 'source'),
                  if (one['version'] != null)
                    strings('legal.compliance.knowledge.version', {'version': one['version']}),
                  one['article'],
                ]),
              if (cited.isEmpty) word('noCitation'),
            ])
              ProseText(passage, style: context.type.bodyMedium),
          if (said(strings, asked, 'detail') case final detail when detail.isNotEmpty)
            Text(detail, textDirection: directionOf(detail), style: context.type.bodyMedium),
          if (policy != null)
            EntryRow(
              name: word('policyOnFile'),
              about: _paper(context, policy),
              goesOn: true,
              onTap: () => openEntry(context, desk, policy['id']),
            ),
          if (about != null)
            EntryRow(
              name: '${word('about')} ${isolated(said(strings, about))}',
              goesOn: true,
              onTap: () => openEntry(context, desk, about['id'], area: area),
            ),
        ],
      ),
    );
  }

  List<(String, String)> _facts(BuildContext context, Json source) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String day(Object? on) => on == null ? '' : formats.date('$on');
    String written(Object? words) => words == null ? '' : isolated('$words');

    final facts = switch (asked['source_class']) {
      'statute' => [
        ('ruleVersion', written(source['rule_version'])),
        ('inForceFrom', day(source['effective_from'])),
      ],
      'contract' => [
        (
          'counterparty',
          source['counterparty_withheld'] == true
              ? strings('legal.compliance.nameWithheld')
              : written(source['counterparty']),
        ),
        (
          'agreement',
          source['document'] == null
              ? ''
              : _paper(context, mapOf(source['document']), source['document_version']),
        ),
        ('clause', written(source['clause'])),
      ],
      'platform_rule' => [
        ('platform', wordFor(strings, words['platforms'], source['platform'])),
        ('documentTitle', written(source['document_title'])),
        ('documentReference', written(source['document_reference'])),
        ('documentVersion', written(source['document_version'])),
        ('documentDatedOn', day(source['document_dated_on'])),
        ('documentRetrievedOn', day(source['document_retrieved_on'])),
      ],
      'internal_policy' => [
        ('approvedBy', written(source['approved_by_name'])),
        ('approvedOn', day(source['approved_on'])),
      ],
      _ => [('issuer', written(source['issuer']))],
    };

    return [
      for (final (key, value) in facts) (strings('legal.compliance.requirement.$key'), value),
      (strings('legal.compliance.form.country'), said(strings, asked['jurisdiction'], 'name')),
    ];
  }

  /// A paper on file, with the version that was read.
  String _paper(BuildContext context, Json document, [Object? version]) {
    final strings = Strings.of(context);
    final title = said(strings, document, 'title');

    return together(strings, [
      if (document['withheld'] == true)
        strings('legal.compliance.evidence.titleWithheld')
      else
        title.isEmpty ? said(strings, document) : title,
      strings('legal.compliance.evidence.version', {
        'n': formatsOf(context).count(countOf(version ?? document['version'])),
      }),
    ]);
  }
}

/// Who looked, when, at what, and what they found. The last look is quoted with its proof, and an earlier one opens on it.
class _Assessments extends StatelessWidget {
  const _Assessments(this.desk, this.looks, {required this.status});

  final ComplianceDesk desk;
  final List<Json> looks;

  /// What the page leads with already, which is not said of the last look again.
  final Object? status;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final last = looks.where((one) => one['is_current'] == true).firstOrNull;
    final earlier = [
      for (final one in looks)
        if (one != last) one,
    ];

    return Tile(
      title: strings('legal.compliance.requirement.assessments'),
      about: last == null ? null : _by(context, last),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (last != null) ...[
            if (last['outcome'] != status)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: NewsMark(
                  said(strings, last, 'outcome_label'),
                  news: newsOf(last['outcome']),
                ),
              ),
            ..._found(last),
          ],
          for (final one in earlier)
            FoldRow(
              name: said(strings, one, 'outcome_label'),
              about: together(strings, [
                strings('legal.compliance.requirement.earlier'),
                _by(context, one),
              ]),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: _found(one),
              ),
            ),
        ],
      ),
    );
  }

  List<Widget> _found(Json one) => [
    if (one['note'] case final String note) QuoteText(note),
    if (rowsOf(one['evidence']) case final evidence when evidence.isNotEmpty)
      EvidenceRows(desk, evidence),
  ];

  String _by(BuildContext context, Json one) {
    final strings = Strings.of(context);

    return strings('legal.compliance.requirement.assessedBy', {
      'name': one['assessed_by'] == null
          ? strings('legal.compliance.nobody')
          : isolated('${one['assessed_by']}'),
      'date': isolated(formatsOf(context).date('${one['assessed_on']}')),
    });
  }
}

/// The business's own controls that answer this requirement.
class _Controls extends StatelessWidget {
  const _Controls(this.desk, this.asked);

  final ComplianceDesk desk;
  final Json asked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final controls = mapOf(asked['controls']);
    final id = idOf(asked['id']);
    String word(String key) => strings('legal.compliance.requirement.$key');

    return RowsCard(
      title: word('controls'),
      // The line that opened it says how they stand.
      note: NamedAbove.says(context, word('controls')) ? null : said(strings, controls),
      action: desk.mayWrite && asked['retired_at'] == null
          ? (
              strings('legal.compliance.addTo'),
              () => desk.ask(
                context,
                title: word('linkControl'),
                about: isolated(said(strings, asked, 'title')),
                questions: controlLinkQuestions(strings),
                save: (sent) => desk.repository.linkControl(id, sent['control'] as int),
              ),
            )
          : null,
      rows: [
        for (final control in rowsOf(controls['controls']))
          RowTile(
            title: isolated(said(strings, control, 'title')),
            lines: [isolated('${control['key']}')],
            onTap: () => openArea(context, desk, const {'key': 'internal_controls'}),
            children: [
              if (desk.mayWrite)
                ActBar(
                  others: [
                    PageAct(strings('legal.compliance.remove'), (_) async {
                      await desk.repository.unlinkControl(id, idOf(control['id']));

                      return null;
                    }),
                  ],
                ),
            ],
          ),
      ],
    );
  }
}
