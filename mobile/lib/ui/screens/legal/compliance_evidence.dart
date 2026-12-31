/// The documents an entry, a requirement, a test or a step rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../kit/tile.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';

/// What something rests on, with a way to attach another document to it.
class EvidenceCard extends StatelessWidget {
  const EvidenceCard(
    this.desk,
    this.evidence, {
    super.key,
    required this.subject,
    this.own,
    this.note,
    this.adding,
    this.mayAttach = true,
  });

  final ComplianceDesk desk;
  final List<Json> evidence;

  /// What it is attached to, as `compliance-records/12`.
  final String subject;

  /// The one document an entry is itself about, which is not detached from it.
  final Json? own;

  /// Said under the heading.
  final String? note;

  /// Said over the form that attaches one.
  final String? adding;

  /// False for something that is over and keeps what it rested on.
  final bool mayAttach;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final own = this.own;

    return RowsCard(
      title: strings('legal.compliance.evidence.title'),
      note: note,
      action: desk.mayWrite && mayAttach
          ? (
              strings('legal.compliance.addTo'),
              () => desk.ask(
                context,
                title: strings('legal.compliance.evidence.add'),
                note: adding,
                questions: evidenceQuestions(strings),
                save: (sent) => desk.repository.attach(subject, sent),
              ),
            )
          : null,
      empty: strings('legal.compliance.evidence.none'),
      rows: [
        if (own != null)
          _row(
            EvidenceRows(desk, [
              {
                'document': own,
                'version': own['version'],
                'replaced_since': own['is_current'] != true,
              },
            ]),
          ),
        if (evidence.isNotEmpty)
          _row(EvidenceRows(desk, evidence, subject: desk.mayWrite ? subject : null)),
      ],
    );
  }

  static Widget _row(Widget rows) =>
      Padding(padding: EdgeInsets.fromLTRB(Tile.room.left, 2, Tile.room.right, 2), child: rows);
}

/// The documents something rests on, by version. One that has been replaced since is still shown
/// and says so: what was looked at then is not what is on file now.
class EvidenceRows extends StatelessWidget {
  const EvidenceRows(this.desk, this.evidence, {super.key, this.subject});

  final ComplianceDesk desk;

  /// `[{id, document, version, replaced_since, note, linked_at}]`
  final List<Json> evidence;

  /// What they are attached to, as `compliance-records/12`, where they may be detached from it.
  final String? subject;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final colors = PremierColors.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    Widget warning(String key) => Text(
      strings('legal.compliance.evidence.$key'),
      style: small?.copyWith(color: colors.warning),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, one) in evidence.indexed) ...[
          if (index > 0) const SizedBox(height: Space.one),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                if (mapOf(one['document']) case final document)
                  document['withheld'] == true
                      ? Text(
                          strings('legal.compliance.evidence.titleWithheld'),
                          style: Theme.of(context).textTheme.bodyMedium
                              ?.copyWith(color: colors.muted),
                        )
                      : Text(
                          isolated(said(strings, document, 'title')),
                          style: Theme.of(context).textTheme.bodyMedium
                              ?.copyWith(color: colors.text, fontWeight: FontWeight.w500),
                        ),
                Text(
                  together(strings, [
                    strings('legal.compliance.evidence.version', {
                      'n': formats.count(countOf(one['version'])),
                    }),
                    if (one['linked_at'] case final String at)
                      strings('legal.compliance.evidence.addedOn', {'date': formats.date(at)}),
                    one['note'],
                  ]),
                  style: small,
                ),
                if (one['replaced_since'] == true) warning('replaced'),
                if (one['document'] != null && mapOf(one['document'])['bytes_available'] != true)
                  warning('noFile'),
                if (_actsOn(strings, one) case final acts when acts.isNotEmpty)
                  ActBar(others: acts),
              ],
            ),
          ),
        ],
      ],
    );
  }

  List<PageAct> _actsOn(Strings strings, Json one) {
    final document = mapOf(one['document']);

    return [
      if (document['bytes_available'] == true && desk.can('legal.manage_documents'))
        PageAct.taking(
          strings('legal.compliance.evidence.download'),
          (context) => _fetch(context, idOf(document['id'])),
        ),
      if (subject case final attachedTo?)
        PageAct(strings('legal.compliance.evidence.remove'), (_) async {
          await desk.repository.detach(attachedTo, idOf(one['id']));

          return null;
        }),
    ];
  }

  Future<void> _fetch(BuildContext context, int document) async {
    // The name the file was filed under, which says what opens it.
    final filed = mapOf((await desk.repository.document(document))['data']);
    if (!context.mounted) return;

    await desk.share(
      context,
      '/legal/entities/${desk.entityId}/documents/$document/download',
      '${filed['original_name'] ?? 'document-$document'}',
    );
  }
}
