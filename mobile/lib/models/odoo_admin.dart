/// The connected Odoo accounts, as the Integration Center reads them.
///
/// Note 5, in the owner's words: "I connect more than one account, and the other accounts have
/// companies in them, so the thing has to be organised."
///
/// The server was always a multi-account system — `OdooConnection hasMany Company`,
/// `ConnectionScope` isolating each account's rows, and a full set of routes under
/// `/admin/odoo/{connection}`. Both clients were the part that was not. The web screen
/// addressed connection `1` by a constant and could not see a second account at all; this
/// handset had no Odoo administration screen whatsoever, so there was nowhere on the phone
/// that so much as named an account. This file is the first thing on the handset that knows
/// there is more than one.
///
/// ## Why the parsing and the choosing live here rather than in the screen
///
/// Three decisions sit in front of a list of accounts — which one is being read, what each
/// one's own key is about to do, and whether an account could be removed at all — and every
/// one of them is a decision about several accounts at once, which is the kind of thing that
/// goes wrong quietly. Written inline in a widget tree they could only be tested by a test
/// that builds a screen and then reads a string back off it. As plain functions over plain
/// data they are tested for what they answer, which is what `test/odoo_accounts_test.dart`
/// does.
///
/// They are the deliberate twins of `backend/resources/js/components/odoo/connections.js`:
/// [resolveAccountSelection] is `resolveSelection`, [keyUrgency] is `keyTone`,
/// [keysNeedingAttention] is its namesake and [accountLooksEmpty] is `looksEmpty`. The same
/// answers, so a reader who learns one client has not learned a different product.
///
/// ## The API key is not in this file
///
/// `present()` on the server publishes an `api_key` block holding `installed`, `last_four`,
/// the two dates, `days_remaining` and `expired`. The key itself is encrypted, hidden from
/// serialisation and decrypted only inside `OdooClient` — it never leaves the server, and
/// nothing here could reach it. [OdooKeyState] goes one step further and does not read
/// `last_four` either. The four characters are not the key and the web screen prints them,
/// which is right at a desk where a key is installed and replaced; no key can be installed or
/// replaced from this handset, so on a phone they would be a fragment of a credential on a
/// screen that travels in a pocket and gets photographed, bought nothing. A field that is
/// never parsed cannot be rendered by a later edit to a widget, which is a stronger promise
/// than remembering not to draw it.
library;

import 'json.dart';
import 'records.dart' show Company;

/// How urgent one account's API key is.
///
/// From 18.0 on Odoo ends the key of an ordinary user after three months, so most accounts stop
/// synchronising every quarter unless somebody replaces their key. With one account that was a single
/// date on a screen nobody had built yet. With several it is several dates, and each one belongs to a
/// named account: the urgency is computed from that account's own block and never from a
/// platform-wide "the key".
enum KeyUrgency {
  /// Installed, and with more than a fortnight to run, or without an end at all.
  fine,

  /// Installed and inside a fortnight, or not installed at all — a half-finished account.
  soon,

  /// Installed and past its expiry. This account has stopped reading.
  expired,

  /// Installed, and the server recorded no expiry date for it.
  ///
  /// Not [fine]. An account whose key has no recorded expiry cannot be scheduled for a
  /// reminder at all, so saying it is fine would be a claim the data does not support — and
  /// "missing data is never presented as zero" applies to a date as much as to a figure.
  unknown,
}

/// One account's key, as far as any client is ever told about it.
class OdooKeyState {
  const OdooKeyState({
    required this.installed,
    required this.expired,
    this.endless = false,
    this.expiresAt,
    this.daysRemaining,
    this.says,
  });

  final bool installed;
  final bool expired;

  /// The version of that Odoo gives its keys no end, or somebody has said that this one has none.
  final bool endless;

  /// ISO-8601, as the server sent it. Null when no expiry was recorded, and where there is none.
  final String? expiresAt;

  /// Null means "not recorded" or [endless], neither of which is the same as nought days.
  final int? daysRemaining;

  /// What the version of this Odoo does with the end of its keys, in both languages.
  final Map<String, dynamic>? says;

  factory OdooKeyState.from(Map<String, dynamic> map) => OdooKeyState(
    installed: map['installed'] == true,
    expired: map['expired'] == true,
    endless: map['ends'] == 'never',
    expiresAt: map['expires_at'] as String?,
    daysRemaining: (map['days_remaining'] as num?)?.toInt(),
    says: mapOf(map['asks'])['says'] is Map ? mapOf(mapOf(map['asks'])['says']) : null,
  );
}

