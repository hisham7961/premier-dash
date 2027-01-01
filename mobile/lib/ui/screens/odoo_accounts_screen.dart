/// The Integration Center on the handset: which Odoo accounts are connected, and what each
/// one holds.
///
/// Note 5, in the owner's words: "we talked about this before and tried to do something like
/// it — that I can connect more than one Odoo account, not just one. See what the problem is,
/// fix it and organise it. I connect more than one account and the other accounts have
/// companies in them, so the thing has to be organised."
///
/// ## What was here before: nothing
///
/// The server has been a multi-account system since its first migration —
/// `OdooConnection hasMany Company`, `ConnectionScope` keeping each account's rows out of the
/// others', and a full set of routes under `/admin/odoo/{connection}`. The web screen was the
/// part that was not: it addressed connection `1` through a constant, so a second account
/// could be created through the API and then never be seen again. Cluster E rebuilt that into
/// a list.
///
/// This handset was in a worse state than the web: no file under `mobile/lib` administered a
/// connection at all. There was nowhere on the phone that so much as named an Odoo account, so
/// "the note applies to the web and the app alike" meant a new screen rather than an edit. This
/// is it.
///
/// ## What it does and does not do
///
/// It reads. Nothing on it adds, renames, enables, disables, re-keys or removes an account, and
/// that is a decision rather than a gap — see [OdooAdminRepository] for the reason, which is
/// that a handset should not be the thing that first sends a credential to a third party.
///
/// That used to be one of two reasons; the other was that this app had no re-authentication
/// flow, so the buttons could not have worked. V4 added the flow (`ReauthSheet`), and user
/// administration on the handset now uses it. This screen stays read-only on the first reason
/// alone, as a parity exception recorded in `docs/v3/FEATURE_PARITY_MATRIX.md`. Odoo
/// itself is read-only platform-wide and nothing here changes that: not one request this screen
/// makes causes an outbound call to the owner's server. The only reads that do — `test` and the
/// capability probe — are deliberately not offered. What Odoo changed since the last reading, and a
/// comparison with what is kept here, are begun from the two screens the synchronisation card leads
/// to: they use the key the server holds and send none.
///
/// So what a reader gets on a phone is the answer to the questions the owner actually asked:
/// what is connected, which companies are under which account, whose key is about to expire,
/// and what would happen if an account were removed.
///
/// ## Every request names the account
///
/// There is no constant and no default anywhere below. The account being read is
/// [_OdooAccountsScreenState._selectedId], resolved by [resolveAccountSelection], and both
/// per-account reads are addressed to it. Where it is null — before the list has arrived, or
/// when no account is connected — no per-account request is made at all rather than one being
/// made about "the first account". A screen that reports one account's health under another
/// account's name is the defect this note is about, one layer down.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../core/money.dart' show Decimal;
import '../../data/private_odoo_repository.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart' show named;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart' show companyAccent;
import '../widgets/primitives.dart' show ScreenTitle, breakable, isolated;
import '../widgets/states.dart';
import 'account_pieces.dart';
import 'account_sync_screen.dart';
import 'comparison_screen.dart';
import 'private_odoo_card.dart';

class OdooAccountsScreen extends StatefulWidget {
  const OdooAccountsScreen({super.key, required this.auth, this.requestedAccountId});

  final AuthController auth;

  /// The account whatever opened this screen was about, when it was about one.
  ///
  /// The key-expiry reminder is the case this exists for: the notification concerns one
  /// account's key and has to land on that account rather than on whichever sorts first. The
  /// web reads the same thing out of `?connection=`; `OdooKeyReminders` carries the id in the
  /// notification's data either way.
  ///
  /// An id naming no account the reader can see is ignored rather than left selecting nothing,
  /// so a stale link from an old reminder still shows a usable screen.
  final int? requestedAccountId;

  @override
  State<OdooAccountsScreen> createState() => _OdooAccountsScreenState();
}

class _OdooAccountsScreenState extends State<OdooAccountsScreen> {
  final _view = GlobalKey<AsyncViewState<List<OdooAccount>>>();

