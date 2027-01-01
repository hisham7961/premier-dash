/// An Odoo inside the company's own network, on the phone: how it stands, who last acted, and "Close now".
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/private_odoo_repository.dart';
import '../../l10n/strings.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart' show named;
import '../kit/kit.dart';
import '../widgets/primitives.dart' show isolated;
import 'legal/act_sheet.dart' show formatsOf;
import 'settings_pieces.dart' show isSure;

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
    final sure = await isSure(
      context,
      title: strings('odoo.inside.${_now!.isOpen ? 'close' : 'withdraw'}'),
      about: named(widget.account.name),
      follows: strings('odoo.inside.closeConfirm', {'name': isolated(widget.account.name)}),
      act: strings('odoo.inside.closeGo'),
    );

    if (sure && mounted) await _take(() => widget.repository.close(widget.account.id));
  }

  /// A way that is open, and one that could not be read, stand open themselves: closing it is never behind a press
  /// more. What was open once stays so, for what was done is then read there.
  bool _isTold = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = _now;
    _isTold = _isTold || _failed != null || (now?.mayClose ?? false);

    return FoldRow(
      key: ValueKey(_isTold),
      isOpen: _isTold,
      lead: const SignMark(Signs.network),
      name: strings('odoo.inside.title'),
      about: now == null && _failed == null ? strings('odoo.inside.reading') : null,
      state: now == null
          ? null
          : NewsMark(
              strings('odoo.inside.state.${now.state}'),
              news: now.isOpen
                  ? News.good
                  : now.isOnRecord && now.serverAllows
                  ? News.watch
                  : News.calm,
            ),
      within: (context) {
        final muted = context.type.bodySmall;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (now == null && _failed != null) Text(strings('odoo.inside.unread'), style: muted),
            if (_failed case final why?)
              Text(why, style: muted?.copyWith(color: context.hues.coral.ink)),
            if (now == null && _failed != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Again(
                  strings('app.retry'),
                  onPressed: () => _take(() => widget.repository.read(widget.account.id)),
                ),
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
                  style: context.type.bodyMedium,
                ),
              if (now.lastAct case final last?)
                Text(
                  strings('odoo.inside.by.${last.act}', {
                    'name': isolated(last.by ?? strings('odoo.inside.somebody')),
                    'when': isolated(formatsOf(context).dateTime(last.at)),
                  }),
                  style: muted,
                ),
              if (now.isOnRecord && !now.isOpen) Text(strings('odoo.inside.webOnly'), style: muted),
              if (now.mayClose)
                Act(
                  strings('odoo.inside.${now.isOpen ? 'close' : 'withdraw'}'),
                  harms: true,
                  isWide: true,
                  isUnderWay: _busy,
                  onPressed: _busy ? null : _close,
                ),
              if (now.isOpen) Text(strings('odoo.inside.afterClosing'), style: muted),
            ],
          ],
        );
      },
    );
  }
}