/// How the last reading or test of this account went, and until when it is left alone after failures.
class OdooAccountHealth {
  const OdooAccountHealth({
    this.state,
    this.checkedAt,
    this.circuitState,
    this.consecutiveFailures = 0,
    this.lastError,
    this.retryAt,
    this.title = const {},
    this.fix = const {},
  });

  /// The server's own word — `healthy`, `degraded`, `failing`, `unknown`. Null where the
  /// account has never been checked, which the screen says in words rather than calling it
  /// healthy.
  final String? state;

  final String? checkedAt;
  final String? circuitState;
  final int consecutiveFailures;

  /// When Odoo is asked again after a pause. Null while nothing holds it back, and while the next
  /// request is the one that decides.
  final String? retryAt;

  /// What it met with and what to do about it, by language. Empty where nothing is known to be wrong
  /// with the account itself.
  final Map<String, dynamic> title;
  final Map<String, dynamic> fix;

  bool get isPaused => circuitState != null && circuitState != 'closed';

  /// The last failure, already through `Redactor::string` on the server — which is why it can
  /// be drawn at all. It is the owner's own diagnostic and the one thing on the card that says
  /// why an account stopped reading.
  final String? lastError;

  factory OdooAccountHealth.from(Map<String, dynamic> map) => OdooAccountHealth(
    state: map['state'] as String?,
    checkedAt: map['checked_at'] as String?,
    circuitState: map['circuit_state'] as String?,
    consecutiveFailures: (map['consecutive_failures'] as num?)?.toInt() ?? 0,
    lastError: map['last_error'] as String?,
    retryAt: map['retry_at'] as String?,
    title: mapOf(mapOf(map['reason'])['title']),
    fix: mapOf(mapOf(map['reason'])['fix']),
  );
}

/// One company under an account, with the two states only this endpoint publishes.
///
/// The [company] itself is an ordinary [Company], so a label can be drawn by handing
/// `CompanyChip` the company rather than an id. Resolving an id against the reader's grant is
/// what that widget does for a list row, and it is exactly wrong here: this endpoint reads the
/// companies unscoped because an owner who has just added a second account has not been granted
/// its companies yet, so an id-resolving chip would draw nothing for them and the newest
/// account would look empty on the one screen whose job is to show what it holds.
///
/// The two flags are not on [Company] because no other endpoint sends them: everywhere else an
/// unselected company simply never appears. They are kept apart rather than collapsed into one
/// "shown" boolean because they answer different questions and the server is careful to keep
/// them separate — [isActive] is Odoo's own answer about the company, [isSelected] is the
/// owner's answer about whether it appears in Premier at all. A company can be live in Odoo and
/// deliberately out of this dashboard, and reading that as "inactive" would blame Odoo for the
/// owner's own choice.
///
/// Absent reads as active and selected, which is what every other endpoint's silence means.
class AccountCompany {
  const AccountCompany({required this.company, required this.isActive, required this.isSelected});

  final Company company;
  final bool isActive;
  final bool isSelected;

  factory AccountCompany.from(Map<String, dynamic> map) => AccountCompany(
    company: Company.from(map),
    isActive: map['is_active'] != false,
    isSelected: map['is_selected'] != false,
  );
}

/// One connected Odoo account and the companies it holds.
class OdooAccount {
  const OdooAccount({
    required this.id,
    required this.name,
    required this.baseUrl,
    required this.isActive,
    required this.isDemo,
    required this.key,
    required this.health,
    required this.companies,
    required this.unresolvedErrors,
    this.provider,
    this.databaseName,
    required this.host,
    this.initialSyncCompletedAt,
    this.readOnlyVerifiedAt,
    this.protocol,
    this.protocolMode,
    this.detectedProtocol,
    this.protocolAskedAt,
    this.protocolAnswers = const [],
    this.protocolProblems = const [],
    this.series,
    this.serverSays,
    this.editionSaid,
    this.configuredSeries,
    this.authLogin,
  });

  final int id;

  /// The owner's own label for the account. Unique on the server since note 5, because it is
  /// what both destructive steps require to be typed back and two accounts called the same
  /// thing could not be told apart.
  final String name;

  final String baseUrl;
  final String? databaseName;
  final String? provider;

  /// Reading on fixtures rather than from the owner's own server. Said on the card, because a
  /// figure that came from fixtures is not a figure about the business.
  final bool isDemo;

  /// Whether this account is read at all. A disabled account keeps every mirrored row and
  /// stops contacting Odoo — which is the only way an account can be retired, see
  /// [accountLooksEmpty].
  final bool isActive;