  /// The account being read. Null until the list arrives, and null when none is connected.
  int? _selectedId;

  /// Which account the two per-account answers below belong to.
  ///
  /// Kept separately from [_selectedId] so a widget can never draw an answer under a different
  /// account's name: the moment the selection moves, these are cleared, which blanks the two
  /// panels until this account's own answers arrive. Cluster E made the same call on the web
  /// for the capability list, for the same reason — which Odoo models can be read is a property
  /// of that account's integration user and that database's installed modules, so the previous
  /// account's answer shown under this one's name is a claim about a different database.
  int? _detailsFor;

  /// Bumped on every selection change. An answer carrying an older number is dropped, because
  /// two selections in quick succession can resolve out of order and whichever finished last
  /// would otherwise be committed — under the name of whichever is selected by then.
  int _generation = 0;

  AccountDataInventory? _inventory;
  ApiException? _inventoryError;
  Map<String, dynamic>? _models;
  ApiException? _modelsError;

  /// Why the selected account is not synchronising, or null where nothing answered.
  Map<String, dynamic>? _diagnosis;

  OdooAdminRepository get _repository => OdooAdminRepository(widget.auth.api);

  /// Settle on an account once the list has arrived.
  ///
  /// Called from [AsyncView.onLoaded], so it runs after every refresh as well as the first
  /// load: an account removed from the dashboard on a computer, or newly added there, has to
  /// be able to move this screen's selection, and [resolveAccountSelection] keeps the current
  /// one wherever it still exists.
  ///
  /// The two per-account panels are re-read even when the selection has not moved, because the
  /// pull that caused this was a request to refresh the screen and those two panels are part of
  /// it. Keeping them while the list above them was replaced would make the one gesture a
  /// reader has for "is this still true?" answer for some of the screen and not the rest.
  void _settle(List<OdooAccount> accounts) {
    final next = resolveAccountSelection(
      accounts,
      requestedId: widget.requestedAccountId,
      currentId: _selectedId,
    );

    setState(() => _selectedId = next);
    _loadDetails(next);
  }

  void _select(int id) {
    if (id == _selectedId) return;

    setState(() => _selectedId = id);
    _loadDetails(id);
  }

  /// The two per-account answers, both addressed to [id].
  ///
  /// Neither failure is fatal to the screen. The inventory needs the same permission the list
  /// needed, so a refusal here is rare; the capability list can be empty for an account nobody
  /// has probed, which is a sentence rather than an error. Each panel says which of the two it
  /// is instead of showing nothing.
  Future<void> _loadDetails(int? id) async {
    final generation = ++_generation;

    setState(() {
      _detailsFor = id;
      _inventory = null;
      _inventoryError = null;
      _models = null;
      _modelsError = null;
      _diagnosis = null;
    });

    if (id == null) return;

    await Future.wait([
      _repository
          .inventory(id)
          .then((answer) {
            if (!mounted || generation != _generation) return;
            setState(() => _inventory = answer);
          })
          .catchError((Object cause) {
            if (!mounted || generation != _generation) return;
            setState(() => _inventoryError = _asApiFailure(cause));
          }),
      _repository
          .capabilities(id)
          .then((answer) {
            if (!mounted || generation != _generation) return;
            setState(() => _models = answer);
          })
          .catchError((Object cause) {
            if (!mounted || generation != _generation) return;
            setState(() => _modelsError = _asApiFailure(cause));
          }),
      // Why this account is not synchronising. A refusal is not fatal and not reported as an
      // error either: the card falls back to what it always said, which is the error count.
      // A screen that replaced a working panel with a failure because its *diagnosis* failed
      // would be a worse version of the problem this is here to fix.
      _repository
          .diagnostics(id)
          .then((answer) {
            if (!mounted || generation != _generation) return;
            setState(() => _diagnosis = mapOf(answer['data']));
          })
          .catchError((Object _) {}),
    ]);
  }

