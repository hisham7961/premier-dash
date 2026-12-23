/// The Odoo companies a company is: naming one, confirming that the two are one, and taking that back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/entering_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'company_forms.dart';

extension LinkForms on RecordForms {
  /// Names an Odoo company as this one, out of those that nobody has a record of.
  Future<Object?> linkCompany(BuildContext context) async {
    final free = await EnteringRepository(desk.auth.api).unclaimed();
    if (!context.mounted) return null;
    final strings = Strings.of(context);

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.record.companies.link'),
        body: strings('legal.record.companies.linkBody'),
        action: strings('legal.record.companies.linkAction'),
        boxes: [
          Box.choice(
            'company_id',
            strings('legal.record.companies.company'),
            hint: free.isEmpty ? strings('legal.record.companies.noneFree') : null,
            required: true,
            choices: [
              for (final company in free)
                Choice('${company['id']}', '${company['name']}', sent: idOf(company['id'])),
            ],
          ),
        ],
        send: (said) => desk.record.linkCompany(said['company_id'] as int),
      ),
    );
  }

  /// Confirms one, and reads the record through it from then on.
  Future<Object?> confirmLink(BuildContext context, Json link) async {
    final answer = await confirmCompany(context, link);
    if (answer != null && context.mounted) _readThrough(context, idOf(link['company_id']));

    return answer;
  }

  /// Where the company confirmed is not among those shown it becomes the one shown, or the page
  /// would answer that the record is not this reader's.
  void _readThrough(BuildContext context, int company) {
    final filters = desk.filters;
    if (filters.companyIds.contains(company)) return;
    final own = filters.available.where((one) => one.id == company).firstOrNull;
    if (own == null) return;

    filters.setCompanies({company});
    sayDone(
      context,
      Strings.of(context)('legal.record.companies.nowShown', {'company': named(own.displayName)}),
    );
  }

  Future<Object?> undoLink(BuildContext context, Json link) {
    final strings = Strings.of(context);

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.record.companies.undo'),
        body: strings('legal.record.companies.undoBody'),
        action: strings('legal.record.companies.undo'),
        danger: true,
        boxes: [Box.words('reason', strings('legal.shared.why'), required: true)],
        send: (said) => desk.record.unlinkCompany(idOf(link['id']), '${said['reason']}'),
      ),
    );
  }
}
