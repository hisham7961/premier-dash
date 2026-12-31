/// A page that is drawn only while it is its reader's, and what is said where it is not.
///
/// No menu, search or link leads to a page that is closed. A page can still be taken away while it is
/// open, and a link kept from before can lead to one. The server names what is missing in plain words,
/// and who can give it.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/compliance.dart' show together;
import '../../models/duties.dart' show saidOf;
import '../../models/json.dart';
import '../../models/reader_pages.dart';
import '../../state/app_state.dart';
import '../kit/head.dart';
import 'primitives.dart';
import 'states.dart';

/// Shows [child] while [page] is this reader's. What stood on it goes with the right to it; a page that
/// stays theirs keeps what was typed there.
class OwnPage extends StatelessWidget {
  const OwnPage({
    super.key,
    required this.auth,
    required this.page,
    this.called,
    required this.child,
  });

  final AuthController auth;

  /// By the id both clients know it by.
  final String page;

  /// The name of the page, as a key of the words: what was opened stays in the head when the right to it has gone. A record
  /// is named by its kind alone, for whose it is belongs to what they may no longer read.
  final String? called;
  final Widget child;

  static const _records = {
    'order': 'orders.number',
    'invoice': 'invoices.number',
    'payment': 'nav.payments',
    'delivery': 'nav.deliveries',
    'product': 'dimension.product',
    'customer': 'dimension.customer',
    'supplier': 'dimension.supplier',
    'purchase-order': 'deliveries.purchaseOrder',
  };

  Widget? _name(BuildContext context) => switch (called ?? _records[page]) {
    final String key => ScreenTitle(Strings.of(context)(key)),
    null => null,
  };

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: auth,
    builder: (context, _) {
      final reader = auth.user;
      // Signing out takes the whole of the app away. No page says anything about it.
      if (reader == null || reader.opens(page)) return child;

      return Scaffold(
        appBar: HeadBar(title: _name(context)),
        body: SectionedPage(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: ClosedPage(auth: auth, page: page),
          ),
        ),
      );
    },
  );
}

/// Why a page is closed to somebody who works here.
class ClosedPage extends StatefulWidget {
  const ClosedPage({super.key, required this.auth, required this.page});

  final AuthController auth;
  final String page;

  @override
  State<ClosedPage> createState() => _ClosedPageState();
}

class _ClosedPageState extends State<ClosedPage> {
  Map<String, dynamic>? _answer;

  bool get _isOff => widget.auth.user?.pageOf(widget.page)?.isOff ?? false;

  @override
  void initState() {
    super.initState();
    // What is turned off lacks no permission, and an adviser asks whoever engaged them.
    if (!_isOff && !widget.auth.fromOutside && widget.auth.user?.pages != null) _ask();
  }

  @override
  void didUpdateWidget(ClosedPage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.page != widget.page) {
      _answer = null;
      initState();
    }
  }

  Future<void> _ask() async {
    try {
      final answer = await widget.auth.auth.whyClosed(widget.page);
      if (!mounted) return;
      setState(() => _answer = answer);
      // It was given to them since this app last asked.
      if (answer['state'] == OpenPage.open) await widget.auth.reread();
    } catch (_) {
      // That it is closed is known, and the owner is the one to ask.
    }
  }

  /// What a server of the release before does not say is said from what this app asked for then.
  List<String> _missing(Strings strings) {
    final reader = widget.auth.user;
    if (reader?.pages != null) {
      return [for (final one in listOf(_answer?['needs'])) ?saidOf(strings, mapOf(one)['name'])];
    }
    final names = [
      for (final one in askedOfBefore(widget.page)?.asks ?? const <String>[])
        if (!(reader?.canSomewhere(one) ?? false)) strings.or('permissions.named.$one', ''),
    ];

    return names.contains('') ? const [] : names;
  }

  String? _why(Strings strings) {
    final needs = _missing(strings);
    if (needs.isEmpty) return null;
    final names = {
      'names': together(strings, [for (final name in needs) isolated(name)]),
    };
    final people = [for (final one in listOf(_answer?['ask'])) isolated('$one')];

    return [
      _answer?['one_is_enough'] == true
          ? strings('state.oneIsEnough', names)
          : strings.plural('state.forbiddenNeeds', needs.length, names),
      people.isEmpty
          ? strings('state.askOwner')
          : strings('state.askOwnerNamed', {'people': together(strings, people)}),
    ].join(' ');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (_isOff) {
      final words = switch (widget.page.split('.').first) {
        'strategy' => 'strategy.web.closed',
        'workforce' => 'workforce.shell.closed',
        'enterprise' => 'enterprise.base.closed',
        _ => null,
      };

      return StateBlock(
        state: LoadState.off,
        title: words == null ? null : strings('$words.offTitle'),
        body: words == null ? null : strings('$words.offBody'),
      );
    }
    if (widget.auth.fromOutside) {
      final isNotGiven = widget.auth.user?.isNotGiven(widget.page) ?? false;

      return StateBlock(
        state: LoadState.forbidden,
        title: strings(isNotGiven ? 'legal.portal.assigned.none' : 'legal.portal.notPart'),
        body: strings(isNotGiven ? 'legal.portal.assigned.askFor' : 'legal.portal.notPartBody'),
      );
    }

    return StateBlock(state: LoadState.forbidden, body: _why(strings));
  }
}

/// A section of a page that its reader may not open, in its place and by its name, with what it needs.
/// The page itself is theirs, and without this line the section would look forgotten.
///
/// Draws nothing where the section is open. The page asks [SessionUser.closedPart] before it asks the
/// server for what belongs there: each refusal stands in the audit trail.
class ClosedSection extends StatelessWidget {
  const ClosedSection({super.key, required this.auth, required this.page, required this.part});

  final AuthController auth;
  final String page;
  final String part;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final closed = auth.user?.closedPart(page, part);
    // A server of the release before does not say what it is called, and nothing stood here then.
    if (closed == null || closed.name.isEmpty) return const SizedBox.shrink();
    final needs = [for (final one in closed.needs) isolated(saidOf(strings, one) ?? '')];

    return SectionCard(
      title: saidOf(strings, closed.name) ?? '',
      child: ProseText(
        strings.plural('state.partNeeds', needs.length, {'names': together(strings, needs)}),
        style: Theme.of(context).textTheme.bodyMedium,
      ),
    );
  }
}
