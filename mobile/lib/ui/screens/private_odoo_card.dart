/// An Odoo inside the company's own network, on the phone: how it stands, who last acted, and "Close now".
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';

import '../../data/private_odoo_repository.dart';
import '../../l10n/strings.dart';
import '../../models/odoo_admin.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart' show formatsOf;

class PrivateOdooCard extends StatefulWidget {
  /// Give it the account's id as its key: an answer about one account is never shown under another.
  const PrivateOdooCard({super.key, required this.account, required this.repository});

  final OdooAccount account;
  final PrivateOdooRepository repository;

  @override
  State<PrivateOdooCard> createState() => _PrivateOdooCardState();
}

class _PrivateOdooCardState extends State<PrivateOdooCard> {
  PrivateOdoo? _now;
  String? _failed;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _take(() => widget.repository.read(widget.account.id));
  }

  Future<void> _take(Future<PrivateOdoo> Function() ask) async {
    setState(() {
      _busy = true;
      _failed = null;
    });

    try {
      final answer = await ask();
      if (mounted) setState(() => _now = answer);
    } on ApiException catch (e) {
      if (mounted) setState(() => _failed = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _close() async {
    final strings = Strings.of(context);
    final sure = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(strings('odoo.inside.${_now!.isOpen ? 'close' : 'withdraw'}')),
        content: Text(strings('odoo.inside.closeConfirm', {'name': isolated(widget.account.name)})),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            style: TextButton.styleFrom(foregroundColor: PremierColors.of(context).negative),
            child: Text(strings('odoo.inside.closeGo')),
          ),
        ],
      ),
    );

    if (sure == true && mounted) await _take(() => widget.repository.close(widget.account.id));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final muted = Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted);
    final now = _now;

    return SectionCard(
      title: strings('odoo.inside.title'),
      trailing: now == null
          ? null
          : StatusChip(
              strings('odoo.inside.state.${now.state}'),
              tone: now.isOpen
                  ? colors.positive
                  : now.isOnRecord && now.serverAllows
                  ? colors.warning
                  : colors.muted,
            ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          if (now == null)
            Text(
              _failed == null ? strings('odoo.inside.reading') : strings('odoo.inside.unread'),
              style: muted,
            ),
          if (_failed case final why?)
            Text(
              why,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.negative),
            ),
          if (now == null && _failed != null)
            TextButton(
              onPressed: () => _take(() => widget.repository.read(widget.account.id)),
              child: Text(strings('app.retry')),
            ),
          if (now != null) ...[
            if (!now.serverAllows)
              Text(strings('odoo.inside.serverOff'), style: muted)
            else if (!now.isOnRecord)
              Text(strings('odoo.inside.nothingOpen'), style: muted),
            if (now.isOnRecord)
              Text(
                strings('odoo.inside.leadsTo', {
                  'host': isolated(now.host ?? ''),
                  'addresses': isolated(now.addresses.join(', ')),
                }),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            if (now.lastAct case final last?)
              Text(
                strings('odoo.inside.by.${last.act}', {
                  'name': isolated(last.by ?? strings('odoo.inside.somebody')),
                  'when': isolated(formatsOf(context).dateTime(last.at)),
                }),
                style: muted,
              ),
            if (now.isOpen) Text(strings('odoo.inside.afterClosing'), style: muted),
            if (now.isOnRecord && !now.isOpen) Text(strings('odoo.inside.webOnly'), style: muted),
            if (now.mayClose)
              OutlinedButton(
                onPressed: _busy ? null : _close,
                style: OutlinedButton.styleFrom(foregroundColor: colors.negative),
                child: Text(strings('odoo.inside.${now.isOpen ? 'close' : 'withdraw'}')),
              ),
          ],
        ],
      ),
    );
  }
}
