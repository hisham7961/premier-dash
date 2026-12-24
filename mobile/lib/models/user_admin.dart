/// The people who can sign in, as the handset's administration screen reads them.
///
/// ## Why this file exists
///
/// The owner's note ٤ asked to create colleagues' accounts without an e-mail address and with
/// a password he chooses and hands over. The server and the web screen were built for it;
/// the handset had no user administration at all, because every act that grants access sits
/// behind `reauth` and this app had no way to clear that window. `ReauthSheet` is that way,
/// so these screens can exist without taking the gate off the routes.
///
/// ## The two identifiers
///
/// An account signs in with a username **or** an e-mail address, one of the two and not
/// necessarily both. `sign_in_identifier` is the server's answer to "what does this person
/// type", so a client never has to decide which column to show; [AdminUser.signInIdentifier]
/// is it, and nothing here reconstructs it from the two parts. An account without an e-mail
/// address has `email` null, and a screen that printed the raw field under a name showed the
/// word "null" — one of the eight defects note ٤ turned up.
///
/// ## Company access is not always a list
///
/// For the owner, company access is implied by `is_owner` rather than granted row by row:
/// `CompanyContext::allowedIdsFor()` returns every active, selected company and the pivot is
/// legitimately empty. [AdminUser.impliesEveryCompany] carries the server's
/// `implicit_companies` flag so a screen can say "every company" instead of enumerating a
/// list the owner never chose — or, as the web screen once did, reporting that the account
/// which sees everything sees nothing.
///
/// ## Nothing here holds a password
///
/// Not the one the owner typed, not a hash, not a temporary one. The server deliberately
/// stopped echoing a password back in a response body, and no field below could receive one.
library;

import 'json.dart';

/// A role, as it is offered in the create form and shown on a row.
class AdminRole {
  const AdminRole({
    required this.id,
    required this.key,
    required this.name,
    required this.nameAr,
    required this.isSystem,
  });

  final int id;
  final String key;
  final String name;
  final String nameAr;

  /// A role this installation ships. Shown, and selectable, but not editable from here —
  /// the handset offers no role editing at all, so this is read for the badge alone.
  final bool isSystem;

  factory AdminRole.from(Map<String, dynamic> raw) => AdminRole(
    id: idOf(raw['id']),
    key: '${raw['key'] ?? ''}',
    name: '${raw['name'] ?? ''}',
    nameAr: '${raw['name_ar'] ?? raw['name'] ?? ''}',
    isSystem: raw['is_system'] == true,
  );

  static List<AdminRole> listFrom(Object? raw) =>
      listOf(raw)
          .whereType<Map>()
          .map((m) => AdminRole.from(m.cast<String, dynamic>()))
          .toList(growable: false);

  /// The name in the reader's own language, falling back to the other rather than to blank.
  String label({required bool arabic}) {
    if (arabic) return nameAr.isNotEmpty ? nameAr : name;
    return name.isNotEmpty ? name : nameAr;
  }
}

/// One company, as the access list names it.
class AdminCompany {
  const AdminCompany({required this.id, required this.name});

  final int id;
  final String name;

  factory AdminCompany.from(Map<String, dynamic> raw) => AdminCompany(
    id: idOf(raw['id']),
    // `display_name_override` is already resolved into `name` by the server's `present()`
    // for a user's company list, and sent as a separate column in `meta.companies`. Both
    // shapes are read here so one class serves the row and the form.
    name: '${raw['display_name_override'] ?? raw['name'] ?? ''}'.trim().isEmpty
        ? '${raw['name'] ?? ''}'
        : '${raw['display_name_override'] ?? raw['name']}',
  );

  static List<AdminCompany> listFrom(Object? raw) =>
      listOf(raw)
          .whereType<Map>()
          .map((m) => AdminCompany.from(m.cast<String, dynamic>()))
          .toList(growable: false);
}

/// A permission granted or revoked on one account, over and above its role.
class PermissionOverride {
  const PermissionOverride({required this.key, required this.granted, this.label});

  final String key;

  /// Which direction. A grant and a revoke look nothing alike to an administrator, and the
  /// flat list of keys the first version of the server sent could not tell them apart.
  final bool granted;

  final String? label;

  factory PermissionOverride.from(Map<String, dynamic> raw) => PermissionOverride(
    key: '${raw['key'] ?? ''}',
    granted: raw['granted'] == true,
    label: raw['label'] == null ? null : '${raw['label']}',
  );

  static List<PermissionOverride> listFrom(Object? raw) =>
      listOf(raw)
          .whereType<Map>()
          .map((m) => PermissionOverride.from(m.cast<String, dynamic>()))
          .toList(growable: false);