  final OdooKeyState key;
  final OdooAccountHealth health;

  /// This account's companies, in the owner's own `sequence`. See [AccountCompany].
  final List<AccountCompany> companies;

  /// Synchronisation errors on this account nobody has resolved.
  final int unresolvedErrors;

  /// When the first full read finished, or null when it never has.
  final String? initialSyncCompletedAt;

  /// When Odoo last confirmed the integration user cannot write. Null is "never asked", which
  /// the screen says rather than implying the opposite.
  final String? readOnlyVerifiedAt;

  /// Whether this account's own host has been approved for it. See [OdooHostApproval].
  final OdooHostApproval host;

  /// Which wire this account speaks — P2.
  ///
  /// `json2`, `jsonrpc` or `xmlrpc`. Not every Odoo has `/json/2/`: it arrived in Odoo 19, and
  /// against 18 and earlier it answers 404 to every call, which is why the protocol is a choice
  /// rather than an assumption.
  final String? protocol;

  /// `automatic` where the platform goes by what the server answers, `manual` where somebody chose.
  final String? protocolMode;

  /// What answered when the server was last asked which protocols it speaks. Null where nobody has
  /// asked, and where none of them let this account in: [protocolAskedAt] tells the two apart. Kept
  /// apart from [protocol] because the state worth seeing is the two of them disagreeing — a chosen
  /// protocol against a server that has since learned another.
  final String? detectedProtocol;
  final String? protocolAskedAt;

  /// What each protocol said then: `{protocol, state, says, fix}`, the sentences in both languages.
  final List<Map<String, dynamic>> protocolAnswers;

  /// What stands against the present choice, each as `key:about:about`.
  final List<String> protocolProblems;

  /// The Odoo series the server said it is. Null where it has not said.
  final String? series;

  /// What that means here, in both languages: whether this platform has been tested against it.
  final Map<String, dynamic>? serverSays;

  /// `enterprise` where the server says so itself. Null is nothing said, and not the community edition.
  final String? editionSaid;

  /// The Odoo series somebody entered, beside what the server says about itself.
  final String? configuredSeries;

  /// Whom the two older protocols sign in as. It is no secret, and it is not the key.
  final String? authLogin;

  factory OdooAccount.from(Map<String, dynamic> map) => OdooAccount(
    id: idOf(map['id']),
    name: '${map['name'] ?? ''}',
    baseUrl: '${map['base_url'] ?? ''}',
    databaseName: map['database_name'] as String?,
    provider: map['provider'] as String?,
    isDemo: map['is_demo'] == true,
    isActive: map['is_active'] == true,
    key: OdooKeyState.from(mapOf(map['api_key'])),
    health: OdooAccountHealth.from(mapOf(map['health'])),
    companies: listOf(map['companies'])
        .whereType<Map>()
        .map((row) => AccountCompany.from(row.cast<String, dynamic>()))
        .toList(),
    unresolvedErrors: (map['unresolved_errors'] as num?)?.toInt() ?? 0,
    initialSyncCompletedAt: map['initial_sync_completed_at'] as String?,
    readOnlyVerifiedAt: map['read_only_verified_at'] as String?,
    host: OdooHostApproval.from(mapOf(map['host'])),
    protocol: map['protocol'] as String?,
    protocolMode: map['protocol_mode'] as String?,
    detectedProtocol: map['detected_protocol'] as String?,
    protocolAskedAt: map['protocol_detected_at'] as String?,
    protocolAnswers: [
      for (final one in listOf(map['protocol_answers']).whereType<Map>()) mapOf(one),
    ],
    protocolProblems: [for (final one in listOf(map['protocol_problems'])) '$one'],
    series: mapOf(map['server'])['series'] as String?,
    serverSays: mapOf(map['server'])['says'] is Map ? mapOf(mapOf(map['server'])['says']) : null,
    editionSaid: mapOf(map['server'])['edition_said'] as String?,
    configuredSeries: map['configured_series'] as String?,
    authLogin: map['auth_login'] as String?,
  );

  /// Every account `GET /admin/odoo` returned, in the server's order, which is by id.
  static List<OdooAccount> listFrom(Map<String, dynamic> body) =>
      listOf(body['data'])
          .whereType<Map>()
          .map((row) => OdooAccount.from(row.cast<String, dynamic>()))
          .toList();
}

