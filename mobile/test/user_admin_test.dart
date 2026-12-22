/// User administration on the handset — note ٤.
///
/// The owner asked to create a colleague's account without an e-mail address, with a simple
/// password he chooses and hands over. These tests pin the three promises that follow from
/// that sentence, and the defects the web screen shipped with before it kept them:
///
///   - an account may sign in by username **or** address, one of the two;
///   - an account with no address must never print the word "null" under its owner's name;
///   - a deactivated account must appear in a list that offers to restore it.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/data/repositories.dart';
import 'package:premier_dashboard/models/user_admin.dart';

http.Response _json(Map<String, dynamic> body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
);

/// One row, shaped exactly as `UserAdminController::present()` sends it.
Map<String, dynamic> _row({
  int id = 2,
  String name = 'Ali Hassan',
  String? email,
  String? username = 'ali.hassan',
  bool isOwner = false,
  bool isActive = true,
  bool isDeactivated = false,
  bool implicitCompanies = false,
  List<Map<String, dynamic>> companies = const [
    {'id': 1, 'name': 'AlNahda Trading Co.'},
  ],
}) => {
  'id': id,
  'name': name,
  'email': email,
  'username': username,
  'sign_in_identifier': username ?? email ?? '',
  'is_owner': isOwner,
  'is_active': isActive,
  'is_deactivated': isDeactivated,
  'must_change_password': false,
  'two_factor_enabled': false,
  'locale': 'ar',
  'timezone': 'Asia/Kuwait',
  'reporting_currency': null,
  'role': {'id': 3, 'key': 'manager', 'name': 'Manager', 'name_ar': 'مدير'},
  'companies': companies,
  'implicit_companies': implicitCompanies,
  'permission_overrides': <Map<String, dynamic>>[],
};

Map<String, dynamic> _meta() => {
  'roles': [
    {'id': 3, 'key': 'manager', 'name': 'Manager', 'name_ar': 'مدير', 'is_system': true},
  ],
  'companies': [
    {'id': 1, 'name': 'AlNahda Trading Co.', 'display_name_override': null},
  ],
  'password_policy': {
    'min_length': 4,
    'require_letters': false,
    'require_mixed_case': false,
    'require_numbers': false,
    'require_symbols': false,
  },
  'two_factor_required_for_admin': false,
};

