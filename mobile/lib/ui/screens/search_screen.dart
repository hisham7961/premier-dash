/// One box, every kind of record the reader may open. Opened from the legal center, its records alone.
///
/// A full screen rather than a bar on the dashboard: on a handset a results list that drops
/// over the page it came from leaves nowhere to put the keyboard, and the reader loses the
/// figures they were reading. Opening search deliberately and closing it deliberately is the
/// shape that fits a phone.
///
/// Three things are deliberate here and are held by tests:
///
/// A term that is still being typed does not become a request. The debounce is 220 ms, the
/// same as the web box, and a request already in flight is abandoned when a newer one starts
/// — a slow answer for "al" must never land on top of a fast answer for "al-manar".
///
/// A kind the reader may not open is named, not hidden. The server never searched it; the
/// screen says so in a line of its own. A silent gap reads as "there is no such customer",
/// which is a different and worse statement than "you may not see customers".
///
/// No result carries money, because the API does not send any. A hit is enough to recognise
/// a record and open it; the amount belongs on the screen that guards it.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../data/legal_choices.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/states.dart';
import 'customers_screen.dart';
import 'legal/legal_links.dart';
import 'legal/legal_modules.dart';
import 'purchase_orders_screen.dart';
import 'record_detail_screens.dart';
import 'suppliers_screen.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.ofTheCenter = false,
  });

  final AuthController auth;
  final FiltersController filters;

  /// Whether only what the Legal & Compliance Center holds is searched.
  final bool ofTheCenter;

  /// The server's own floor. Below it the endpoint answers 422, so the screen does not ask.
  static const int minimumTerm = 2;

  static const Duration debounce = Duration(milliseconds: 220);

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final TextEditingController _field = TextEditingController();
  final FocusNode _focus = FocusNode();

  Timer? _pending;

  /// Which request the screen is waiting for. An answer that arrives carrying anything but
  /// the current number is an answer to a term the reader has already moved on from, and is
  /// dropped rather than rendered.
  int _issued = 0;

  SearchAnswer? _answer;
  String _term = '';
  bool _busy = false;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    // The reader came here to type.
    WidgetsBinding.instance.addPostFrameCallback((_) => _focus.requestFocus());
  }

  @override
  void dispose() {
    _pending?.cancel();
    _field.dispose();
    _focus.dispose();
    super.dispose();
  }

  void _onChanged(String raw) {
    _pending?.cancel();
    final term = raw.trim();

    if (term.length < SearchScreen.minimumTerm) {
      // Clearing the box clears the answer with it. Leaving the previous results under an
      // empty field invites the reader to open a record they are no longer looking at.
      setState(() {
        _term = term;
        _answer = null;
        _busy = false;
        _failed = false;
      });
      return;
    }

    setState(() {
      _term = term;
      _busy = true;
      _failed = false;
    });

    _pending = Timer(SearchScreen.debounce, () => _run(term));
  }

  Future<void> _run(String term) async {
    final mine = ++_issued;

    try {
      final answer = widget.ofTheCenter
          ? await LegalChoices(widget.auth.api).search(term)
          : await widget.auth.records.search(term);
      if (!mounted || mine != _issued) return;
      setState(() {
        _answer = answer;
        _busy = false;
        _failed = false;
      });
    } on ApiException {
      if (!mounted || mine != _issued) return;
      setState(() {
        _answer = null;
        _busy = false;
        _failed = true;
      });
    } catch (_) {
      if (!mounted || mine != _issued) return;
      setState(() {
        _answer = null;
        _busy = false;
        _failed = true;
      });
    }
  }

  /// Where a hit goes. Each detail screen already exists and already guards itself; search
  /// only has to hand it an id and a title.
  void _open(String type, SearchHit hit) {
    final auth = widget.auth;
    final filters = widget.filters;

    // A legal record opens its register on the entity it belongs to, and the entity itself while
    // this phone has no page for that register. A group of companies is read by the same links.
    final link =
        hit.link ?? (type == 'consolidation_group' ? '/finance/consolidation/${hit.id}' : null);
    if (link != null) {
      legalLink(
        context,
        link,
        auth: auth,
        filters: filters,
        otherwise: LegalModule.entities,
      )?.call();
      return;
    }

    final Widget? destination = switch (type) {
      'order' => RecordDetailScreen.order(
        auth: auth,
        id: hit.id,
        title: hit.title,
        filters: filters,
      ),
      'invoice' => RecordDetailScreen.invoice(
        auth: auth,
        id: hit.id,
        title: hit.title,
        filters: filters,
      ),
      'product' => RecordDetailScreen.product(
        auth: auth,
        id: hit.id,
        title: hit.title,
        filters: filters,
      ),
      // The identity, not the number: a counterparty is `"<connectionId>:<odooId>"`.
      'customer' => CustomerDetailScreen(
        auth: auth,
        filters: filters,
        id: hit.identity,
        title: hit.title,
      ),
      'supplier' => SupplierDetailScreen(
        auth: auth,
        filters: filters,
        id: hit.identity,
        title: hit.title,
      ),
      // `filters` so the header can judge whether a company label earns its place, the same
      // as every other way into this screen. Without it the screen reads exactly as it did
      // and simply draws no chip — the company is still stated in words in the facts block.
      'purchase_order' => PurchaseOrderDetailScreen(
        auth: auth,
        filters: filters,
        id: hit.id,
        title: hit.title,
      ),
      _ => null,
    };

    if (destination == null) return;
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => destination));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: TextField(
          controller: _field,
          focusNode: _focus,
          autocorrect: false,
          textInputAction: TextInputAction.search,
          onChanged: _onChanged,
          onSubmitted: (value) {
            _pending?.cancel();
            final term = value.trim();
            if (term.length >= SearchScreen.minimumTerm) _run(term);
          },
          decoration: InputDecoration(
            hintText: strings(widget.ofTheCenter ? 'legal.search.label' : 'search.hint'),
            border: InputBorder.none,
            isDense: true,
            suffixIcon: _field.text.isEmpty
                ? null
                : IconButton(
                    icon: const Icon(Icons.close_rounded),
                    tooltip: strings('app.clear'),
                    onPressed: () {
                      _field.clear();
                      _onChanged('');
                      _focus.requestFocus();
                    },
                  ),
          ),
        ),
      ),
      body: _body(context, strings),
    );
  }

  Widget _body(BuildContext context, Strings strings) {
    final colors = PremierColors.of(context);
    final muted = Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted);

    if (_term.length < SearchScreen.minimumTerm) {
      return Padding(
        padding: const EdgeInsets.all(32),
        child: Align(
          alignment: Alignment.topCenter,
          child: Text(strings('search.prompt'), style: muted, textAlign: TextAlign.center),
        ),
      );
    }

    if (_busy && _answer == null) {
      // The word plus the shape of what is coming, rather than a spinner over a blank page.
      return ListView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
        children: [
          Text(strings('search.searching'), style: muted),
          const SizedBox(height: 16),
          const PanelSkeleton(panel: false, rows: 5, scrollable: false),
        ],
      );
    }

    if (_failed) {
      return Padding(
        padding: const EdgeInsets.all(32),
        child: StateBlock(
          state: LoadState.error,
          body: strings('search.failed'),
          onRetry: () => _run(_term),
        ),
      );
    }

    final answer = _answer;
    if (answer == null) return const SizedBox.shrink();

    final formats = Formats(Localizations.localeOf(context).languageCode);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
      children: [
        if (answer.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 48),
            child: Text(
              strings('search.nothing', {'term': _term}),
              style: muted,
              textAlign: TextAlign.center,
            ),
          ),
        for (final group in answer.groups) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 16, 4, 4),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    strings('search.groups.${group.type}'),
                    style: Theme.of(context).textTheme.labelLarge?.copyWith(color: colors.muted),
                  ),
                ),
                Text(formats.count(group.total), style: muted),
              ],
            ),
          ),
          for (final hit in group.hits)
            ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 4),
              title: Text(hit.title, maxLines: 1, overflow: TextOverflow.ellipsis),
              subtitle: hit.subtitle == null
                  ? null
                  : Text(hit.subtitle!, maxLines: 1, overflow: TextOverflow.ellipsis),
              trailing: hit.date == null ? null : Text(formats.dateShort(hit.date), style: muted),
              onTap: () => _open(group.type, hit),
            ),
          // "+4 more" rather than a page of results: the reader narrows the term, which is
          // faster than scrolling, and the list screens already exist for browsing.
          if (!group.isComplete)
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 2, 4, 0),
              child: Text(
                strings.plural('search.more', group.total - group.hits.length),
                style: muted,
              ),
            ),
        ],
        if (answer.skipped.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 28, 4, 0),
            child: Text(
              strings('search.skipped', {
                'groups': answer.skipped
                    .map((skip) => strings('search.groups.${skip.type}'))
                    .join(strings.isArabic ? '، ' : ', '),
              }),
              style: muted,
            ),
          ),
      ],
    );
  }
}

/// The way in, from the app bar of whichever tab the reader is on.
///
/// Search is on the main tabs only. From a detail screen the reader is reading one record,
/// and a search icon there competes with the back arrow for the same intent.
class SearchButton extends StatelessWidget {
  const SearchButton({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return IconButton(
      icon: const Icon(Icons.search_rounded),
      tooltip: strings('search.title'),
      onPressed: () => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => SearchScreen(auth: auth, filters: filters),
        ),
      ),
    );
  }
}
