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
/// capability probe — are deliberately not offered.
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

import '../../core/formats.dart';
import '../../core/api_client.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/company_chip.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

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
      appBar: AppBar(title: ScreenTitle(strings('odoo.title'))),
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
    final colors = PremierColors.of(context);

    if (accounts.isEmpty) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 48),
          StateBlock(
            state: LoadState.empty,
            title: strings('odoo.empty'),
            body: strings('odoo.emptyBody'),
          ),
        ],
      );
    }

    final selected = accountById(accounts, _selectedId);
    final attention = keysNeedingAttention(accounts);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
      children: [
        Text(
          strings.plural('odoo.nAccounts', accounts.length),
          style: Theme.of(context).textTheme.titleMedium,
        ),
        const SizedBox(height: 4),
        Text(
          strings('odoo.lead'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
        const SizedBox(height: 14),

        if (attention.isNotEmpty) ...[
          _KeyAttentionNotice(accounts: attention, onPick: _select),
          const SizedBox(height: 14),
        ],

        // The list, with one account chosen. Always drawn, even for a single connected
        // account: a reader who has one today and two next month should not meet a differently
        // shaped screen on the day the second arrives, and the row is what names the account
        // every panel below it is about.
        SectionCard(
          title: strings('odoo.account'),
          child: Column(
            children: [
              for (final account in accounts)
                _AccountRow(
                  account: account,
                  selected: account.id == _selectedId,
                  onTap: () => _select(account.id),
                ),
            ],
          ),
        ),

        if (selected != null) ...[
          const SizedBox(height: 14),
          _AccountFacts(account: selected),
          const SizedBox(height: 14),
          _HostCard(account: selected),
          const SizedBox(height: 14),
          _KeyCard(account: selected),
          const SizedBox(height: 14),
          _HealthCard(account: selected),
          const SizedBox(height: 14),
          _CompaniesCard(account: selected),
          const SizedBox(height: 14),
          // The two diagnostic panels together, and this one first: what the account was shown
          // to be able to do is the question the sync card's failures are answers about.
          // P2: which protocol and which Odoo version this account speaks. Read-only here —
          // choosing one decides how this server talks to somebody else's accounting system,
          // and that decision costs the password again, which this screen does not ask for.
          _ProtocolCard(
            account: selected,
            diagnosis: _detailsFor == selected.id ? _diagnosis : null,
          ),
          const SizedBox(height: 14),
          _CapabilityCard(diagnosis: _diagnosis),
          const SizedBox(height: 14),
          _SyncCard(account: selected, diagnosis: _diagnosis),
          const SizedBox(height: 14),
          _ModelsCard(
            // Only ever this account's own answer: `_detailsFor` is the account the two
            // panels below were fetched for, and anything else draws as not-yet-arrived.
            models: _detailsFor == selected.id ? _models : null,
            error: _detailsFor == selected.id ? _modelsError : null,
          ),
          const SizedBox(height: 14),
          _HoldsCard(
            account: selected,
            inventory: _detailsFor == selected.id ? _inventory : null,
            error: _detailsFor == selected.id ? _inventoryError : null,
          ),
        ],
      ],
    );
  }
}

/// The accounts whose key is expiring or has expired, named rather than counted.
class _KeyAttentionNotice extends StatelessWidget {
  const _KeyAttentionNotice({required this.accounts, required this.onPick});