  Map<String, dynamic> toJson() => {'key': key, 'granted': granted};
}

class AdminUser {
  const AdminUser({
    required this.id,
    required this.name,
    required this.email,
    required this.username,
    required this.signInIdentifier,
    required this.isOwner,
    required this.isActive,
    required this.isDeactivated,
    required this.mustChangePassword,
    this.madeBy,
    this.passwordGivenBy,
    required this.twoFactorEnabled,
    required this.locale,
    required this.timezone,
    required this.reportingCurrency,
    required this.role,
    required this.companies,
    this.otherCompanies = 0,
    required this.impliesEveryCompany,
    required this.permissionOverrides,
  });

  final int id;
  final String name;

  /// Null for an account created without one, which is the case note ٤ asked for. A screen
  /// must not print this raw: there is nothing to print, and `'$email'` renders as "null".
  final String? email;

  final String? username;

  /// What this person types at the sign-in screen — the server's own answer, not a guess
  /// assembled from [email] and [username].
  final String signInIdentifier;

  final bool isOwner;

  /// Switched off deliberately, which is not the same as deleted. A deactivated account
  /// ([isDeactivated]) is soft-deleted and only appears when the list asks for it.
  final bool isActive;

  final bool isDeactivated;

  final bool mustChangePassword;

  /// Who made the account, where that was recorded.
  final String? madeBy;

  /// Who gave the password it signs in with, or null once its holder has chosen another.
  final String? passwordGivenBy;
  final bool twoFactorEnabled;
  final String locale;
  final String timezone;
  final String? reportingCurrency;
  final AdminRole? role;
  final List<AdminCompany> companies;

  /// How many more this account opens, which whoever reads this does not hold themselves. They are
  /// counted and not named, and saving the form leaves them as they are.
  final int otherCompanies;

  /// Company access is implied by ownership rather than granted row by row. See the library
  /// comment: an empty [companies] on the owner's row is correct, and a screen that reads
  /// only the list reports that the account which sees everything sees nothing.
  final bool impliesEveryCompany;

  final List<PermissionOverride> permissionOverrides;

  factory AdminUser.from(Map<String, dynamic> raw) => AdminUser(
    id: idOf(raw['id']),
    name: '${raw['name'] ?? ''}',
    email: raw['email'] == null ? null : '${raw['email']}',
    username: raw['username'] == null ? null : '${raw['username']}',
    signInIdentifier: '${raw['sign_in_identifier'] ?? raw['username'] ?? raw['email'] ?? ''}',
    isOwner: raw['is_owner'] == true,
    isActive: raw['is_active'] == true,
    isDeactivated: raw['is_deactivated'] == true,
    mustChangePassword: raw['must_change_password'] == true,
    madeBy: raw['made_by'] as String?,
    passwordGivenBy: raw['password_given_by'] as String?,
    twoFactorEnabled: raw['two_factor_enabled'] == true,
    locale: '${raw['locale'] ?? 'ar'}',
    timezone: '${raw['timezone'] ?? ''}',
    reportingCurrency: raw['reporting_currency'] == null ? null : '${raw['reporting_currency']}',
    role: mapOrNull(raw['role']) == null ? null : AdminRole.from(mapOf(raw['role'])),
    companies: AdminCompany.listFrom(raw['companies']),
    otherCompanies: (raw['other_companies'] as num?)?.toInt() ?? 0,
    impliesEveryCompany: raw['implicit_companies'] == true,
    permissionOverrides: PermissionOverride.listFrom(raw['permission_overrides']),
  );

  static List<AdminUser> listFrom(Map<String, dynamic> body) =>
      listOf(body['data'])
          .whereType<Map>()
          .map((m) => AdminUser.from(m.cast<String, dynamic>()))
          .toList(growable: false);
}

/// What the password policy currently demands, as the create form states it.
///
/// Read from the server rather than written into the app, so the form that asks and the
/// server that judges cannot disagree the day the owner changes it. He lowered the minimum to
/// four characters with no composition rules and the web screen said nothing at all, so the
/// only way to learn what was acceptable was to be refused.
class PasswordPolicy {
  const PasswordPolicy({
    required this.minLength,
    required this.requireLetters,
    required this.requireMixedCase,
    required this.requireNumbers,
    required this.requireSymbols,
  });

  final int minLength;

  // The four field names are the server's own, from `PasswordPolicy::toArray()`:
  // `require_letters`, `require_mixed_case`, `require_numbers`, `require_symbols`. Named
  // after the payload rather than after what a reader might call them, because a client that
  // invents its own spelling reads `null`, parses it as `false`, and silently states a
  // weaker rule than the one being enforced — the exact shape of the `include_deactivated`
  // and `challenge_token` defects note ٤ turned up.
  final bool requireLetters;
  final bool requireMixedCase;
  final bool requireNumbers;
  final bool requireSymbols;