  /// `ApiException` is the failure the data layer declares, and `ApiClient._guarded` makes that
  /// true on both the happy and the unhappy path — so anything else arriving here is this
  /// screen's own fault rather than the server's, and is reported as such instead of being
  /// swallowed into a blank panel.
  ApiException _asApiFailure(Object cause) =>
      cause is ApiException ? cause : ApiException(status: 500, code: 'client', message: '$cause');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('odoo.title'))),
      body: AsyncView<List<OdooAccount>>(
        key: _view,
        load: _repository.accounts,
        onLoaded: _settle,
        // The state is not read here: `AsyncView` draws the stale notice above the content
        // itself, for every one of its call sites, so a screen that read it would be drawing
        // the same thing twice.
        builder: (context, accounts, _) => _body(context, accounts),
      ),
    );
  }

  Widget _body(BuildContext context, List<OdooAccount> accounts) {
    final strings = Strings.of(context);

    if (accounts.isEmpty) {
      return PageBody(
        pieces: [
          Tile(
            child: Blank(
              sign: Signs.link,
              title: strings('odoo.empty'),
              body: strings('odoo.emptyBody'),
            ),
          ),
        ],
      );
    }

    final selected = accountById(accounts, _selectedId);
    Widget lead(Cuts? grip) =>
        _Connected(accounts: accounts, chosen: _selectedId, onChoose: _select, grip: grip);
    if (selected == null) return PageBody(pieces: [lead(null)]);

    // Only ever this account's own answers: anything else is not there yet.
    final isOurs = _detailsFor == selected.id;
    Widget stand(Cuts? grip) => _Standing(
      account: selected,
      diagnosis: isOurs ? _diagnosis : null,
      auth: widget.auth,
      grip: grip,
    );
    final holds = _Holds(
      account: selected,
      inventory: isOurs ? _inventory : null,
      error: isOurs ? _inventoryError : null,
      onAgain: () => _loadDetails(selected.id),
    );
    final rests = _RestsOn(
      key: ValueKey(('rests', selected.id)),
      account: selected,
      diagnosis: isOurs ? _diagnosis : null,
      models: isOurs ? _models : null,
      error: isOurs ? _modelsError : null,
      onAgain: () => _loadDetails(selected.id),
      inside: PrivateOdooCard(
        key: ValueKey(('inside', selected.id)),
        account: selected,
        repository: PrivateOdooRepository(widget.auth.api),
      ),
    );

    return PageBody(
      hasSides: true,
      pieces: MediaQuery.sizeOf(context).width >= Sides.window
          ? [
              Sides([lead(null), Aside(stand(null)), holds, Aside(rests)]),
            ]
          : Gripping.isFor(context)
          ? [Gripping(above: lead, below: stand), holds, rests]
          : [lead(null), stand(null), holds, rests],
    );
  }
}

/// How long one key has, in words: expired, a count of days, no end at all, or "not recorded".
///
/// Never a bare number of days: `days_remaining` is null for a key whose expiry was never recorded, and nought days is
/// a different fact from no date at all.
String _keyWhen(Strings strings, OdooKeyState key) {
  if (!key.installed) return strings('odoo.keyMissing');
  if (key.expired) return strings('odoo.keyExpired');
  if (key.endless) return strings('odoo.keyNeverEnds');

  final days = key.daysRemaining;
  if (days == null) return strings('odoo.keyNoExpiry');

  return strings.plural('odoo.keyDays', days);
}

/// What the end of a key is to the reader. One whose end nobody recorded is neither good nor bad.
News _keyNews(OdooKeyState key) => switch (keyUrgency(key)) {
  KeyUrgency.expired => News.critical,
  KeyUrgency.soon => News.watch,
  _ => key.installed ? News.calm : News.watch,
};

/// The server sends nothing to a host nobody has approved, whatever else is known of the account. Invented data comes
/// from no host.
bool _isShutOut(OdooAccount account) =>
    account.isActive && !account.isDemo && !account.host.approved;