  final List<OdooAccount> accounts;
  final void Function(int id) onPick;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final tone = accounts.any((account) => account.key.expired) ? colors.negative : colors.warning;

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: tone.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: tone.withValues(alpha: 0.32)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Icons.vpn_key_outlined, size: 18, color: tone),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  strings('odoo.keyAttention'),
                  style: TextStyle(color: tone, fontSize: 13.5, fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(strings('odoo.keyAttentionBody'), style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 8),
          // Each account by name, and tapping it selects it, because the notice's whole job is
          // to answer "whose key" — a counted banner sends the reader hunting down the list,
          // which with several accounts connected is the complaint this screen answers.
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final account in accounts)
                ActionChip(
                  onPressed: () => onPick(account.id),
                  label: Text('${isolated(account.name)} · ${_keyWhen(strings, account.key)}'),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

/// How long one key has, in words: expired, a count of days, or "not recorded".
///
/// Shared by the notice and the key card so the two cannot disagree. Never a bare number of
/// days: `days_remaining` is null for a key whose expiry was never recorded, and nought days is
/// a different fact from no date at all.
String _keyWhen(Strings strings, OdooKeyState key) {
  if (!key.installed) return strings('odoo.keyMissing');
  if (key.expired) return strings('odoo.keyExpired');

  final days = key.daysRemaining;
  if (days == null) return strings('odoo.keyNoExpiry');

  return strings.plural('odoo.keyDays', days);
}

/// The tone a key's urgency is drawn in, per theme.
Color _keyColor(BuildContext context, KeyUrgency urgency) {
  final colors = PremierColors.of(context);

  return switch (urgency) {
    KeyUrgency.fine => colors.positive,
    KeyUrgency.soon => colors.warning,
    KeyUrgency.expired => colors.negative,
    // Not positive and not negative: a key with no recorded expiry is a fact nobody has, and
    // the muted tone says exactly that rather than guessing which way it leans.
    KeyUrgency.unknown => colors.muted,
  };
}

/// One account in the list: its name, whether it is reading, and what its own key is doing.
class _AccountRow extends StatelessWidget {
  const _AccountRow({required this.account, required this.selected, required this.onTap});

  final OdooAccount account;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final urgency = keyUrgency(account.key);

    return Semantics(
      selected: selected,
      button: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          decoration: BoxDecoration(
            color: selected ? colors.brand.withValues(alpha: 0.10) : Colors.transparent,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: selected
                  ? colors.brand.withValues(alpha: 0.45)
                  : colors.subtle.withValues(alpha: 0.25),
            ),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      // The owner's own label for the account, in whichever script he typed
                      // it, without dragging the row's alignment with it.
                      isolated(account.name),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleSmall
                          ?.copyWith(fontWeight: selected ? FontWeight.w800 : FontWeight.w600),
                    ),
                  ),
                  if (selected)
                    UprightIcon(Icons.check_circle_rounded, size: 17, color: colors.brand),
                ],
              ),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  StatusChip(
                    strings(account.isActive ? 'odoo.reading' : 'odoo.disabled'),
                    tone: account.isActive ? colors.positive : colors.muted,
                  ),
                  if (account.isDemo) StatusChip(strings('odoo.demo'), tone: colors.warning),
                  StatusChip(_keyWhen(strings, account.key), tone: _keyColor(context, urgency)),
                  // The count of companies is said here as well as listed below, because the
                  // row is what a reader compares two accounts on and "which of these holds
                  // the companies I am looking for" is the comparison.
                  StatusChip(
                    strings.plural('odoo.nCompanies', account.companies.length),
                    tone: colors.subtle,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What this account points at, and whether Odoo has confirmed it cannot be written to.
class _AccountFacts extends StatelessWidget {
  const _AccountFacts({required this.account});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final verified = account.readOnlyVerifiedAt;

    return SectionCard(
      title: isolated(account.name),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _Fact(label: strings('odoo.address'), value: breakable(account.baseUrl), ltr: true),
          if (account.databaseName case final database? when database.isNotEmpty)
            _Fact(label: strings('odoo.database'), value: database, ltr: true),
          const SizedBox(height: 8),
          // Said in words, in both directions. "Verified" with no date beside it reads as a
          // standing property; it is a thing that happened once, and an account nobody has
          // asked is not an account Odoo has denied.
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(
                verified == null ? Icons.help_outline_rounded : Icons.verified_outlined,
                size: 16,
                color: verified == null ? colors.muted : colors.positive,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  verified == null
                      ? strings('odoo.readOnlyUnverified')
                      : strings('odoo.readOnlyVerified', {'date': formats.date(verified)}),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// This account's own key: when it expires, and nothing else.
/// Whether this account's own host has been approved for it.
///
/// Read-only, like everything on this screen, and for the reason `OdooAdminRepository`'s docblock
/// gives at length: source and credential administration is a written parity exception, and the
/// screen that decides a destination belongs at a desk. What belongs on a phone is the answer to
/// *what is connected and why is it not reading*, and this is half of that answer.
///
/// Both host questions must say yes before an account reads anything — may this installation
/// reach the host at all, and may this account use it — so an owner looking at an account that is
/// connected, keyed and reading nothing deserves to be told which of the two said no, rather than
/// being left to conclude the synchronisation is broken.
///
/// Three states and not two. Approved **by nobody** is the grandfathered row, written when
/// approval records were introduced from the host the connection was already using; drawing it as
/// approved would turn a record of what was already happening into a decision somebody made.
class _HostCard extends StatelessWidget {
  const _HostCard({required this.account});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final host = account.host;

    final tone = !host.approved
        ? colors.warning
        : host.approvedByAPerson
        ? colors.positive
        : colors.warning;

    final label = !host.approved
        ? strings('odoo.host.notApproved')
        : host.approvedByAPerson
        ? strings('odoo.host.approved')
        : strings('odoo.host.grandfathered');

    return SectionCard(
      title: strings('odoo.host.title'),
      trailing: StatusChip(label, tone: tone),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _Fact(label: strings('odoo.host.host'), value: host.host ?? '—'),
          const SizedBox(height: 8),
          // The server's own sentence, in the reader's own language. A wording of this app's own
          // would be a second sentence free to drift from the rule it describes.
          Text(
            Localizations.localeOf(context).languageCode == 'ar' ? host.messageAr : host.message,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
          const SizedBox(height: 8),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Icons.lock_outline_rounded, size: 16, color: colors.muted),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  strings('odoo.host.webOnly'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _KeyCard extends StatelessWidget {
  const _KeyCard({required this.account});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final key = account.key;

    return SectionCard(
      title: strings('odoo.key'),
      trailing: StatusChip(_keyWhen(strings, key), tone: _keyColor(context, keyUrgency(key))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Each account's own expiry, from its own block. Odoo caps a key at three months and
          // every connected account therefore stops reading every quarter unless somebody
          // replaces its key — with several accounts that is several dates, each belonging to a
          // named account, which is why nothing here is computed across accounts.
          if (key.installed)
            _Fact(
              label: strings('odoo.keyExpiry'),
              value: key.expiresAt == null
                  ? strings('odoo.keyNoExpiry')
                  : formats.date(key.expiresAt),
            ),
          const SizedBox(height: 8),
          // Not decoration. The key is encrypted on the server, hidden from serialisation and
          // decrypted only inside `OdooClient`; nothing in this app has ever been able to read
          // one, and `OdooKeyState` does not even parse the last four characters the server
          // does publish. Saying so is what stops the next reader wondering where it is and
          // somebody adding a field to show it.
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Icons.lock_outline_rounded, size: 16, color: colors.muted),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  strings('odoo.keyPrivate'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// What the last check said, and whether this account's breaker is open.
class _HealthCard extends StatelessWidget {
  const _HealthCard({required this.account});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final health = account.health;
    final state = health.state;

    final tone = switch (state) {
      'healthy' => colors.positive,
      'degraded' => colors.warning,
      'failing' => colors.negative,
      _ => colors.muted,
    };

    return SectionCard(
      title: strings('odoo.health'),
      trailing: StatusChip(
        // The server's own word where this app has a sentence for it, and the word itself
        // where it does not — a state nobody has translated should read as the state, not as
        // `odoo.states.whatever`.
        state == null ? strings('odoo.healthUnchecked') : strings.or('odoo.states.$state', state),
        tone: tone,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            health.checkedAt == null
                ? strings('odoo.healthUnchecked')
                : strings('odoo.healthCheckedAt', {'date': formats.dateTime(health.checkedAt)}),
            style: Theme.of(context).textTheme.bodySmall,
          ),
          if (health.consecutiveFailures > 0) ...[
            const SizedBox(height: 8),
            _Fact(
              label: strings('odoo.healthFailures'),
              value: formats.count(health.consecutiveFailures),
            ),
          ],
          if (health.circuitState == 'open') ...[
            const SizedBox(height: 8),
            StatusChip(strings('odoo.circuitOpen'), tone: colors.negative),
          ],
          if (health.lastError case final error? when error.isNotEmpty) ...[
            const SizedBox(height: 10),
            // Already through `Redactor::string` on the server, which is what makes it
            // printable at all: it is the one line on the card that says why an account
            // stopped reading, and without it a failing account is a red chip and a shrug.
            Text(
              error,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.negative),
            ),
          ],
        ],
      ),
    );
  }
}

/// What this account was last SHOWN to be able to do, rung by rung.
///
/// The health chip above says one word, and one word is how an account whose every field
/// discovery failed came to read as sound: `healthy` was written from a probe whose only test
/// was that nothing threw. The ladder is the evidence behind that word, and it is drawn rather
/// than summarised — including the rungs that were never reached, which are a third answer and
/// not a failure.
///
/// Read from the diagnostics payload, so it is what the last test recorded and not a fresh call:
/// a screen that reaches Odoo to draw itself cannot be opened while Odoo is the broken thing.
/// Which protocol and which Odoo version this account speaks — P2.
///
/// The owner's report was that there is no way to see or choose either. The handset shows; the
/// choosing is on the web, because it costs the password again and this screen is for reading.
///
/// Three facts, drawn apart. What the account speaks, what the server answered when it was last
/// asked, and what the owner pinned — because the state worth seeing is the three disagreeing. A
/// single line saying "Odoo 19" would hide whether that was detected or assumed.
class _ProtocolCard extends StatelessWidget {
  const _ProtocolCard({required this.account, required this.diagnosis});

  final OdooAccount account;
  final Map<String, dynamic>? diagnosis;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    // The series the server reported about itself, where a test has read one.
    final detectedSeries = mapOf(diagnosis?['server'])['series'] as String?;

    final rows = <(String, String)>[
      (
        strings('odoo.protocol.speaking'),
        strings.or(
          'odoo.protocol.name.${account.protocol ?? 'json2'}',
          account.protocol ?? 'json2',
        ),
      ),
      (
        strings('odoo.protocol.detectedProtocol'),
        account.detectedProtocol == null
            ? strings('odoo.protocol.neverProbed')
            : strings.or(
                'odoo.protocol.name.${account.detectedProtocol}',
                account.detectedProtocol!,
              ),
      ),
      (
        strings('odoo.protocol.detectedSeries'),
        detectedSeries ?? strings('odoo.protocol.neverProbed'),
      ),
      (
        strings('odoo.protocol.configuredSeries'),
        account.configuredSeries ?? strings('odoo.protocol.followsTheServer'),
      ),
    ];

    return SectionCard(
      title: strings('odoo.protocol.title'),
      subtitle: strings('odoo.protocol.hint'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (label, value) in rows)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
                  const SizedBox(height: 2),
                  // Isolated: a protocol name is Latin and a version is a number, and both sit
                  // inside an Arabic card. Without this the hyphen in `JSON-2` and the dot in
                  // `19.0` jump to the wrong end of the line.
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(
                        value,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          fontWeight: FontWeight.w600,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          Text(
            strings('odoo.protocol.changeOnTheWeb'),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ),
    );
  }
}

class _CapabilityCard extends StatelessWidget {
  const _CapabilityCard({required this.diagnosis});

  final Map<String, dynamic>? diagnosis;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final rungs = (diagnosis?['capabilities'] as List?)?.whereType<Map>().toList() ?? const [];
    final checkedAt = diagnosis?['capabilities_checked_at'] as String?;

    // Nothing has been asked. Said outright, because an empty ladder drawn as a list of blanks
    // reads as a list of passes.
    if (rungs.isEmpty) {
      return SectionCard(
        title: strings('odoo.capabilityLadder'),
        child: Text(
          strings('odoo.capabilityNeverChecked'),
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
      );
    }

    final required = rungs.where((r) => r['required'] == true);
    final verified = required.every((r) => r['state'] == 'passed');

    return SectionCard(
      title: strings('odoo.capabilityLadder'),
      trailing: StatusChip(
        verified ? strings('odoo.capabilityVerified') : strings('odoo.capabilityNotVerified'),
        tone: verified ? colors.positive : colors.negative,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (checkedAt != null)
            Text(
              strings('odoo.capabilityCheckedAt', {'date': formats.dateTime(checkedAt)}),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final raw in rungs) ...[
            const SizedBox(height: 10),
            Builder(
              builder: (context) {
                final rung = raw.cast<String, dynamic>();
                final state = rung['state'] as String?;
                final title = (rung['title'] as Map?)?.cast<String, dynamic>() ?? const {};
                final detail = strings.isArabic ? rung['detail_ar'] : rung['detail'];

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        StatusChip(
                          strings.or('odoo.capabilityState.${state ?? 'not_attempted'}', '$state'),
                          tone: switch (state) {
                            'passed' => colors.positive,
                            'failed' => colors.negative,
                            _ => colors.muted,
                          },
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            '${strings.isArabic ? title['ar'] : title['en']}',
                            style: theme.textTheme.bodyMedium?.copyWith(
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                    if (detail is String && detail.isNotEmpty) ...[
                      const SizedBox(height: 3),
                      Text(detail, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
                    ],
                  ],
                );
              },
            ),
          ],
        ],
      ),
    );
  }
}

/// The companies under this account — the organising the owner asked for.
class _CompaniesCard extends StatelessWidget {
  const _CompaniesCard({required this.account});

  final OdooAccount account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return SectionCard(
      title: strings('odoo.companies'),
      child: account.companies.isEmpty
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(strings('odoo.companiesNone'), style: Theme.of(context).textTheme.bodyMedium),
                const SizedBox(height: 4),
                Text(
                  strings('odoo.companiesNoneBody'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final held in account.companies)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 6,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        // The company object, never its id.
                        //
                        // `CompanyChip` resolves a bare id against the reader's own grant,
                        // which is right for a list row and exactly wrong here: this endpoint
                        // reads the companies unscoped because an owner who has just added a
                        // second account has not been granted its companies yet, and an
                        // id-resolving chip would draw nothing for them — leaving the newest
                        // account looking empty on the one screen whose job is to show what it
                        // holds. Cluster E hit the same thing on the web and made the same
                        // call.
                        //
                        // Not `companyRowChip`, for the same class of reason: that helper hides
                        // the chip when the reader's scope covers one company, which is right
                        // for a record row and would blank this card for exactly the reader
                        // most likely to be organising a second account.
                        CompanyChip(company: held.company, labelled: false),
                        // Only the unusual side of each state is drawn. A chip on every company
                        // saying "yes, shown" and "yes, active" would be the same two words
                        // down the whole card; what a reader is looking for is the company that
                        // is not where they expect it to be. See [AccountCompany] for why the
                        // two are not one flag.
                        if (!held.isSelected)
                          StatusChip(strings('odoo.companyHidden'), tone: colors.muted),
                        if (!held.isActive)
                          StatusChip(strings('odoo.companyInactive'), tone: colors.warning),
                      ],
                    ),
                  ),
              ],
            ),
    );
  }
}

/// When the first full read finished, and what is still outstanding on this account.
/// What this account's synchronisation is doing, and — when it is doing nothing — why.
///
/// This card used to say two things: when the first synchronisation finished, and how many errors
/// are unresolved. That is the owner's own complaint in miniature. They added a second account,
/// every data set failed, and the screens told them *how many* failures there were and nothing
/// about what to do, so the count was the whole message.
///
/// So the count stays — it is a real measure of how persistent a problem is — and above it goes
/// the answer: the setup step standing in the way if one is, otherwise the cause the data sets are
/// failing on, with what to do about it. Both sentences are written by the server in both
/// languages, because the alternative is a second place to keep the Arabic in step with the rule
/// it describes.
class _SyncCard extends StatelessWidget {
  const _SyncCard({required this.account, this.diagnosis});

  final OdooAccount account;

  /// The server's answer to *what is wrong with this account*, or null where none arrived.
  final Map<String, dynamic>? diagnosis;

  /// A sentence the server wrote in both languages, in the reader's.
  static String _said(BuildContext context, Object? pair) {
    final both = mapOf(pair);
    final language = Localizations.localeOf(context).languageCode;

    return (both[language] ?? both['en'] ?? '') as String;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final first = account.initialSyncCompletedAt;
    final text = Theme.of(context).textTheme;

    final answer = mapOf(diagnosis);
    final blocking = answer['blocking'] == null ? null : mapOf(answer['blocking']);
    // The cause the most data sets are failing on. The server has already grouped them, so this
    // is the first row and not a calculation.
    final failures = (answer['failures'] as List<dynamic>? ?? const []);
    final worst = failures.isEmpty ? null : mapOf(failures.first);

    // What threw, where in the step, and what it said — already redacted by the server.
    //
    // Every category's advice ends by naming the sanitised message and the stage, and until an
    // owner photographed a real account in this state neither was on either screen: *the cause of
    // this failure has not been classified* was a true sentence nobody could act on. Joined into
    // one line rather than laid out in a grid, because on a phone this is a line to read.
    final last = mapOf(answer['last_error']);
    final evidence = [
      if (last['exception'] != null) '${strings('odoo.diagnosis.threw')}: ${last['exception']}',
      if (last['stage'] != null) '${strings('odoo.diagnosis.stage')}: ${last['stage']}',
      if (last['message'] != null) '${last['message']}',
    ].join(' · ');

    return SectionCard(
      title: strings('odoo.sync'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (blocking != null) ...[
            Text(
              strings('odoo.diagnosis.blocked'),
              style: text.titleSmall?.copyWith(color: colors.warning),
            ),
            const SizedBox(height: 4),
            Text(
              '${strings('odoo.diagnosis.nextStep')}: ${blocking['step_title'] ?? ''}',
              style: text.bodySmall,
            ),
            const SizedBox(height: 2),
            Text(
              '${blocking['reason_text'] ?? ''}',
              style: text.bodySmall?.copyWith(color: colors.muted),
            ),
            const SizedBox(height: 12),
          ] else if (worst != null) ...[
            Text(
              _said(context, worst['title']),
              style: text.titleSmall?.copyWith(color: colors.warning),
            ),
            const SizedBox(height: 4),
            Text(
              strings.plural('odoo.diagnosis.nDatasets', (worst['datasets'] as num?)?.toInt() ?? 0),
              style: text.bodySmall?.copyWith(color: colors.muted),
            ),
            const SizedBox(height: 4),
            Text(
              '${strings('odoo.diagnosis.whatToDo')}: ${_said(context, worst['fix'])}',
              style: text.bodySmall,
            ),
            if (evidence.isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(evidence, style: text.bodySmall?.copyWith(color: colors.muted)),
            ],
            const SizedBox(height: 12),
          ],
          Text(
            first == null
                ? strings('odoo.firstSyncNever')
                : strings('odoo.firstSync', {'date': formats.date(first)}),
            style: text.bodySmall,
          ),
          const SizedBox(height: 8),
          Text(
            account.unresolvedErrors == 0
                ? strings('odoo.noErrors')
                : strings.plural('odoo.nErrors', account.unresolvedErrors),
            style: text.bodySmall?.copyWith(
              color: account.unresolvedErrors == 0 ? colors.muted : colors.warning,
            ),
          ),
        ],
      ),
    );
  }
}

