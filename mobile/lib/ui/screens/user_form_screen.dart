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

import 'package:flutter/foundation.dart' show setEquals;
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

  // Where each part of the pass is written, for whoever presses it there.
  final _atName = FocusNode();
  final _atUsername = FocusNode();
  final _atPassword = FocusNode();
  final _atCompanies = GlobalKey();
  final _atPass = GlobalKey();

  bool get _isEdit => widget.existing != null;

  Set<int> get _heldCompanies => {
    if (widget.existing case final one? when !one.impliesEveryCompany)
      for (final company in one.companies) company.id,
  };

  /// Something stands in it that would be gone with the page.
  bool get _isChanged {
    final was = widget.existing;
    if (was == null) {
      return [_name, _username, _email, _password].any((one) => one.text.isNotEmpty) ||
          _companyIds.isNotEmpty ||
          _roleId != null;
    }

    return _name.text != was.name ||
        _username.text != (was.username ?? '') ||
        _email.text != (was.email ?? '') ||
        _roleId != was.role?.id ||
        _isActive != was.isActive ||
        !setEquals(_companyIds, _heldCompanies);
  }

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
    }
    // A new account has no role until somebody gives it one: the first of the list is the owner's.
  }

  @override
  void dispose() {
    _name.dispose();
    _username.dispose();
    _email.dispose();
    _password.dispose();
    _atName.dispose();
    _atUsername.dispose();
    _atPassword.dispose();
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
      _show(_wrongAt(refusal.errors));
    }
  }

  BuildContext? _wrongAt(Map<String, List<String>> errors) => switch (errors.keys.firstOrNull) {
    'name' => _atName.context,
    'username' || 'email' => _atUsername.context,
    'password' => _atPassword.context,
    final field? when field.startsWith('company_ids') => _atCompanies.currentContext,
    _ => _atPass.currentContext,
  };

  Future<void> _show(BuildContext? place) async {
    if (place == null) return;
    await Scrollable.ensureVisible(
      place,
      alignment: 0.2,
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.slow,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final policy = widget.options.passwordPolicy;
    final existing = widget.existing;
    final isReady = _problems.isEmpty;

    final companies = KeyedSubtree(key: _atCompanies, child: _companies(context));
    final signIn = _signIn(context, policy);

    return PopScope<Object>(
      canPop: !_isChanged && !_busy,
      onPopInvokedWithResult: (gone, _) async {
        if (gone || _busy) return;
        final leaves = await askToLeave(context);
        if (leaves && context.mounted) Navigator.of(context).pop();
      },
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings(_isEdit ? 'users.editTitle' : 'users.addTitle')),
        ),
        body: PageBody(
          hasSides: true,
          isMain: isReady,
          doings: [
            Doing(
              strings(_isEdit ? 'app.save' : 'users.create'),
              Signs.check,
              isReady ? _save : null,
              isUnderWay: _busy,
            ),
          ],
          pieces: [
            if (MediaQuery.sizeOf(context).width >= Sides.window)
              Sides([_pass(context, null), Aside(_who(context, null)), companies, Aside(signIn)])
            else ...[
              if (Gripping.isFor(context))
                Gripping(
                  above: (grip) => _pass(context, grip),
                  below: (grip) => _who(context, grip),
                )
              else ...[
                _pass(context, null),
                _who(context, null),
              ],
              companies,
              signIn,
            ],
            if (existing?.madeBy case final maker?)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Space.four),
                child: Text(
                  strings('users.madeBy', {'name': named(maker)}),
                  style: context.type.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }

  String _called(int? role) => switch (widget.options.roles.where((one) => one.id == role)) {
    final found when found.isNotEmpty => found.first.label(arabic: Strings.of(context).isArabic),
    _ => Strings.of(context)(_isEdit ? 'users.noRole' : 'users.chooseRole'),
  };

  /// The pass as it will be carried: who, as what, in which companies, and by what they come in. What is missing keeps
  /// its place on it, and a press on a line leads to where it is written.
  Widget _pass(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final policy = widget.options.passwordPolicy;
    final was = widget.existing;
    final missing = _problems;
    final name = _name.text.trim();
    final username = _username.text.trim();
    final email = _email.text.trim();
    final reads = [
      for (final one in widget.options.companies)
        if (_companyIds.contains(one.id)) one.name,
    ];
    final every = was?.impliesEveryCompany ?? false;
    String? before(bool isOther, String? held) => was != null && isOther
        ? strings('users.wasBefore', {'was': held == null || held.isEmpty ? '—' : held})
        : null;
    final wrongly = [
      'users.problem.usernameChars',
      'users.problem.usernameShort',
      'users.problem.email',
    ].where(missing.contains).map((one) => strings(one)).join(' ');

    return Tile(
      key: _atPass,
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // The slot it hangs by.
              Center(
                child: Container(
                  width: 52,
                  height: Space.two,
                  decoration: BoxDecoration(
                    color: context.shades.line,
                    borderRadius: BorderRadius.circular(Corner.pill),
                  ),
                ),
              ),
              const SizedBox(height: Space.four),
              _PassLine(
                onTap: name.isNotEmpty && !_isEdit && _roleId == null
                    ? _chooseRole
                    : _atName.requestFocus,
                lead: Initial(name, size: 72),
                before: before(name != was?.name, isolated(was?.name ?? '')),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      name.isEmpty ? strings('users.name') : name,
                      textDirection: name.isEmpty ? null : directionOf(name),
                      textAlign: name.isEmpty ? null : readersEdge(context),
                      style: context.type.headlineSmall?.copyWith(
                        color: name.isEmpty ? context.shades.text3 : null,
                      ),
                    ),
                    Text(
                      _called(_roleId),
                      style: context.type.titleSmall?.copyWith(
                        color: _roleId == null ? context.shades.text3 : context.hues.orchid.ink,
                      ),
                    ),
                    if (before(_roleId != was?.role?.id, _called(was?.role?.id)) case final words?)
                      Text(words, style: context.type.bodySmall),
                    if (_isEdit && !_isActive)
                      Padding(
                        padding: const EdgeInsets.only(top: Space.one),
                        child: NewsMark(strings('users.deactivated'), news: News.watch),
                      ),
                  ],
                ),
              ),
              _PassLine(
                name: strings('users.companies'),
                onTap: () => _show(_atCompanies.currentContext),
                before: before(
                  !every && !setEquals(_companyIds, _heldCompanies),
                  _heldCompanies.isEmpty
                      ? strings('users.noCompanies')
                      : [
                          for (final one in was?.companies ?? const <AdminCompany>[])
                            isolated(one.name),
                        ].join(strings.isArabic ? '، ' : ', '),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    if (widget.options.companies.length > 1)
                      _Lit([
                        for (final one in widget.options.companies)
                          every || _companyIds.contains(one.id),
                      ]),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        for (final one
                            in every || reads.isEmpty
                                ? [strings(every ? 'users.everyCompany' : 'users.noCompanies')]
                                : reads)
                          NameText(one, style: context.type.titleSmall),
                      ],
                    ),
                  ],
                ),
              ),
              _PassLine(
                name: strings('users.signsInWith'),
                onTap: _atUsername.requestFocus,
                before: before(
                  username != (was?.username ?? '') || email != (was?.email ?? ''),
                  [
                    for (final one in [?was?.username, ?was?.email]) isolated(one),
                  ].join(strings.isArabic ? '، ' : ', '),
                ),
                child: Text(
                  wrongly.isNotEmpty
                      ? wrongly
                      : username.isEmpty && email.isEmpty
                      ? strings('users.identifierMissing')
                      : [
                          for (final one in [username, email])
                            if (one.isNotEmpty) isolated(one),
                        ].join(strings.isArabic ? '، ' : ', '),
                  style: context.type.titleSmall?.copyWith(
                    color: wrongly.isNotEmpty
                        ? context.hues.coral.ink
                        : username.isEmpty && email.isEmpty
                        ? context.shades.text3
                        : null,
                  ),
                ),
              ),
              if (!_isEdit)
                _PassLine(
                  name: strings('users.passwordLabel'),
                  says: strings(
                    _password.text.isEmpty
                        ? 'users.problem.password'
                        : _password.text.length < policy.minLength
                        ? 'users.problem.passwordShort'
                        : 'users.password',
                    {'n': '${policy.minLength}'},
                  ),
                  onTap: _atPassword.requestFocus,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: _ToBeSaid(_password.text, least: policy.minLength),
                  ),
                ),
              AboveGrip(
                grip,
                child: switch (_failure) {
                  null => const SizedBox.shrink(),
                  final words => Semantics(
                    liveRegion: true,
                    child: Text(
                      words,
                      style: context.type.titleSmall?.copyWith(color: context.hues.coral.ink),
                    ),
                  ),
                },
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _who(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final isOwner = widget.existing?.isOwner ?? false;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(grip, child: Headline(strings('users.identity'))),
            NamedField(
              strings('users.name'),
              // The pass of somebody new shows the empty place; of somebody there is it says why nothing can be kept.
              wrong:
                  _fieldError('name') ??
                  (_isEdit && _problems.contains('users.problem.name')
                      ? strings('users.problem.name')
                      : null),
              child: TextField(
                controller: _name,
                focusNode: _atName,
                textCapitalization: TextCapitalization.words,
                textInputAction: TextInputAction.next,
                onChanged: (_) => setState(() {}),
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                NamedPick(
                  label: strings('users.roleLabel'),
                  value: _called(_roleId),
                  onTap: _busy ? null : _chooseRole,
                ),
                if (_fieldError('role_id') ??
                        (_isEdit && _roleId == null ? strings('users.problem.role') : null)
                    case final wrong?)
                  Text(
                    wrong,
                    style: context.type.bodySmall?.copyWith(color: context.hues.coral.ink),
                  ),
              ],
            ),
            if (_isEdit)
              MergeSemantics(
                child: EntryRow(
                  name: strings('users.activeLabel'),
                  about: strings('users.activeHint'),
                  figure: Switch.adaptive(
                    value: _isActive,
                    onChanged: isOwner ? null : (next) => setState(() => _isActive = next),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _chooseRole() async {
    final strings = Strings.of(context);
    final chosen = await openSheet<int>(
      context,
      title: strings('users.roleLabel'),
      about: _name.text.trim().isEmpty ? null : _name.text.trim(),
      fits: true,
      builder: (sheet) => Choices<int>(
        choices: [
          for (final one in widget.options.roles)
            (one.id, one.label(arabic: strings.isArabic), null),
        ],
        chosen: _roleId,
        onChoose: (next) => Navigator.of(sheet).pop(next),
      ),
    );
    if (chosen != null && mounted) setState(() => _roleId = chosen);
  }

  Widget _companies(BuildContext context) {
    final strings = Strings.of(context);
    final existing = widget.existing;
    final every = existing?.impliesEveryCompany ?? false;
    final wrong = [
      for (final MapEntry(key: field, value: words) in _fieldErrors.entries)
        if (field.startsWith('company_ids')) ...words,
    ].firstOrNull;

    return Tile(
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(
              strings('users.companies'),
              about: every
                  ? strings('users.ownerCompanies')
                  : existing != null && existing.otherCompanies > 0
                  ? strings.plural('users.keepsOtherCompanies', existing.otherCompanies)
                  : strings('users.companiesHint'),
            ),
            // His reach follows from what he owns. A choice of companies would write it down a second time, and the
            // next company to be found would stand in one of the two places alone.
            if (every)
              Text(strings('users.everyCompany'), style: context.type.titleSmall)
            else if (widget.options.companies.isEmpty)
              Text(strings('users.noCompaniesAvailable'), style: context.type.bodyMedium)
            else
              for (final company in widget.options.companies)
                ChoiceRow(
                  company.name,
                  isOfSeveral: true,
                  isChosen: _companyIds.contains(company.id),
                  onTap: _busy
                      ? null
                      : () {
                          Feel.choose();
                          setState(() {
                            if (!_companyIds.remove(company.id)) _companyIds.add(company.id);
                          });
                        },
                ),
            if (wrong != null)
              Text(wrong, style: context.type.bodySmall?.copyWith(color: context.hues.coral.ink)),
          ],
        ),
      ),
    );
  }

  Widget _signIn(BuildContext context, PasswordPolicy policy) {
    final strings = Strings.of(context);

    return Tile(
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(strings('users.signsInWith'), about: strings('users.identityHint')),
            NamedField(
              strings('users.username'),
              help: strings('users.usernameHint'),
              wrong:
                  _fieldError('username') ??
                  (_problems.contains('users.problem.usernameChars')
                      ? strings('users.problem.usernameChars')
                      : null),
              child: TextField(
                controller: _username,
                focusNode: _atUsername,
                autocorrect: false,
                enableSuggestions: false,
                textDirection: TextDirection.ltr,
                textInputAction: TextInputAction.next,
                onChanged: (_) => setState(() {}),
              ),
            ),
            NamedField(
              strings('users.email'),
              help: strings('users.emailHint'),
              wrong: _fieldError('email'),
              child: TextField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                autocorrect: false,
                enableSuggestions: false,
                textDirection: TextDirection.ltr,
                textInputAction: _isEdit ? TextInputAction.done : TextInputAction.next,
                onChanged: (_) => setState(() {}),
              ),
            ),
            if (!_isEdit) ...[
              // Shown as it is typed: whoever types it is about to say it.
              NamedField(
                strings('users.passwordLabel'),
                help: [
                  Formats(strings.locale.languageCode).list([
                    for (final key in policy.describe()) strings(key, {'n': '${policy.minLength}'}),
                  ]),
                  strings('users.passwordHint'),
                ].join('. '),
                wrong: _fieldError('password'),
                child: TextField(
                  controller: _password,
                  focusNode: _atPassword,
                  autocorrect: false,
                  enableSuggestions: false,
                  textDirection: TextDirection.ltr,
                  onChanged: (_) => setState(() {}),
                ),
              ),
              MergeSemantics(
                child: EntryRow(
                  name: strings('users.mustChangeLabel'),
                  about: strings('users.mustChangeHint'),
                  figure: Switch.adaptive(
                    value: _mustChangePassword,
                    onChanged: (next) => setState(() => _mustChangePassword = next),
                  ),
                ),
              ),
              Text(strings('users.notSecondYet'), style: context.type.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}

/// One line of the pass. Pressed, it leads to where it is written.
class _PassLine extends StatelessWidget {
  const _PassLine({
    required this.child,
    required this.onTap,
    this.name,
    this.lead,
    this.before,
    this.says,
  });

  final String? name;
  final Widget? lead;
  final Widget child;

  /// What stood there, where it is being changed.
  final String? before;

  /// What a drawing says to whoever hears the page.
  final String? says;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: says,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Row(
          spacing: Space.three,
          children: [
            ?lead,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  if (name case final words?) Text(words, style: context.type.bodySmall),
                  child,
                  if (before case final words?) Text(words, style: context.type.bodySmall),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// A lamp for each company: lit where it is read.
class _Lit extends StatelessWidget {
  const _Lit(this.lamps);

  final List<bool> lamps;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Padding(
      padding: const EdgeInsets.only(top: Space.one),
      child: Row(
        spacing: Space.one,
        children: [
          for (final isLit in lamps)
            Expanded(
              child: Container(
                height: Space.two,
                decoration: BoxDecoration(
                  color: isLit ? context.hues.orchid.hue : context.shades.line,
                  borderRadius: BorderRadius.circular(Corner.pill),
                ),
              ),
            ),
        ],
      ),
    ),
  );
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
      // Read from left to right like every password, and begun where the page begins.
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        heightFactor: 1,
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
      ),
    );
  }
}