/// Whether the host this account's base URL names has been approved for it.
///
/// The server has sent this block since V3 and nothing ever read it. It is read-only here and
/// deliberately so: changing it sits behind `reauth` with every other act that decides a
/// destination, and source and credential administration is a written parity exception — see the
/// docblock on `OdooAdminRepository` and `docs/v3/FEATURE_PARITY_MATRIX.md`.
///
/// Showing it is a different matter, and is why this exists. Both host questions must say yes
/// before an account reads anything, so an owner looking at a phone and seeing an account that
/// is connected, keyed and still reading nothing deserves to be told which of the two said no —
/// rather than being left to conclude the synchronisation is broken.
///
/// Three states, not two. `approved` with `approvedByAPerson` false is the grandfathered case:
/// a row written when approval records were introduced, from the host the connection was already
/// using, which **nobody approved**. Drawing that as approved would turn a record of what was
/// already happening into a decision somebody made.
class OdooHostApproval {
  const OdooHostApproval({
    required this.host,
    this.port,
    required this.approved,
    required this.approvedByAPerson,
    required this.message,
    required this.messageAr,
    this.approvedAt,
    this.reachable,
    this.reach = '',
    this.reachAr = '',
  });

  /// The host the base URL names, or null where it names none this mirror could read.
  final String? host;

  /// Where that Odoo answers, only where it is not the usual port.
  final int? port;

  /// Host and port as they stand in an address.
  String? get address => port == null ? host : '$host:$port';

  final bool approved;

  /// False on a grandfathered row, which is approved in the table and by nobody in person.
  final bool approvedByAPerson;

  /// The server's own sentence, in both languages. Printed rather than restated: a second
  /// wording here would be free to drift from the rule it describes.
  final String message;
  final String messageAr;

  final String? approvedAt;

  /// The other yes: whether this installation may reach the host at all, and the server's sentence
  /// about who said so. Null where the server did not answer it.
  final bool? reachable;
  final String reach;
  final String reachAr;

  factory OdooHostApproval.from(Map<String, dynamic> map) {
    final installation = mapOf(map['installation']);

    return OdooHostApproval(
      host: map['host'] as String?,
      port: map['port'] as int?,
      approved: map['approved'] == true,
      approvedByAPerson: map['approved_by_a_person'] == true,
      message: '${map['message'] ?? ''}',
      messageAr: '${map['message_ar'] ?? ''}',
      approvedAt: map['approved_at'] as String?,
      reachable: installation['allowed'] as bool?,
      reach: '${installation['message'] ?? ''}',
      reachAr: '${installation['message_ar'] ?? ''}',
    );
  }
}

/// What one account's key is about to do, from that account's own block.
KeyUrgency keyUrgency(OdooKeyState key) {
  if (!key.installed) return KeyUrgency.soon;
  if (key.expired) return KeyUrgency.expired;
  if (key.endless) return KeyUrgency.fine;
  if (key.daysRemaining == null) return KeyUrgency.unknown;

  return key.daysRemaining! <= 14 ? KeyUrgency.soon : KeyUrgency.fine;
}

/// Which account the screen should be reading.
///
/// The order matters, and each step is there for a particular way of arriving here:
///
///  1. An account asked for by whatever opened the screen wins. That is how the key-expiry
///     reminder has to behave: the notification is about one account's key and must land on
///     that account, not on whichever one sorts first. The web reads it from `?connection=`;
///     here it is the screen's own argument, and `OdooKeyReminders` deep-links with the id.
///  2. Otherwise the account already being read stays selected, so a pull-to-refresh does not
///     move the screen out from under the reader.
///  3. Otherwise the first in the server's order, which is by id — the oldest account, the one
///     installed before this platform could hold a second.
///
/// A requested id naming no account the reader can see falls through rather than selecting
/// nothing: a stale link from an old reminder should still show a usable screen.
int? resolveAccountSelection(List<OdooAccount> accounts, {int? requestedId, int? currentId}) {
  bool has(int? id) => id != null && accounts.any((account) => account.id == id);

  if (has(requestedId)) return requestedId;
  if (has(currentId)) return currentId;

  return accounts.isEmpty ? null : accounts.first.id;
}

/// The account with [id], or null when the list does not hold it.
///
/// Every request this screen makes is addressed to the account this returns, and the screen
/// makes none at all while it returns null. There is no fallback to "the first one" here on
/// purpose: a request addressed to an account other than the one named on the card above it
/// would report one account's health under another account's name, which is the whole class
/// of defect note 5 is about.
OdooAccount? accountById(List<OdooAccount> accounts, int? id) {
  if (id == null) return null;
  for (final account in accounts) {
    if (account.id == id) return account;
  }
  return null;
}