  factory PasswordPolicy.from(Map<String, dynamic> raw) => PasswordPolicy(
    minLength: int.tryParse('${raw['min_length'] ?? ''}') ?? 4,
    requireLetters: raw['require_letters'] == true,
    requireMixedCase: raw['require_mixed_case'] == true,
    requireNumbers: raw['require_numbers'] == true,
    requireSymbols: raw['require_symbols'] == true,
  );

  /// What this installation ships: four characters, no composition rules. Used only until
  /// the server's own answer arrives, so a form opened offline states something plausible
  /// rather than nothing.
  static const PasswordPolicy permissive = PasswordPolicy(
    minLength: 4,
    requireLetters: false,
    requireMixedCase: false,
    requireNumbers: false,
    requireSymbols: false,
  );

  /// The rule in words, as the field's helper text — the minimum always, and each
  /// composition requirement only where it is actually switched on.
  List<String> describe() => [
    'users.policy.min',
    if (requireLetters) 'users.policy.letters',
    if (requireMixedCase) 'users.policy.mixedCase',
    if (requireNumbers) 'users.policy.numbers',
    if (requireSymbols) 'users.policy.symbols',
  ];
}

/// The roles, companies and policy a create or edit form needs, sent alongside the list.
class UserAdminOptions {
  const UserAdminOptions({
    required this.roles,
    required this.companies,
    required this.passwordPolicy,
    required this.twoFactorRequiredForAdmin,
  });

  final List<AdminRole> roles;
  final List<AdminCompany> companies;
  final PasswordPolicy passwordPolicy;

  /// Whether this installation obliges an administrator to enrol a second factor. Shipped
  /// false, so a screen can say "optional" truthfully rather than implying a requirement the
  /// middleware no longer enforces.
  final bool twoFactorRequiredForAdmin;

  factory UserAdminOptions.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return UserAdminOptions(
      roles: AdminRole.listFrom(meta['roles']),
      companies: AdminCompany.listFrom(meta['companies']),
      passwordPolicy: mapOrNull(meta['password_policy']) == null
          ? PasswordPolicy.permissive
          : PasswordPolicy.from(mapOf(meta['password_policy'])),
      twoFactorRequiredForAdmin: meta['two_factor_required_for_admin'] == true,
    );
  }
}

/// The list and the form options, which arrive in one answer.
class UserDirectory {
  const UserDirectory({required this.users, required this.options});

  final List<AdminUser> users;
  final UserAdminOptions options;

  factory UserDirectory.from(Map<String, dynamic> body) =>
      UserDirectory(users: AdminUser.listFrom(body), options: UserAdminOptions.from(body));
}

/// Why a draft account cannot be saved yet, in the order the form should say it.
///
/// A plain function over plain data rather than validation written into the widget tree, so
/// `test/user_admin_test.dart` can assert what it answers instead of building a screen and
/// reading strings back off it. It is the courteous half of rules the server keeps: every one
/// of these is refused there too, and this exists so the reader is not refused to learn them.
List<String> draftUserProblems({
  required String name,
  required String username,
  required String email,
  required String password,
  required int? roleId,
  required PasswordPolicy policy,
  required bool requirePassword,
}) {
  final problems = <String>[];

  if (name.trim().isEmpty) problems.add('users.problem.name');

  // One of the two, not both and not neither — `required_without` on each, server-side.
  if (username.trim().isEmpty && email.trim().isEmpty) {
    problems.add('users.problem.identifier');
  }

  // No '@' in a username, so it can never look like an address. Sign-in searches both
  // columns in one query; overlapping namespaces would let one person's username shadow
  // another's address and the planner would decide whose password was checked.
  if (username.trim().isNotEmpty && !RegExp(r'^[A-Za-z0-9._-]+$').hasMatch(username.trim())) {
    problems.add('users.problem.usernameChars');
  }

  if (username.trim().isNotEmpty && username.trim().length < 3) {
    problems.add('users.problem.usernameShort');
  }

  if (email.trim().isNotEmpty && !email.contains('@')) {
    problems.add('users.problem.email');
  }

  if (requirePassword) {
    if (password.isEmpty) {
      problems.add('users.problem.password');
    } else if (password.length < policy.minLength) {
      problems.add('users.problem.passwordShort');
    }
  }

  if (roleId == null) problems.add('users.problem.role');

  return problems;
}
