/// Creating and editing an account on the handset — note ٤'s form.
///
/// The owner's words: create a colleague's account without an e-mail address, with a simple
/// password he chooses and hands over. All three halves of that sentence are decisions this
/// form keeps, and each has a reason that is not about forms:
///
/// **No e-mail address.** One of username or e-mail, not both and not neither. The server
/// puts `required_without` on each so an account always has something to sign in with, and
/// the table carries the same guarantee as a check constraint because a seeder reaches the
/// rows without passing through the validator. A username may not contain `@`: sign-in
/// searches both columns in one query, and if the namespaces could overlap one person's
/// username would shadow another's address and the planner would decide whose password was
/// checked.
///
/// **A simple password.** The minimum is whatever the installation's policy says — shipped
/// at four characters with no composition rules — read from the server rather than written
/// here, so the form that asks and the server that judges cannot disagree the day the owner
/// changes it. The rule is stated before it is enforced; being refused is not how a person
/// should learn what is acceptable.
///
/// **Handed over.** No password is generated and none is echoed back. The owner types what he
/// is going to say out loud. "Must change at first sign-in" is therefore **off** unless asked
/// for: forcing a change hands the account to the colleague and takes it from the owner in the
/// same breath, and with no mailbox there is no reset link to fall back on.
///
/// ## The gate
///
/// Saving sits behind `reauth` on the server. Nothing here asks for that to be relaxed: the
/// 403 becomes a password prompt in `ApiClient`, and the save is retried only after the
/// server confirms. A reader who dismisses the prompt is told the account was not saved,
/// which is true, rather than shown a failure that implies a fault.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show named;
import '../../models/user_admin.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';

class UserFormScreen extends StatefulWidget {
  const UserFormScreen({super.key, required this.auth, required this.options, this.existing});

  final AuthController auth;
  final UserAdminOptions options;

  /// The account being edited, or null to create one. The two differ in more than a title:
  /// a password is required on creation and never sent on an edit (that is
  /// [SetPasswordScreen]'s job, because it signs every session out), and companies may be
  /// left alone on an edit where they must be chosen on creation.
  final AdminUser? existing;

  @override
  State<UserFormScreen> createState() => _UserFormScreenState();
}

class _UserFormScreenState extends State<UserFormScreen> {
  final _name = TextEditingController();
  final _username = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();

  int? _roleId;
  final Set<int> _companyIds = <int>{};
  bool _mustChangePassword = false;
  bool _isActive = true;
  bool _busy = false;

  String? _failure;
  Map<String, List<String>> _fieldErrors = const {};

  bool get _isEdit => widget.existing != null;

  UserAdminRepository get _repository => UserAdminRepository(widget.auth.api);

  @override
  void initState() {
    super.initState();
    final existing = widget.existing;
    if (existing != null) {
      _name.text = existing.name;
      _username.text = existing.username ?? '';
      _email.text = existing.email ?? '';
      _roleId = existing.role?.id;
      _isActive = existing.isActive;
      // Not the owner's implied list: those companies were never chosen and writing them
      // back as explicit grants would put his reach in two places that can disagree. The
      // checkboxes are disabled for him instead, with a line saying why.
      if (!existing.impliesEveryCompany) {
        _companyIds.addAll(existing.companies.map((c) => c.id));
      }
    } else {
      _roleId = widget.options.roles.isEmpty ? null : widget.options.roles.first.id;
    }
  }

  @override
  void dispose() {
    _name.dispose();
    _username.dispose();
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  String? _fieldError(String field) => _fieldErrors[field]?.first;

  List<String> get _problems => draftUserProblems(
    name: _name.text,
    username: _username.text,
    email: _email.text,
    password: _password.text,
    roleId: _roleId,
    policy: widget.options.passwordPolicy,
    // On an edit the password field is absent entirely, so it is not a reason to refuse.
    requirePassword: !_isEdit,
  );

  Future<void> _save() async {
    if (_busy) return;

    final problems = _problems;
    if (problems.isNotEmpty) {
      setState(() => _failure = Strings.of(context)(problems.first));
      return;
    }

    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _failure = null;
      _fieldErrors = const {};
    });