/// The accounts whose key needs attention, nearest deadline first.
///
/// For the single notice at the top of the screen. It names the accounts rather than counting
/// them: "two accounts need a new key" sends the reader hunting down a list, which with several
/// accounts connected is the complaint this screen exists to answer.
///
/// An account holding no key at all is left out — it is a half-finished setup, which its own
/// card already says, and a reminder about a key that was never installed is noise. Expired
/// first, because an account that has already stopped reading outranks one that is close.
List<OdooAccount> keysNeedingAttention(List<OdooAccount> accounts) {
  final attention = [
    for (final account in accounts)
      if (account.key.installed &&
          (account.key.expired ||
              (account.key.daysRemaining != null && account.key.daysRemaining! <= 30)))
        account,
  ];

  attention.sort((a, b) {
    // An expired key has no days left to compare and must come first. `days_remaining` is
    // null for an account whose expiry was never recorded, which is not a deadline either;
    // it sorts after the real ones rather than being read as nought days.
    final left = a.key.expired ? -1 : (a.key.daysRemaining ?? 1 << 30);
    final right = b.key.expired ? -1 : (b.key.daysRemaining ?? 1 << 30);
    return left.compareTo(right);
  });

  return attention;
}

/// Whether this account holds nothing, as far as the list can tell.
///
/// The server is the authority and this never decides instead of it: a `deleting` listener on
/// `OdooConnection` refuses while the account still holds anything, because every foreign key
/// to `odoo_connections` cascades and one `delete()` would take the whole mirror — and the
/// owner's own targets, inventory thresholds, notification rules and per-company staff access
/// — with it.
///
/// This is only what the card says about that guard before anybody asks the server. Nothing on
/// this handset attempts a removal at all: see the screen's own note on why.
bool accountLooksEmpty(OdooAccount account) =>
    account.companies.isEmpty && account.initialSyncCompletedAt == null;

/// What one account holds locally, as `GET /admin/odoo/{id}/data` reports it.
///
/// Read to state the delete guard in the account's own numbers rather than in the abstract:
/// "this account holds 14,732 mirrored rows and 6 settings of yours" is a reason a reader can
/// act on, where "it cannot be removed" is a wall.
class AccountDataInventory {
  const AccountDataInventory({
    required this.mirrorTotal,
    required this.connectionRecordsTotal,
    required this.localConfigurationTotal,
    required this.localConfigurationKinds,
  });

  /// Rows mirrored out of Odoo. Re-readable, in principle, by a fresh synchronisation.
  final int mirrorTotal;

  /// Rows that record something about the account itself rather than about the business — the
  /// host approvals.
  ///
  /// This comment used to say they are counted "because `ConnectionRetention::holdsData()` counts
  /// them". It does not: that method iterates `SCOPED_TABLES` alone, and the docblock above
  /// `CONNECTION_RECORD_TABLES` says exactly why — an account that never synchronised anything
  /// would otherwise report that it holds data and refuse to be removed until the owner "purged" a
  /// single approval row.
  ///
  /// They are counted here for the opposite and simpler reason: removing the account **does**
  /// remove them, so an inventory that left them out would understate what removal destroys.
  final int connectionRecordsTotal;

  /// Rows that are the owner's own work and are not in Odoo at all — targets, thresholds,
  /// notification rules, per-company staff access. None of it can be re-read from anywhere.
  final int localConfigurationTotal;

  /// Which kinds those are, by table, so the sentence can name them.
  final List<String> localConfigurationKinds;

  factory AccountDataInventory.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final local = mapOf(data['local_configuration']);

    return AccountDataInventory(
      mirrorTotal: (data['mirror_total'] as num?)?.toInt() ?? 0,
      connectionRecordsTotal: (data['connection_records_total'] as num?)?.toInt() ?? 0,
      localConfigurationTotal: (data['local_configuration_total'] as num?)?.toInt() ?? 0,
      localConfigurationKinds: local.keys.toList(),
    );
  }

  /// Whether this account holds anything at all, which is what the card asks.
  ///
  /// **Not** what the server's guard refuses over, and the comment here used to claim it was.
  /// `ConnectionRetention::holdsData()` reads the mirror tables only; an account whose sole
  /// content is a host approval is removable, deliberately.
  ///
  /// All three counts are still ORed, and the reason is the card and not the guard: removal takes
  /// all three, so an account with one approval row and nothing else does hold something, and
  /// "this account holds nothing" would be a wrong answer to the question the card is asking. A
  /// reader who wants to know whether removal will be *refused* is reading the wrong line — the
  /// server says so when they try, in its own words.
  bool get holdsAnything =>
      mirrorTotal > 0 || connectionRecordsTotal > 0 || localConfigurationTotal > 0;
}
