/// One box, every page and every kind of record the reader may open. Opened from a center, what that
/// holds alone.
///
/// A page is found by its name in either language, before any record: at once where this app names
/// the page, and with the answer where only the server does.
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
import '../../l10n/strings.dart';
import '../../models/records.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/reading.dart';
import '../widgets/states.dart';
import 'customers_screen.dart';
import 'legal/legal_links.dart';
import 'legal/legal_modules.dart';
import 'legal/legal_pages.dart';
import 'named_pages.dart';
import 'purchase_orders_screen.dart';
import 'record_detail_screens.dart';
import 'shell_screen.dart';
import 'enterprise/enterprise_nav.dart';
import 'strategy/strategy_nav.dart';
import 'workforce/workforce_nav.dart';
import 'suppliers_screen.dart';

/// What a search inside one center looks through, in place of everything.
class SearchOfACenter {
  const SearchOfACenter({
    required this.hint,
    required this.ask,
    required this.pages,
    this.notAsked,
    this.leadsTo,
  });

  /// The key of what stands in the empty box.
  final String hint;

  /// The records of the center by a word in them. Null where nothing is in view to ask of, and then
  /// [notAsked] says why.
  final Future<SearchAnswer?> Function(String term) ask;
  final String? notAsked;
  final List<NamedPage> Function(BuildContext context) pages;

  /// Whether a hit opens a page here. One that does not is a line of text.
  final bool Function(BuildContext context, String link)? leadsTo;
}