    final strings = Strings.of(context);
    final username = _username.text.trim();
    final email = _email.text.trim();

    try {
      if (_isEdit) {
        final existing = widget.existing!;
        await _repository.update(
          existing.id,
          name: _name.text.trim(),
          username: username.isEmpty ? null : username,
          email: email.isEmpty ? null : email,
          // An address that was there and has been emptied is a deliberate clearing, and the
          // server only clears on an explicit null. Without this the field would appear to
          // be cleared on screen and be left in place on the record.
          clearEmail: email.isEmpty && (existing.email ?? '').isNotEmpty,
          roleId: _roleId,
          isActive: _isActive,
          companyIds: existing.impliesEveryCompany ? null : _companyIds.toList(),
        );
      } else {
        await _repository.create(
          name: _name.text.trim(),
          username: username.isEmpty ? null : username,
          email: email.isEmpty ? null : email,
          password: _password.text,
          roleId: _roleId!,
          companyIds: _companyIds.toList(),
          mustChangePassword: _mustChangePassword,
        );
      }

      if (!mounted) return;
      Navigator.of(context).pop(true);
    } on ApiException catch (refusal) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _fieldErrors = refusal.errors;
        _failure = refusal.needsReauth
            ? strings('users.notConfirmed')
            : refusal.errors.isEmpty
            ? (refusal.message.isEmpty ? strings('app.failed') : refusal.message)
            : null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final policy = widget.options.passwordPolicy;
    final existing = widget.existing;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(_isEdit ? strings('users.editTitle') : strings('users.addTitle')),
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_failure != null) ...[
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: colors.negative.withValues(alpha: 0.10),
                  borderRadius: BorderRadius.circular(Corner.inner),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Signs.alert, size: 18, color: colors.negative),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        _failure!,
                        style: TextStyle(
                          color: colors.negative,
                          fontSize: TypeStep.one,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
            ],

            SectionCard(
              title: strings('users.identity'),
              subtitle: strings('users.identityHint'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
                    decoration: InputDecoration(
                      labelText: strings('users.name'),
                      errorText: _fieldError('name'),
                    ),
                    onChanged: (_) => setState(() {}),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _username,
                    autocorrect: false,
                    enableSuggestions: false,
                    decoration: InputDecoration(
                      labelText: strings('users.username'),
                      helperText: strings('users.usernameHint'),
                      helperMaxLines: 3,
                      errorText: _fieldError('username'),
                    ),
                    onChanged: (_) => setState(() {}),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    autocorrect: false,
                    enableSuggestions: false,
                    decoration: InputDecoration(
                      labelText: strings('users.email'),
                      helperText: strings('users.emailHint'),
                      helperMaxLines: 3,
                      errorText: _fieldError('email'),
                    ),
                    onChanged: (_) => setState(() {}),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            if (!_isEdit) ...[
              SectionCard(
                title: strings('users.password'),
                subtitle: strings('users.passwordHint'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    TextField(
                      controller: _password,
                      // Not obscured. The owner is typing a password he is about to say out
                      // loud to the person it belongs to; hiding it from him helps nobody
                      // and makes a mistyped handover impossible to notice. It is the same
                      // decision the web form made for the same note.
                      obscureText: false,
                      autocorrect: false,
                      enableSuggestions: false,
                      decoration: InputDecoration(
                        labelText: strings('users.passwordLabel'),
                        helperText: Formats(strings.locale.languageCode).list([
                          for (final key in policy.describe())
                            strings(key, {'n': '${policy.minLength}'}),
                        ]),
                        helperMaxLines: 3,
                        errorText: _fieldError('password'),
                      ),
                      onChanged: (_) => setState(() {}),
                    ),
                    const SizedBox(height: 4),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      value: _mustChangePassword,
                      title: Text(strings('users.mustChangeLabel')),
                      subtitle: Text(strings('users.mustChangeHint')),
                      onChanged: (next) => setState(() => _mustChangePassword = next),
                    ),
                    Text(
                      strings('users.notSecondYet'),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
            ],

            SectionCard(
              title: strings('users.role'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  DropdownButtonFormField<int>(
                    initialValue: _roleId,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: strings('users.roleLabel'),
                      errorText: _fieldError('role_id'),
                    ),
                    items: widget.options.roles
                        .map(
                          (role) => DropdownMenuItem<int>(
                            value: role.id,
                            child: Text(
                              role.label(arabic: strings.isArabic),
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: _busy ? null : (next) => setState(() => _roleId = next),
                  ),
                  if (_isEdit) ...[
                    const SizedBox(height: 4),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      value: _isActive,
                      title: Text(strings('users.activeLabel')),
                      subtitle: Text(strings('users.activeHint')),
                      onChanged: existing != null && existing.isOwner
                          ? null
                          : (next) => setState(() => _isActive = next),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 14),

            SectionCard(
              title: strings('users.companies'),
              subtitle: existing != null && existing.impliesEveryCompany
                  ? strings('users.ownerCompanies')
                  : existing != null && existing.otherCompanies > 0
                  ? strings.plural('users.keepsOtherCompanies', existing.otherCompanies)
                  : strings('users.companiesHint'),
              child: existing != null && existing.impliesEveryCompany
                  // The owner's reach is implied by `is_owner` and computed by
                  // `CompanyContext::allowedIdsFor()`. Offering checkboxes here would write
                  // explicit grants that a company discovered from Odoo tomorrow would not
                  // be in, and his reach would then live in two places that disagree.
                  ? Padding(
                      padding: const EdgeInsets.symmetric(vertical: 6),
                      child: Text(
                        strings('users.everyCompany'),
                        style: Theme.of(context).textTheme.bodyMedium
                            ?.copyWith(color: colors.muted),
                      ),
                    )
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        for (final company in widget.options.companies)
                          CheckboxListTile(
                            contentPadding: EdgeInsets.zero,
                            dense: true,
                            value: _companyIds.contains(company.id),
                            title: Text(isolated(company.name)),
                            onChanged: _busy
                                ? null
                                : (on) => setState(() {
                                    if (on == true) {
                                      _companyIds.add(company.id);
                                    } else {
                                      _companyIds.remove(company.id);
                                    }
                                  }),
                          ),
                        if (widget.options.companies.isEmpty)
                          Text(
                            strings('users.noCompaniesAvailable'),
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(color: colors.muted),
                          ),
                      ],
                    ),
            ),
            const SizedBox(height: 20),

            // What is still missing, listed before the button is pressed rather than
            // discovered from a rejection. The server refuses every one of these too.
            if (_problems.isNotEmpty) ...[
              for (final problem in _problems)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Signs.info, size: 15, color: colors.muted),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          strings(problem, {'n': '${policy.minLength}'}),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(color: colors.muted),
                        ),
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: 10),
            ],

            if (existing?.madeBy != null) ...[
              Text(
                strings('users.madeBy', {'name': named(existing!.madeBy)}),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 10),
            ],

            FilledButton(
              onPressed: _busy || _problems.isNotEmpty ? null : _save,
              child: _busy
                  ? const SizedBox(
                      height: 18,
                      width: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Text(_isEdit ? strings('app.save') : strings('users.create')),
            ),
          ],
        ),
      ),
    );
  }
}

