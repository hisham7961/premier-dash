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
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_evidence.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_workflows.dart' show RunsAbout, beginSteps;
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

        return [
          PageHead(
            title: isolated(said(strings, asked, 'title')),
            lines: [said(strings, asked, 'source_label'), desk.entityName(strings)],
          ),
          _Stands(desk, asked, words),
          if (rowsOf(asked['work']) case final work when work.isNotEmpty)
            WorkOn(work, auth: desk.auth),
          if (rowsOf(asked['runs']) case final runs when runs.isNotEmpty) RunsAbout(desk, runs),
          _WhereItSays(desk, asked, words),
          _Assessments(desk, asked),
          _Controls(desk, asked),
          EvidenceCard(
            desk,
            rowsOf(asked['evidence']),
            subject: 'compliance-requirements/$id',
            note: strings('legal.compliance.requirement.documentsDoNotDecide'),
            adding: strings('legal.compliance.evidence.onFile'),
            mayAttach: asked['retired_at'] == null,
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final standing = asked['retired_at'] == null;
    final owner = mapOf(asked['owner'])['name'];

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: requirementChip(strings, asked),
          ),
          for (final key in [
            if (!standing) 'retired_because',
            'applicability_reason',
            'missing_facts',
            'status_reason',
          ])
            if (said(strings, asked, key) case final why when why.isNotEmpty)
              ProseText(why, style: text.bodyMedium),
          if (asked['due_on'] case final String on when standing)
            DateDue(on, what: strings('legal.compliance.requirement.dueOn')),
          ProseText(
            together(strings, [
              if (asked['due_is_set_by_law'] == true && standing)
                strings('legal.compliance.due.setByLaw'),
              strings('legal.compliance.ownedBy', {
                'name': owner == null ? strings('legal.compliance.nobody') : isolated('$owner'),
              }),
            ]),
            style: text.bodySmall,
          ),
          if (desk.mayWrite && standing) _acts(strings),
        ],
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
        questions: questions,
        save: (sent) => repository.reviseRequirement(_id, {...change, ...sent}),
      ),
    );

    return ActBar(
      desk,
      first: applies
          ? PageAct.asking(
              word('assess'),
              (context) => desk.ask(
                context,
                title: word('assess'),
                note: word('assessNote'),
                questions: assessmentQuestions(
                  strings,
                  words,
                  restsOnPolicy: mapOf(asked['source'])['policy'] != null,
                ),
                save: (sent) => repository.assess(_id, sent),
              ),
            )
          : null,
      others: [
        PageAct.asking(
          strings('legal.compliance.revise'),
          (context) => desk.ask(
            context,
            title: word('revise'),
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
    final text = Theme.of(context).textTheme;
    final source = mapOf(asked['source']);
    final cited = rowsOf(source['citations']);
    final about = mapOrNull(asked['about']);
    final policy = mapOrNull(source['policy']);
    final area = said(strings, asked, 'module_label');
    String word(String key) => strings('legal.compliance.requirement.$key');

    return SectionCard(
      title: word('whereItSays'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (label, value) in _facts(context, source))
            if (value.isNotEmpty) FactRow(label, value: value),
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
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 5),
                child: ProseText(passage, style: text.bodyMedium),
              ),
          if (policy != null)
            LinkLine(
              '${word('policyOnFile')}: ${_paper(context, policy)}',
              () => openEntry(context, desk, policy['id']),
            ),
          if (said(strings, asked, 'detail') case final detail when detail.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Text(detail, textDirection: directionOf(detail), style: text.bodyMedium),
            ),
          if (about != null)
            LinkLine(
              '${word('about')} ${isolated(said(strings, about))}',
              () => openEntry(context, desk, about['id'], area: area),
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

/// Who looked, when, at what, and what they found. An earlier one stays and says that it is.
class _Assessments extends StatelessWidget {
  const _Assessments(this.desk, this.asked);

  final ComplianceDesk desk;
  final Json asked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.requirement.$key', args);

    return RowsCard(
      title: word('assessments'),
      note: asked['next_review_on'] == null
          ? null
          : word('nextReview', {'date': formats.date('${asked['next_review_on']}')}),
      empty: word('notAssessed'),
      rows: [
        for (final one in rowsOf(asked['assessments']))
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 5,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    StateChip(
                      said(strings, one, 'outcome_label'),
                      one['is_current'] == true ? signalOf(one['outcome']) : Signal.none,
                    ),
                    if (one['is_current'] != true) Text(word('earlier'), style: text.bodySmall),
                  ],
                ),
                ProseText(
                  word('assessedBy', {
                    'name': one['assessed_by'] == null
                        ? strings('legal.compliance.nobody')
                        : isolated('${one['assessed_by']}'),
                    'date': formats.date('${one['assessed_on']}'),
                  }),
                  style: text.bodySmall,
                ),
                if (one['note'] case final String note)
                  Text(note, textDirection: directionOf(note), style: text.bodyMedium),
                if (rowsOf(one['evidence']) case final evidence when evidence.isNotEmpty)
                  EvidenceRows(desk, evidence),
              ],
            ),
          ),
      ],
    );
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
      note: said(strings, controls),
      action: desk.mayWrite && asked['retired_at'] == null
          ? (
              strings('legal.compliance.addTo'),
              () => desk.ask(
                context,
                title: word('linkControl'),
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
                  desk,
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