/// How far the stream to an account comes.
AccountStream _streamOf(OdooAccount account) => !account.isActive || _isShutOut(account)
    ? AccountStream.held
    : switch (account.health.state) {
        'healthy' => AccountStream.whole,
        'degraded' || 'failing' => AccountStream.torn,
        _ => AccountStream.unknown,
      };

/// Every connected account at the end of its own stream out of this house. One that is pressed is read below.
class _Connected extends StatelessWidget {
  const _Connected({
    required this.accounts,
    required this.chosen,
    required this.onChoose,
    required this.grip,
  });

  final List<OdooAccount> accounts;
  final int? chosen;
  final ValueChanged<int> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: Space.three,
              children: [
                const SignMark(Signs.server),
                Expanded(child: Headline(strings.plural('odoo.nAccounts', accounts.length))),
              ],
            ),
            for (final (at, account) in accounts.indexed)
              AccountOutlet(
                streams: [for (final one in accounts.skip(at)) _streamOf(one)],
                of: accounts.length,
                isChosen: account.id == chosen,
                onTap: () => onChoose(account.id),
                child: _words(context, account),
              ),
            const SizedBox(height: Space.three),
            AboveGrip(grip, child: Text(strings('odoo.lead'), style: context.type.bodySmall)),
          ],
        ),
      ),
    );
  }

  Widget _words(BuildContext context, OdooAccount account) {
    final strings = Strings.of(context);
    final key = _keyNews(account.key);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        NameText(named(account.name), style: context.type.titleMedium),
        Wrap(
          spacing: Space.three,
          runSpacing: Space.one,
          children: [
            if (!account.isActive) NewsMark(strings('odoo.disabled')),
            if (account.isDemo) NewsMark(strings('odoo.demo'), news: News.watch),
            if (_isShutOut(account)) NewsMark(strings('odoo.host.shut'), news: News.watch),
            if (key != News.calm) NewsMark(_keyWhen(strings, account.key), news: key),
            Text(
              strings.plural('odoo.nCompanies', account.companies.length),
              style: context.type.bodySmall,
            ),
          ],
        ),
      ],
    );
  }
}

/// How the chosen account stands: what stops it where something does, what to do about it, and the two ways on.
///
/// The health of the account and the failures of its data sets were two pieces that could say the same sentence. They
/// are one answer: the setup step in the way first, then what the account last met with, then what most of its data
/// sets fail on, and its state in one word where none of these is known.
class _Standing extends StatelessWidget {
  const _Standing({
    required this.account,
    required this.diagnosis,
    required this.auth,
    required this.grip,
  });

  final OdooAccount account;

  /// The server's answer to *what is wrong with this account*, or null where none arrived.
  final Map<String, dynamic>? diagnosis;
  final AuthController auth;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final health = account.health;
    final answer = mapOf(diagnosis);
    final blocking = answer['blocking'] == null ? null : mapOf(answer['blocking']);
    // The server has grouped them: the first is the cause of the most.
    final worst = switch (listOf(answer['failures'])) {
      [final first, ...] => mapOf(first),
      _ => null,
    };
    final met = saidBoth(strings, health.title);
    final cause = saidBoth(strings, worst?['title']);
    final state = health.state ?? 'unknown';
    final keyNews = _keyNews(account.key);
    final endsSoon = account.key.installed && keyNews != News.calm;

    final leads = blocking != null
        ? strings('odoo.diagnosis.blocked')
        : met.isNotEmpty
        ? met
        : cause.isNotEmpty
        ? cause
        : !account.isActive
        ? strings('odoo.disabled')
        : strings.or('odoo.states.$state', state);
    final isWrong =
        blocking != null || cause.isNotEmpty || state == 'failing' || account.key.expired;

    // Said once: what stands in the way of the whole account is often what its data sets fail on.
    final isSame = mapOf(worst?['title'])['en'] == health.title['en'];
    final fix = saidBoth(strings, health.fix);
    final remedy = saidBoth(strings, worst?['fix']);
    final last = mapOf(answer['last_error']);
    final at = health.checkedAt;
    final first = account.initialSyncCompletedAt;
    final asked = [
      ?stateBeside(strings, health, leads),
      // Said already where the state itself leads and is that nobody has looked.
      if (at != null)
        strings('odoo.lastAsked', {'when': isolated(formats.dateTime(at))})
      else if (leads != strings('odoo.states.unknown'))
        strings('odoo.healthUnchecked'),
      if (health.consecutiveFailures > 0) strings.plural('odoo.inARow', health.consecutiveFailures),
    ];