/// Which Odoo models this account's credentials can actually read.
class _ModelsCard extends StatelessWidget {
  const _ModelsCard({required this.models, required this.error});

  final Map<String, dynamic>? models;
  final ApiException? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final answer = models;

    return SectionCard(
      title: strings('odoo.models'),
      child: switch ((answer, error)) {
        (_, final failure?) => StateBlock(
          state: failure.isForbidden
              ? LoadState.forbidden
              : failure.isOffline
              ? LoadState.offline
              : LoadState.error,
        ),
        (null, _) => const PanelSkeleton(rows: 2, panel: false, scrollable: false),
        (final body?, _) => _models(context, body, strings, colors, formats),
      },
    );
  }

  Widget _models(
    BuildContext context,
    Map<String, dynamic> body,
    Strings strings,
    PremierColors colors,
    Formats formats,
  ) {
    final meta = mapOf(body['meta']);
    final probed = (meta['probed'] as num?)?.toInt() ?? 0;
    final incomplete = (meta['incomplete'] as num?)?.toInt() ?? 0;

    if (probed == 0) {
      return Text(
        strings('odoo.modelsNone'),
        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
      );
    }

    // The models that are not fully readable, named. A count of "3 incomplete" is a number to
    // go and look up somewhere this screen cannot reach; the names are the answer.
    final rows = listOf(body['data']).whereType<Map>();
    final trouble = [
      for (final row in rows)
        if (row['needed'] != false &&
            (row['available'] != true ||
                row['readable'] != true ||
                (row['missing_fields'] as List?)?.isNotEmpty == true))
          '${row['model']}',
    ];

    // What the account does as well without. Not trouble, and still worth knowing: the audit
    // checks that would read it say they could not be made.
    final without = [
      for (final row in rows)
        if (row['left_out'] == true) strings.or('odoo.dataset.${row['model']}', '${row['model']}'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _Fact(label: strings('odoo.modelsProbed'), value: formats.count(probed)),
        _Fact(label: strings('odoo.modelsIncomplete'), value: formats.count(incomplete)),
        const SizedBox(height: 8),
        if (trouble.isEmpty)
          Text(
            strings('odoo.modelsAllReadable'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.positive),
          )
        else
          Text(
            // A model name is a Latin identifier — `sale.order` — and keeps its own direction
            // inside an Arabic card.
            isolated(trouble.join('، ')),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.warning),
          ),
        if (without.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(
            strings('odoo.modelsWithout', {'names': without.join(strings.isArabic ? '، ' : ', ')}),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

/// What this account holds, and therefore why it cannot simply be removed.
///
/// The guard is surfaced here rather than routed around. `OdooConnection` refuses to be deleted
/// while it still holds anything — a `deleting` listener, registered in the Odoo service
/// provider so that no path, HTTP or console or queue, can fire the cascade as a side effect of
/// something else — because every foreign key to `odoo_connections` is `ON DELETE CASCADE` and
/// one `delete()` would take the whole mirror and the owner's own targets, inventory
/// thresholds, notification rules, tax settings and per-company staff access with it.
///
/// There is deliberately no purge control here, matching cluster E's decision on the web: an
/// account can be disabled but not erased. The owner asked for several accounts organised, not
/// for a way to erase one, and purging deletes work that is his rather than Odoo's and cannot be
/// read back from anywhere. `DELETE /admin/odoo/{id}/data` exists, unchanged, if he ever asks.
class _HoldsCard extends StatelessWidget {
  const _HoldsCard({required this.account, required this.inventory, required this.error});

  final OdooAccount account;
  final AccountDataInventory? inventory;
  final ApiException? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final held = inventory;

    return SectionCard(
      title: strings('odoo.holds'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          switch ((held, error)) {
            (_, final failure?) => StateBlock(
              state: failure.isForbidden
                  ? LoadState.forbidden
                  : failure.isOffline
                  ? LoadState.offline
                  : LoadState.error,
            ),
            (null, _) => const PanelSkeleton(rows: 2, panel: false, scrollable: false),
            (final counts?, _) => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (!counts.holdsAnything)
                  Text(
                    strings('odoo.holdsNothing'),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                  )
                else ...[
                  _Fact(
                    label: strings('odoo.holdsMirror'),
                    value: formats.count(counts.mirrorTotal),
                  ),
                  if (counts.localConfigurationTotal > 0)
                    _Fact(
                      label: strings('odoo.holdsOwn'),
                      value: formats.count(counts.localConfigurationTotal),
                    ),
                  const SizedBox(height: 10),
                  Text(strings('odoo.removalGuard'), style: Theme.of(context).textTheme.bodySmall),
                  if (counts.localConfigurationKinds.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text(
                      strings('odoo.removalGuardOwnWork', {
                        'kinds': formats.list([
                          // The server names these by table — `sales_targets`,
                          // `inventory_thresholds` — which is the right thing for it to
                          // publish and the wrong thing to read in an Arabic sentence. Each
                          // known table has a name in both languages; one this build does not
                          // know falls through as the table name rather than being dropped,
                          // because a kind of work the owner would lose must not go unnamed
                          // just because a later migration added it.
                          for (final kind in counts.localConfigurationKinds)
                            strings.or('odoo.own.$kind', kind),
                        ]),
                      }),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.warning),
                    ),
                  ],
                ],
              ],
            ),
          },
          const SizedBox(height: 10),
          Text(
            strings('odoo.removalNotHere'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ),
    );
  }
}

/// A label and its value on one line, becoming two when they stop fitting.
class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value, this.ltr = false});

  final String label;
  final String value;

  /// For an address or a database name: it reads left to right whichever way the card runs,
  /// and without this the scheme and the path swap ends in Arabic.
  final bool ltr;

  @override
  Widget build(BuildContext context) {
    final text = Text(
      value,
      textDirection: ltr ? TextDirection.ltr : null,
      textAlign: TextAlign.end,
      style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: FigureRow(
        start: Text(
          label,
          style: Theme.of(context).textTheme.bodySmall
              ?.copyWith(color: PremierColors.of(context).muted),
        ),
        end: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 220),
          child: ltr ? Directionality(textDirection: TextDirection.ltr, child: text) : text,
        ),
      ),
    );
  }
}