void main() {
  group('Reading the directory', () {
    test('both spellings of the deactivated flag are sent', () async {
      // The server reads `with_deleted`; the web client has always sent
      // `include_deactivated`. Nothing failed loudly — the list simply never showed a
      // deactivated account, and the "restore" button it drew for one could not be reached
      // from the list that drew it. Sending both is what works against either vintage.
      Uri? asked;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            asked = request.url;
            return _json({'data': [], 'meta': _meta()});
          }),
        ),
      );

      await repository.directory(includeDeactivated: true);

      expect(asked!.queryParameters['with_deleted'], '1');
      expect(asked!.queryParameters['include_deactivated'], '1');
    });

    test('neither flag is sent when switched-off accounts are not wanted', () async {
      Uri? asked;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            asked = request.url;
            return _json({'data': [], 'meta': _meta()});
          }),
        ),
      );

      await repository.directory();

      expect(asked!.queryParameters.containsKey('with_deleted'), isFalse);
      expect(asked!.queryParameters.containsKey('include_deactivated'), isFalse);
    });

    test('a deactivated account is parsed as present, not as absent', () async {
      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient(
            (_) async => _json({
              'data': [_row(isDeactivated: true, isActive: false)],
              'meta': _meta(),
            }),
          ),
        ),
      );

      final directory = await repository.directory(includeDeactivated: true);

      expect(directory.users, hasLength(1));
      expect(directory.users.single.isDeactivated, isTrue);
    });
  });

  group('The account with no e-mail address — note ٤', () {
    test('a null address stays null and never becomes the string "null"', () {
      final user = AdminUser.from(_row(email: null, username: 'warehouse-2'));

      expect(user.email, isNull);
      expect(user.signInIdentifier, 'warehouse-2');
      expect(
        user.signInIdentifier,
        isNot(contains('null')),
        reason: 'the handset printed the word null under an account owner\u2019s name',
      );
    });

    test('the identifier is the server\u2019s own answer, not one assembled here', () {
      // `sign_in_identifier` exists so no client has to decide which of two columns to show.
      final user = AdminUser.from({
        ..._row(email: 'ali@example.test', username: 'ali'),
        'sign_in_identifier': 'ali',
      });

      expect(user.signInIdentifier, 'ali');
    });
  });

  group('The owner\u2019s company access', () {
    test('an empty list with implicit_companies set means every company, not none', () {
      // Company access for the owner is implied by `is_owner` and computed by
      // `CompanyContext::allowedIdsFor()`; the pivot is legitimately empty. The web screen
      // read only the list and reported, of the one account that sees everything, that it
      // sees nothing.
      final owner = AdminUser.from(
        _row(id: 1, isOwner: true, implicitCompanies: true, companies: const []),
      );

      expect(owner.impliesEveryCompany, isTrue);
      expect(owner.companies, isEmpty);
    });
  });

  group('The password policy is read, not assumed', () {
    test('the server\u2019s own field names are the ones parsed', () {
      // `require_letters`, `require_mixed_case`, `require_numbers`, `require_symbols` —
      // from `PasswordPolicy::toArray()`. A client that invents its own spelling reads null,
      // parses it as false, and states a weaker rule than the one being enforced.
      final policy = PasswordPolicy.from({
        'min_length': 12,
        'require_letters': true,
        'require_mixed_case': true,
        'require_numbers': true,
        'require_symbols': false,
      });

      expect(policy.minLength, 12);
      expect(policy.requireLetters, isTrue);
      expect(policy.requireMixedCase, isTrue);
      expect(policy.requireNumbers, isTrue);
      expect(policy.requireSymbols, isFalse);
    });

    test('only the rules actually switched on are described', () {
      expect(PasswordPolicy.permissive.describe(), ['users.policy.min']);
      expect(PasswordPolicy.from({'min_length': 8, 'require_numbers': true}).describe(), [
        'users.policy.min',
        'users.policy.numbers',
      ]);
    });
  });

  group('What a draft account is still missing', () {
    List<String> problems({
      String name = 'Ali Hassan',
      String username = 'ali.hassan',
      String email = '',
      String password = '1234',
      int? roleId = 3,
      PasswordPolicy policy = PasswordPolicy.permissive,
      bool requirePassword = true,
    }) => draftUserProblems(
      name: name,
      username: username,
      email: email,
      password: password,
      roleId: roleId,
      policy: policy,
      requirePassword: requirePassword,
    );

    test('a username and no address is complete — that is the whole point of note ٤', () {
      expect(problems(), isEmpty);
    });

    test('an address and no username is equally complete', () {
      expect(problems(username: '', email: 'ali@example.test'), isEmpty);
    });

    test('neither identifier is refused, and says which field to fill', () {
      expect(problems(username: '', email: ''), contains('users.problem.identifier'));
    });

    test('a username holding @ is refused before the server has to', () {
      // Sign-in searches both columns in one query. Overlapping namespaces would let one
      // person's username shadow another's address, and the planner would decide whose
      // password the sign-in was checked against.
      expect(problems(username: 'ali@example.test'), contains('users.problem.usernameChars'));
    });

    test('a username under three characters is refused', () {
      expect(problems(username: 'al'), contains('users.problem.usernameShort'));
    });

    test('the four-character minimum this installation ships is honoured, not a stricter one', () {
      // The owner lowered it deliberately. A form that demanded more would refuse the very
      // password he intends to hand over.
      expect(problems(password: '1234'), isEmpty);
      expect(problems(password: '123'), contains('users.problem.passwordShort'));
    });

    test('a stricter policy is honoured too, because it is read from the server', () {
      expect(
        problems(password: '1234', policy: PasswordPolicy.from({'min_length': 10})),
        contains('users.problem.passwordShort'),
      );
    });

    test('an edit does not demand a password', () {
      // Changing a password is `SetPasswordScreen`, which signs every session out; an edit
      // that silently required one would make renaming somebody a credential handover.
      expect(problems(password: '', requirePassword: false), isEmpty);
    });

    test('no role is refused', () {
      expect(problems(roleId: null), contains('users.problem.role'));
    });

    test('a blank name is refused', () {
      expect(problems(name: '   '), contains('users.problem.name'));
    });
  });

  group('Creating and editing', () {
    test('a create sends the password and no generated one is invented', () async {
      Map<String, dynamic>? sent;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            sent = jsonDecode(request.body) as Map<String, dynamic>;
            return _json({'data': _row()}, 201);
          }),
        ),
      );

      await repository.create(
        name: 'Ali Hassan',
        username: 'ali.hassan',
        password: '1234',
        roleId: 3,
        companyIds: const [1],
      );

      expect(sent!['password'], '1234');
      expect(sent!['username'], 'ali.hassan');
      expect(
        sent!.containsKey('email'),
        isFalse,
        reason: 'an absent address is absent, not an empty string the server must reject',
      );
      expect(
        sent!['must_change_password'],
        false,
        reason:
            'forcing a change hands the account over and takes it back; with no mailbox there '
            'is no reset link',
      );
    });

    test('an account for one legal entity is made with no company, and says so', () async {
      Map<String, dynamic>? sent;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            sent = jsonDecode(request.body) as Map<String, dynamic>;
            return _json({'data': _row(companies: const [])}, 201);
          }),
        ),
      );

      await repository.create(
        name: 'Outside Adviser',
        username: 'adviser',
        password: '1234',
        roleId: 3,
        companyIds: const [],
      );

      expect(sent!['company_ids'], isEmpty, reason: 'left out, the server would refuse it');
    });

    test('an edit leaves out what it was not asked to change', () async {
      Map<String, dynamic>? sent;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            sent = jsonDecode(request.body) as Map<String, dynamic>;
            return _json({'data': _row(name: 'Ali H.')});
          }),
        ),
      );

      await repository.update(2, name: 'Ali H.');

      expect(sent, {'name': 'Ali H.'});
      expect(
        sent!.containsKey('company_ids'),
        isFalse,
        reason: 'every server rule is `sometimes`: an omitted field is left alone, not cleared',
      );
    });

    test('clearing an address is explicit, and sends null rather than omitting it', () async {
      Map<String, dynamic>? sent;

      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient((request) async {
            sent = jsonDecode(request.body) as Map<String, dynamic>;
            return _json({'data': _row(email: null)});
          }),
        ),
      );

      await repository.update(2, clearEmail: true);

      expect(sent!.containsKey('email'), isTrue);
      expect(sent!['email'], isNull);
    });

    test('setting a password reports how many sessions were signed out', () async {
      final repository = UserAdminRepository(
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient(
            (_) async => _json({
              'data': {'sessions_revoked': 3},
              'meta': {'note': 'Hand the password over.'},
            }),
          ),
        ),
      );

      // "Nobody was signed out" and "three devices were signed out" say quite different
      // things about who had the account, so the number is reported rather than swallowed.
      expect(await repository.setPassword(2, password: 'newpass'), 3);
    });
  });
}