class SearchScreen extends StatefulWidget {
  const SearchScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.within,
    this.pages = const [],
    this.term = '',
  });

  final AuthController auth;
  final FiltersController filters;

  /// What was typed already where the reader comes from.
  final String term;

  /// The pages outside the centers that this reader may open: the tabs and the menu.
  final List<NamedPage> pages;

  /// The center whose records and pages alone are searched. Null for the search over everything.
  final SearchOfACenter? within;

  /// The server's own floor. Below it the endpoint answers 422, so the screen does not ask.
  static const int minimumTerm = 2;

  static const Duration debounce = Duration(milliseconds: 220);

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> with FollowsReading<SearchScreen> {
  final TextEditingController _field = TextEditingController();
  final FocusNode _focus = FocusNode();

  Timer? _pending;

  /// Which request the screen is waiting for. An answer that arrives carrying anything but
  /// the current number is an answer to a term the reader has already moved on from, and is
  /// dropped rather than rendered.
  int _issued = 0;

  SearchAnswer? _answer;

  /// The center had nothing in view to ask of.
  bool _isAskedOfNobody = false;
  String _term = '';
  bool _busy = false;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    // The reader came here to type, or did already.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      if (widget.term.isEmpty) return _focus.requestFocus();
      _field.text = widget.term;
      _onChanged(widget.term);
    });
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

  /// What was found belongs to whoever was reading, and to what they might see then.
  @override
  void forgetAnswer() {
    _issued++;
    _answer = null;
  }

  @override
  Future<void> refresh() async {
    if (_term.length >= SearchScreen.minimumTerm) await _run(_term);
  }

  Future<void> _run(String term) async {
    final mine = ++_issued;
    asksAnother();

    try {
      final answer = switch (widget.within) {
        final center? => await center.ask(term),
        null => await widget.auth.records.search(term),
      };
      if (!mounted || mine != _issued) return;
      setState(() {
        _answer = answer;
        _isAskedOfNobody = answer == null;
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

  /// Whether the page of what was found is this reader's. A record that leads by an address is asked of the
  /// links, which know every page of the center.
  bool _isOpen(String type, SearchHit hit) =>
      (hit.link != null && (widget.within?.leadsTo?.call(context, hit.link!) ?? true)) ||
      type == 'consolidation_group' ||
      widget.auth.opensPage(type.replaceAll('_', '-'));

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
    openPage(context, destination);
  }

  /// More than this of one name is a word that everything is called by, and another word tells them
  /// apart.
  static const int _pagesShown = 6;

  /// What of the pages is called by the words on the screen. Those the server named came with the
  /// last answer, so they are left out while the next one is on its way.
  List<NamedPage> _pages(BuildContext context) => [
    ...pagesCalled([
      ...widget.pages,
      if (widget.within case final center?)
        ...center.pages(context)
      else if (!widget.auth.fromOutside) ...[
        ...pagesOfTheCenter(context, widget.auth, widget.filters, inside: false),
        ...pagesOfStrategy(context, widget.auth, widget.filters, inside: false),
        ...pagesOfWorkforce(context, widget.auth, widget.filters, inside: false),
        ...pagesOfEnterprise(context, widget.auth, widget.filters, inside: false),
      ],
    ], _term),
    if (!_busy)
      for (final (:to, :title, :within) in _answer?.pages ?? const <PageHit>[])
        if (legalLink(context, to, auth: widget.auth, filters: widget.filters) case final open?)
          NamedPage(title: title, within: within, names: const [], open: (_) => open()),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('search.title'))),
      body: Column(
        children: [
          // On the ground of the page and inside its gutters, in sight while what was found is read.
          Padding(
            padding: pageRoom(context, above: 0, below: 0).copyWith(bottom: Space.two),
            child: FindField(
              says: strings(widget.within?.hint ?? 'search.hint'),
              controller: _field,
              focus: _focus,
              onChanged: _onChanged,
              onSubmitted: (value) {
                _pending?.cancel();
                final term = value.trim();
                if (term.length >= SearchScreen.minimumTerm) _run(term);
              },
            ),
          ),
          Expanded(
            child: NotificationListener<ScrollStartNotification>(
              // The keyboard goes with the first pull at what was found.
              onNotification: (pull) {
                if (pull.dragDetails != null) _focus.unfocus();

                return false;
              },
              child: _body(context, strings),
            ),
          ),
        ],
      ),
    );
  }

  /// Before anything is looked for: where this reader can go, the places of the app first.
  Widget _places(BuildContext context, Strings strings) {
    final places = widget.within?.pages(context) ?? widget.pages;
    final quiet = context.type.bodySmall;
    final groups = <String?, List<NamedPage>>{};
    for (final one in places) {
      groups.putIfAbsent(widget.within == null ? one.within : null, () => []).add(one);
    }

    // A center that has one way in stands with the others of its kind, and not under a heading of its own.
    final alone = [
      for (final MapEntry(key: name, value: own) in groups.entries)
        if (name != null && own.length == 1) own.single,
    ];
    if (alone.length > 2) groups.removeWhere((name, own) => name != null && own.length == 1);
    Widget sheet(String name, List<NamedPage> own) => RowPanel(
      title: name,
      children: [
        for (final page in own)
          EntryRow(
            name: page.title,
            lead: page.sign == null ? null : SignMark(page.sign!),
            goesOn: true,
            onTap: () => page.open(context),
          ),
      ],
    );

    return PageBody(
      hasSides: true,
      isMain: false,
      pieces: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: Text(strings('search.prompt'), style: quiet),
        ),
        Sides([
          if (alone.length > 2) sheet(strings('search.groups.center'), alone),
          for (final (at, MapEntry(key: name, value: own)) in groups.entries.indexed)
            if (at.isOdd)
              Aside(sheet(name ?? strings('search.groups.page'), own))
            else
              sheet(name ?? strings('search.groups.page'), own),
        ]),
      ],
    );
  }

  /// The sign and the hue of each kind of record, so that a kind is known before its name is read.
  static (IconData, HueStep Function(Spectrum hues)) _kindOf(String type) => switch (type) {
    'page' => (Signs.map, (hues) => hues.mute),
    'order' => (Signs.cart, (hues) => hues.violet),
    'invoice' => (Signs.receipt, (hues) => hues.violet),
    'customer' => (Signs.people, (hues) => hues.orchid),
    'supplier' => (Signs.truck, (hues) => hues.azure),
    'purchase_order' => (Signs.box, (hues) => hues.amber),
    'product' => (Signs.tag, (hues) => hues.amber),
    'consolidation_group' => (Signs.layers, (hues) => hues.azure),
    _ => (Signs.scale, (hues) => hues.sky),
  };

  Widget _body(BuildContext context, Strings strings) {
    final muted = context.type.bodySmall?.copyWith(color: context.shades.text2);

    if (_term.length < SearchScreen.minimumTerm) return _places(context, strings);

    final formats = Formats(Localizations.localeOf(context).languageCode);
    final pages = _pages(context);
    final answer = _failed ? null : _answer;

    // "+4 more" rather than a page of results: the reader narrows the term, which is
    // faster than scrolling, and the list screens already exist for browsing.
    Widget group(String type, String name, int total, List<Widget> rows, {int left = 0}) {
      final (sign, hue) = _kindOf(type);

      return RowPanel(
        title: name,
        beside: Row(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.two,
          children: [
            Text(formats.count(total), style: context.type.titleSmall),
            SignMark(sign, hue: hue, size: 34),
          ],
        ),
        foot: left > 0
            ? Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.three),
                child: Text(strings.plural('search.more', left), style: muted),
              )
            : null,
        children: rows,
      );
    }

    // One after the other beside each other where there is room, so that the first of them stay in sight.
    var at = 0;
    Widget sheetOf(SearchGroup found) => group(
      found.type,
      switch (found.label) {
        final own? => strings.isArabic ? own.ar : own.en,
        null => strings('search.groups.${found.type}'),
      },
      found.total,
      [
        for (final hit in found.hits)
          EntryRow(
            name: hit.title,
            about: hit.subtitle,
            figure: hit.date == null ? null : Text(formats.dateShort(hit.date), style: muted),
            onTap: _isOpen(found.type, hit) ? () => _open(found.type, hit) : null,
          ),
      ],
      left: found.isComplete ? 0 : found.total - found.hits.length,
    );

    return PageBody(
      hasSides: true,
      pieces: [
        Sides([
          if (pages.isNotEmpty)
            group('page', strings('search.groups.page'), pages.length, [
              for (final page in pages.take(_pagesShown))
                EntryRow(
                  name: page.title,
                  about: page.within,
                  goesOn: true,
                  onTap: () => page.open(context),
                ),
            ], left: pages.length - _pagesShown),
          if (_failed)
            Padding(
              padding: const EdgeInsets.only(top: 28),
              child: StateBlock(
                state: LoadState.error,
                body: strings('search.failed'),
                onRetry: () => _run(_term),
              ),
            ),
          // The word plus the shape of what is coming, rather than a spinner over a blank page.
          if (_busy && answer == null) ...[
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: Space.two),
              child: Text(strings('search.searching'), style: muted),
            ),
            const PanelSkeleton(panel: false, rows: 5, scrollable: false),
          ],
          if (widget.within?.notAsked case final why? when _isAskedOfNobody)
            Padding(
              padding: const EdgeInsets.fromLTRB(6, 16, 6, 0),
              child: ProseText(strings(why), style: muted),
            ),
          if (answer != null && answer.isEmpty && pages.isEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 28),
              child: Blank(title: strings('search.nothing', {'term': _term}), sign: Signs.search),
            ),
          for (final found in answer?.groups ?? const <SearchGroup>[])
            (at++).isOdd ? Aside(sheetOf(found)) : sheetOf(found),
          if (answer != null && answer.skipped.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(6, Space.three, 6, 0),
              child: Text(
                strings('search.skipped', {
                  'groups': answer.skipped
                      .map((skip) => strings('search.groups.${skip.type}'))
                      .join(strings.isArabic ? '، ' : ', '),
                }),
                style: muted,
              ),
            ),
        ]),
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
      icon: const Icon(Signs.search),
      tooltip: strings('search.title'),
      onPressed: () {
        final pages = ShellScreen.pagesAt(context);
        openPage(context, SearchScreen(auth: auth, filters: filters, pages: pages));
      },
    );
  }
}