/// Setting somebody's password for them, because there is nobody else who can.
///
/// An account may have no e-mail address, so there is no reset link and no mailbox to send
/// one to. This is the whole answer to "they forgot it", and it is a handover rather than a
/// recovery flow: the owner types a password, says it to the person, and the account works.
///
/// It signs out every session the account holds. The old password may be what somebody else
/// is using, so leaving its sessions open would make the reset ornamental — and the screen
/// says how many went rather than swallowing the number, because "nobody was signed out" and
/// "three devices were signed out" mean quite different things about who had the account.
class SetPasswordScreen extends StatefulWidget {
  const SetPasswordScreen({
    super.key,
    required this.auth,
    required this.user,
    required this.policy,
  });

  final AuthController auth;
  final AdminUser user;
  final PasswordPolicy policy;

  @override
  State<SetPasswordScreen> createState() => _SetPasswordScreenState();
}

class _SetPasswordScreenState extends State<SetPasswordScreen> {
  final _password = TextEditingController();
  bool _mustChange = false;
  bool _busy = false;
  String? _failure;
  Map<String, List<String>> _fieldErrors = const {};

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return;

    final strings = Strings.of(context);

    if (_password.text.length < widget.policy.minLength) {
      setState(
        () =>
            _failure = strings('users.problem.passwordShort', {'n': '${widget.policy.minLength}'}),
      );
      return;
    }

    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _failure = null;
      _fieldErrors = const {};
    });

    try {
      final revoked = await UserAdminRepository(widget.auth.api)
          .setPassword(widget.user.id, password: _password.text, mustChangePassword: _mustChange);

      if (!mounted) return;
      toast(context, strings('users.passwordSet', {'n': '$revoked'}));
      Navigator.of(context).pop(true);
    } on ApiException catch (refusal) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _fieldErrors = refusal.errors;
        _failure = refusal.needsReauth
            ? strings('users.notConfirmed')
            : refusal.errors.isEmpty
            ? (refusal.message.isEmpty ? strings('app.failed') : refusal.message)
            : null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final policy = widget.policy;
    final user = widget.user;

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('users.setPassword'))),
      body: PageBody(
        doings: [Doing(strings('users.setPasswordAction'), Signs.key, _submit, isUnderWay: _busy)],
        pieces: [
          Tile(
            rank: Rank.lead,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  Text(
                    strings('users.setPasswordFor', {'name': named(user.name)}),
                    style: context.type.headlineSmall,
                  ),
                  ListenableBuilder(
                    listenable: _password,
                    builder: (context, _) => _ToBeSaid(_password.text, least: policy.minLength),
                  ),
                  Text(strings('users.setPasswordWarning'), style: context.type.bodyMedium),
                ],
              ),
            ),
          ),
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                // Shown as it is typed: whoever types it is about to say it.
                NamedField(
                  strings('users.passwordLabel'),
                  help: Formats(strings.locale.languageCode).list([
                    for (final key in policy.describe()) strings(key, {'n': '${policy.minLength}'}),
                  ]),
                  wrong: _fieldErrors['password']?.first ?? _failure,
                  child: TextField(
                    controller: _password,
                    autocorrect: false,
                    enableSuggestions: false,
                    textDirection: TextDirection.ltr,
                    onSubmitted: (_) => _submit(),
                    onChanged: (_) {
                      if (_failure != null || _fieldErrors.isNotEmpty) {
                        setState(() {
                          _failure = null;
                          _fieldErrors = const {};
                        });
                      }
                    },
                  ),
                ),
                MergeSemantics(
                  child: EntryRow(
                    name: strings('users.mustChangeLabel'),
                    about: strings('users.mustChangeHint'),
                    figure: Switch.adaptive(
                      value: _mustChange,
                      onChanged: (next) => setState(() => _mustChange = next),
                    ),
                  ),
                ),
                if (user.id != widget.auth.user?.id)
                  Text(strings('users.notSecondYet'), style: context.type.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The password as it will be said aloud, one sign to a field, and an empty one for each that is still missing until
/// it is long enough.
class _ToBeSaid extends StatelessWidget {
  const _ToBeSaid(this.password, {required this.least});

  final String password;
  final int least;

  @override
  Widget build(BuildContext context) {
    final signs = password.characters.toList();

    return ExcludeSemantics(
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [
            for (var at = 0; at < signs.length || at < least; at++)
              Container(
                constraints: const BoxConstraints(minWidth: 40, minHeight: 50),
                padding: const EdgeInsets.symmetric(horizontal: Space.one),
                decoration: BoxDecoration(
                  color: at < signs.length ? context.hues.orchid.hue : null,
                  borderRadius: BorderRadius.circular(Corner.small),
                  border: at < signs.length ? null : Border.all(color: context.shades.text3),
                ),
                child: Center(
                  widthFactor: 1,
                  heightFactor: 1,
                  child: Text(
                    at < signs.length ? signs[at] : '',
                    style: context.type.titleLarge?.copyWith(color: context.hues.orchid.on),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