    return Tile(
      grip: grip,
      // The hue of its stream, and that of what is to be watched where something is.
      block: (hues) => isWrong
          ? hues.coral
          : !account.isActive
          ? hues.mute
          : state == 'degraded' || keyNews != News.calm || account.isDemo
          ? hues.amber
          : state == 'healthy'
          ? hues.teal
          : hues.aqua,
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;
          Widget said(String words, {TextStyle? style}) => Text(words, style: style ?? small);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              BesideGrip(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    NameText(named(account.name), style: context.type.titleSmall),
                    Text(leads, style: FigureSize.head.words(context)),
                  ],
                ),
              ),
              const SizedBox(height: Space.three),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (blocking != null) ...[
                    said(
                      '${strings('odoo.diagnosis.nextStep')}: ${blocking['step_title'] ?? ''}',
                      style: context.type.titleSmall,
                    ),
                    if (blocking['reason_text'] case final why?) said('$why'),
                    if (met.isNotEmpty) said(met, style: context.type.titleSmall),
                  ],
                  if (fix.isNotEmpty) said(fix, style: context.type.bodyMedium),
                  if (blocking == null && worst != null) ...[
                    if (met.isNotEmpty && !isSame) said(cause, style: context.type.titleSmall),
                    said(
                      strings.plural(
                        'odoo.diagnosis.nDatasets',
                        (worst['datasets'] as num?)?.toInt() ?? 0,
                      ),
                    ),
                    if (!isSame && remedy.isNotEmpty)
                      said(
                        '${strings('odoo.diagnosis.whatToDo')}: $remedy',
                        style: context.type.bodyMedium,
                      ),
                    // What threw, where in the step, and what it said, as the server redacted it: the advice for a
                    // cause nobody has classified sends the reader to these.
                    for (final (word, key) in [
                      (strings('odoo.diagnosis.threw'), 'exception'),
                      (strings('odoo.diagnosis.stage'), 'stage'),
                      (strings('odoo.diagnosis.said'), 'message'),
                    ])
                      if (last[key] case final what?) said('$word: ${isolated('$what')}'),
                  ],
                  if (health.isPaused)
                    said(switch (health.retryAt) {
                      null => strings('odoo.pausedTrying'),
                      final then => strings('odoo.pausedUntil', {
                        'when': isolated(formats.dateTime(then)),
                      }),
                    }),
                  if (endsSoon) ...[
                    said(_keyWhen(strings, account.key), style: context.type.titleSmall),
                    said(strings('odoo.keyAttentionBody')),
                  ],
                  if (asked.isNotEmpty) said(formats.facts(asked)),
                  if (health.lastError case final words? when words.isNotEmpty)
                    if (words != last['message'])
                      said('${strings('odoo.diagnosis.said')}: ${isolated(words)}'),
                  said(
                    first == null
                        ? strings('odoo.firstSyncNever')
                        : strings('odoo.firstSync', {'date': formats.date(first)}),
                  ),
                  said(
                    account.unresolvedErrors == 0
                        ? strings('odoo.noErrors')
                        : strings.plural('odoo.nErrors', account.unresolvedErrors),
                    style: account.unresolvedErrors == 0 ? small : context.type.titleSmall,
                  ),
                ],
              ),
              if (mayWatchAccounts(auth.user)) ...[
                const SizedBox(height: Space.four),
                Act(
                  strings('accountSync.open'),
                  sign: Signs.sync,
                  isWide: true,
                  onPressed: () =>
                      openPage<void>(context, AccountSyncScreen(auth: auth, accountId: account.id)),
                ),
                const SizedBox(height: Space.two),
                Act(
                  strings('accountSync.compare'),
                  sign: Signs.scale,
                  isWide: true,
                  onPressed: () =>
                      openPage<void>(context, ComparisonScreen(auth: auth, accountId: account.id)),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// What lies under this account: its companies by name, then how much is kept of it and why it cannot simply be
/// removed.
///
/// The guard is said here rather than routed around. The server refuses to remove an account that still holds
/// anything, since the whole copy and the owner's own targets, limits and rules would go with it. There is no purge
/// here, on purpose.
class _Holds extends StatelessWidget {
  const _Holds({
    required this.account,
    required this.inventory,
    required this.error,
    required this.onAgain,
  });

  final OdooAccount account;
  final AccountDataInventory? inventory;
  final ApiException? error;
  final Future<void> Function() onAgain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final held = inventory;

    return RowPanel(
      title: strings('odoo.companies'),
      children: [
        if (account.companies.isEmpty)
          Blank(
            sign: Signs.building,
            room: Room.row,
            title: strings('odoo.companiesNone'),
            body: strings('odoo.companiesNoneBody'),
          ),
        // The company as this answer has it and never by its id: whoever has just added an account has not been
        // granted its companies yet, and would see none of them.
        for (final one in account.companies)
          EntryRow(
            lead: WhoseMark(one.company.displayName, colour: companyAccent(one.company)),
            name: one.company.displayName,
            // Only what is not as one expects: shown and active is the usual.
            about: one.isSelected ? null : strings('odoo.companyHidden'),
            state: one.isActive
                ? null
                : NewsMark(strings('odoo.companyInactive'), news: News.watch),
          ),
        if (error case final failure?) ...[
          _Refused(failure, called: strings('odoo.holds'), onAgain: onAgain),
          Text(strings('odoo.removalNotHere'), style: context.type.bodySmall),
        ] else if (held == null)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: Space.four),
            child: Shape(height: 20),
          )
        else
          FoldRow(
            lead: const SignMark(Signs.archive),
            name: strings('odoo.holds'),
            about: held.holdsAnything ? strings('odoo.holdsMirror') : strings('odoo.holdsNothing'),
            figure: held.holdsAnything ? Digits(Decimal.tryParse(held.mirrorTotal)) : null,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (held.localConfigurationTotal > 0)
                  Text(
                    '${strings('odoo.holdsOwn')}: ${formats.count(held.localConfigurationTotal)}',
                    style: context.type.titleSmall,
                  ),
                if (held.holdsAnything)
                  Text(strings('odoo.removalGuard'), style: context.type.bodyMedium),
                if (held.holdsAnything && held.localConfigurationKinds.isNotEmpty)
                  Text(
                    strings('odoo.removalGuardOwnWork', {
                      // The server names these by table. One this build has no word for stands by that name: work the
                      // owner would lose does not go unnamed.
                      'kinds': formats.list([
                        for (final kind in held.localConfigurationKinds)
                          strings.or('odoo.own.$kind', kind),
                      ]),
                    }),
                    style: context.type.bodyMedium,
                  ),
                Text(strings('odoo.removalNotHere'), style: context.type.bodySmall),
              ],
            ),
          ),
      ],
    );
  }
}

