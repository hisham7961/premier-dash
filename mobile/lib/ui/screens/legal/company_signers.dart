/// Who may sign for a company and who acts on its behalf, from the decisions that gave them that.
///
/// It is a record of what was decided. It opens nothing on this platform to anybody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/states.dart';
import 'company_pieces.dart';
import 'company_words.dart';

class SignersPanel extends StatelessWidget {
  const SignersPanel(this.desk, {super.key});

  final CompanyDesk desk;

  static const _marks = <String, Mark>{'in_force': Mark.good, 'not_yet': Mark.info};

  static RecordRow _row(Strings strings, Json one) {
    final over = !_marks.containsKey(one['state']);
    final limit = mapOrNull(one['limit']);

    return RecordRow(
      record: one,
      name: one['masked'] == true
          ? strings('legal.record.nameWithheld')
          : '${one['holder'] ?? strings('legal.record.notRecorded')}',
      about: together(strings, [
        strings('legal.decision.gives.${one['kind']}'),
        one['role'] as String?,
      ]),
      standing: (
        label: nameOf(strings, one['state_name']) ?? '${one['state']}',
        mark: _marks[one['state']] ?? Mark.none,
      ),
      lines: [
        (label: strings('legal.decision.covers'), value: one['scope'] as String?),
        (label: strings('legal.decision.signs'), value: nameOf(strings, one['signs_name'])),
        (label: strings('legal.decision.jointly'), value: one['jointly_with'] as String?),
        (
          label: strings('legal.decision.limit'),
          value: amountText(limit?['amount'], limit?['currency']),
        ),
        (label: strings('legal.decision.form.from'), value: dayIn(strings, one['from'])),
        (label: strings('legal.decision.form.to'), value: dayIn(strings, one['to'])),
        (label: strings('legal.decision.delegator'), value: one['delegator'] as String?),
        // A term that ends one day has not ended for that reason yet.
        if (over && one['ended_because'] != null)
          (label: strings('legal.record.whyOver'), value: textIn(strings, one['ended_because'])),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<List<Json>>(
      load: desk.record.authorities,
      builder: (context, rows) => RecordPanel(
        title: strings('legal.decision.whoSigns'),
        note: strings('legal.decision.whoSignsBody'),
        rows: [
          for (final one in rows)
            if (_marks.containsKey(one['state'])) _row(strings, one),
        ],
        earlier: [
          for (final one in rows)
            if (!_marks.containsKey(one['state'])) _row(strings, one),
        ],
        empty: strings('legal.decision.nobodySigns'),
      ),
    );
  }
}