/// An answer that did not come, by its name: what could not be read is never shown as nothing.
class _Refused extends StatelessWidget {
  const _Refused(this.failure, {required this.called, required this.onAgain});

  final ApiException failure;
  final String called;
  final Future<void> Function() onAgain;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      const SizedBox(height: Space.three),
      Text(called, style: context.type.titleSmall),
      StateBlock(
        state: failure.isForbidden
            ? LoadState.forbidden
            : failure.isOffline
            ? LoadState.offline
            : LoadState.error,
        isLine: true,
        onRetry: onAgain,
      ),
    ],
  );
}

/// What a reading of this account passes, in the order it is passed: the address it may go to, the key it goes with,
/// the protocol it speaks, and what was found when somebody looked. Each row says where it stands; its words open
/// under it.
class _RestsOn extends StatelessWidget {
  const _RestsOn({
    super.key,
    required this.account,
    required this.diagnosis,
    required this.models,
    required this.error,
    required this.onAgain,
    required this.inside,
  });

  final OdooAccount account;
  final Map<String, dynamic>? diagnosis;
  final Map<String, dynamic>? models;
  final ApiException? error;
  final Future<void> Function() onAgain;
  final Widget inside;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final release = mapOf(mapOf(mapOf(models)['meta'])['release']);

    return RowPanel(
      title: strings('odoo.restsOn'),
      children: [
        _host(context, strings),
        inside,
        _key(context, strings),
        ProtocolRow(account),
        _ladder(context, strings),
        if (error case final failure?)
          _Refused(failure, called: strings('odoo.models'), onAgain: onAgain)
        else if (models case final answer?)
          _models(context, strings, answer)
        else
          const Padding(
            padding: EdgeInsets.symmetric(vertical: Space.four),
            child: Shape(height: 20),
          ),
        if (release.isNotEmpty) ReleaseRow(release),
      ],
    );
  }

  /// Where the account points at, and whether it may go there. Approved by nobody is a third answer: the address was
  /// in use before approvals were kept, and nobody decided on it.
  Widget _host(BuildContext context, Strings strings) {
    final host = account.host;
    final reach = strings.isArabic ? host.reachAr : host.reach;

    return FoldRow(
      lead: const SignMark(Signs.link),
      name: strings('odoo.host.title'),
      // A host nobody can reach says so before it is opened.
      about: [?host.address, if (host.reachable == false && reach.isNotEmpty) reach].join('\n'),
      state: !host.approved
          ? NewsMark(strings('odoo.host.notApproved'), news: News.watch)
          : host.approvedByAPerson
          ? NewsMark(strings('odoo.host.approved'), news: News.good, isQuiet: true)
          : NewsMark(strings('odoo.host.grandfathered'), news: News.watch),
      within: (context) => _told(context, [
        Pairs([
          (strings('odoo.address'), breakable(account.baseUrl)),
          if (account.databaseName case final name? when name.isNotEmpty)
            (strings('odoo.database'), isolated(name)),
        ]),
        // The server's own sentences: who said yes to this address for this account, and for this house.
        Text(strings.isArabic ? host.messageAr : host.message),
        if (reach.isNotEmpty) Text(reach),
        Text(strings('odoo.host.webOnly'), style: context.type.bodySmall),
      ]),
    );
  }

  Widget _key(BuildContext context, Strings strings) {
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final key = account.key;
    final news = _keyNews(key);
    final says = saidBoth(strings, key.says);

    return FoldRow(
      lead: const SignMark(Signs.key),
      name: strings('odoo.key'),
      about: switch (key.expiresAt) {
        final on? when key.installed => '${strings('odoo.keyExpiry')}: ${formats.date(on)}',
        _ => null,
      },
      state: NewsMark(
        _keyWhen(strings, key),
        news: news == News.calm && keyUrgency(key) == KeyUrgency.fine ? News.good : news,
        isQuiet: news == News.calm,
      ),
      within: (context) => _told(context, [
        if (says.isNotEmpty) Text(says),
        // No part of a key is ever read by this app: `OdooKeyState` does not even take the four characters the server
        // publishes.
        Text(strings('odoo.keyPrivate'), style: context.type.bodySmall),
      ]),
    );
  }

  /// What the account was last shown to be able to do, rung by rung. A rung that was never reached is a third answer
  /// and no failure.
  Widget _ladder(BuildContext context, Strings strings) {
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final rungs = listOf(diagnosis?['capabilities']).whereType<Map>().map(mapOf).toList();
    final at = diagnosis?['capabilities_checked_at'] as String?;
    final isVerified = rungs
        .where((rung) => rung['required'] == true)
        .every((rung) => rung['state'] == 'passed');
    final confirmed = account.readOnlyVerifiedAt;
    final stops = rungs.where((rung) => rung['state'] == 'failed').firstOrNull;

    return FoldRow(
      lead: const SignMark(Signs.verified),
      name: strings('odoo.capabilityLadder'),
      about: rungs.isEmpty
          ? strings('odoo.capabilityNeverChecked')
          : stops == null
          ? null
          : saidBoth(strings, stops['title']),
      isAboutKept: rungs.isEmpty,
      state: rungs.isEmpty
          ? null
          : NewsMark(
              strings(isVerified ? 'odoo.capabilityVerified' : 'odoo.capabilityNotVerified'),
              news: isVerified ? News.good : News.critical,
              isQuiet: isVerified,
            ),
      within: (context) => _told(context, [
        // Said with its day: it is a thing that happened once, and an account nobody asked is not one that refused.
        Text(
          confirmed == null
              ? strings('odoo.readOnlyUnverified')
              : strings('odoo.readOnlyVerified', {'date': formats.date(confirmed)}),
        ),
        if (at != null)
          Text(
            strings('odoo.capabilityCheckedAt', {'date': formats.dateTime(at)}),
            style: context.type.bodySmall,
          ),
        for (final rung in rungs)
          EntryRow(
            name: saidBoth(strings, rung['title']),
            about: switch (strings.isArabic ? rung['detail_ar'] : rung['detail']) {
              final String words when words.isNotEmpty => words,
              _ => null,
            },
            state: NewsMark(
              strings.or(
                'odoo.capabilityState.${rung['state'] ?? 'not_attempted'}',
                '${rung['state']}',
              ),
              news: switch (rung['state']) {
                'passed' => News.good,
                'failed' => News.critical,
                _ => News.calm,
              },
              isQuiet: rung['state'] == 'passed',
            ),
          ),
      ]),
    );
  }

  /// Which models of Odoo this account's key can read: those it cannot, by name, since a count alone would have to be
  /// looked up where this phone does not reach.
  Widget _models(BuildContext context, Strings strings, Map<String, dynamic> answer) {
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final meta = mapOf(answer['meta']);
    final probed = (meta['probed'] as num?)?.toInt() ?? 0;
    final incomplete = (meta['incomplete'] as num?)?.toInt() ?? 0;
    final rows = listOf(answer['data']).whereType<Map>();
    final trouble = [
      for (final row in rows)
        // A field this release has no name for hinders nothing, and the server knows which do.
        if (row['incomplete'] as bool? ??
            row['needed'] != false &&
                (row['available'] != true ||
                    row['readable'] != true ||
                    (row['missing_fields'] as List?)?.isNotEmpty == true))
          '${row['model']}',
    ];
    // What the account does as well without: no trouble, and worth knowing.
    final without = [
      for (final row in rows)
        if (row['left_out'] == true) strings.or('odoo.dataset.${row['model']}', '${row['model']}'),
    ];

    return FoldRow(
      lead: const SignMark(Signs.layers),
      name: strings('odoo.models'),
      about: probed == 0
          ? strings('odoo.modelsNone')
          : trouble.isEmpty
          ? strings('odoo.modelsAllReadable')
          : null,
      state: trouble.isEmpty
          ? null
          : NewsMark(
              '${strings('odoo.modelsIncomplete')}: ${formats.count(incomplete)}',
              news: News.watch,
            ),
      within: (context) => _told(context, [
        if (probed > 0)
          Pairs([
            (strings('odoo.modelsProbed'), formats.count(probed)),
            (strings('odoo.modelsIncomplete'), formats.count(incomplete)),
          ]),
        // A name of Odoo's own (`sale.order`) keeps its direction, and its comma with it.
        if (trouble.isNotEmpty) Text(isolated(trouble.join(', '))),
        if (without.isNotEmpty)
          Text(
            strings('odoo.modelsWithout', {'names': without.join(strings.isArabic ? '، ' : ', ')}),
            style: context.type.bodySmall,
          ),
      ]),
    );
  }

  static Widget _told(BuildContext context, List<Widget> lines) => DefaultTextStyle.merge(
    style: context.type.bodyMedium,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: lines,
    ),
  );
}
