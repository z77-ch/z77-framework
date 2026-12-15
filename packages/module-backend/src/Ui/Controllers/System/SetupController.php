<?php
namespace Z77\Module\Backend\Ui\Controllers\System;

use Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\DI,
    Z77\Core\Config\AuthRole,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Shared\Auth\AccessLog,
    Z77\Shared\Auth\FirstAdminSetup,
    Z77\Shared\Auth\PasswordPolicy,
    Z77\Shared\Entities\BackendUser,
    Z77\Shared\Repositories\BackendUserRepository,
    Z77\Shared\Validators\BackendUserValidator
;

/**
 * First-run admin setup for NON-INTERACTIVE installs. When the installer cannot
 * prompt (CI / FTP / hosting panel) it does not create an admin — it writes a
 * one-time `SETUP_TOKEN` under `data/` instead (see {@see \Z77\Core\Installer\Install}).
 * This controller turns that token — proof of filesystem/server access — into the
 * admin account, defeating the public "first-in-first-win" race on an open-source
 * app where the codebase (and any shipped credential) would be known.
 *
 * Hard gates, checked on every request in order:
 *   1. a user already exists      → setup is permanently locked.
 *   2. no `SETUP_TOKEN` on disk    → nothing to gate against → unavailable.
 *   3. submitted token must equal the on-disk token (constant-time compare).
 * Before the admin is stored the token is claimed atomically (rename, SETUP-RACE-001):
 * of two requests passing all three gates at once only one gets it. On success the
 * admin is persisted, the claim is burnt (single-use), and the visitor is redirected
 * to `/login`; a failed store gives the token back.
 *
 * Reachable without auth — registered with {@see AuthRole::GUEST} in
 * `backendConfig`. No friendly URL alias by design: a one-shot bootstrap route
 * should not live in the user-editable runtime navigation. Canonical URL:
 * `/backend/system/setup/setup` ({@see FirstAdminSetup::URL}). The token path and the
 * «pending» rule live in {@see FirstAdminSetup}, shared with the installer and with the
 * login page, which links here while the setup is pending.
 *
 * @see docs/topics/security.md
 */
class SetupController extends BackendAbstractController
{
    protected function setupAction(): HtmlResponse|RedirectResponse
    {
        // Gate 1: already provisioned → lock forever (and clean up any stale token).
        if (FirstAdminSetup::userExists($this->repo())) {
            FirstAdminSetup::discardToken(ABS_BASE_PATH);
            return $this->html(['mode' => 'locked']);
        }

        // Gate 2: no token → setup cannot be offered.
        $expected = FirstAdminSetup::readToken(ABS_BASE_PATH);
        if ($expected === null) {
            return $this->html(['mode' => 'unavailable']);
        }

        if (DI::getRequest()->isPost()) {
            return $this->handlePost($expected);
        }

        return $this->renderForm();
    }

    private function handlePost(string $expectedToken): HtmlResponse|RedirectResponse
    {
        $request  = DI::getRequest();
        $csrf     = trim($request->getPostParameter('csrf_token') ?? '');
        $token    = trim($request->getPostParameter('setup_token') ?? '');
        $username = trim($request->getPostParameter('username') ?? '');
        $password = $request->getPostParameter('password') ?? '';

        if (!DI::getCsrfService()->validate($csrf)) {
            return $this->renderForm('Sitzung abgelaufen, bitte erneut versuchen.', $username);
        }

        // Gate 3: token must match the on-disk value (constant-time).
        if ($token === '' || !hash_equals($expectedToken, $token)) {
            return $this->renderForm('Ungültiges Setup-Token.', $username);
        }

        // Build the admin. Roles are fixed server-side (never from the body);
        // the password is policy-evaluated — under the configured tier a weak one
        // is flagged for the every-login nag (and hard-blocked under veryStrong,
        // enforced by the validator).
        $tier = $this->passwordTier();
        $user = new BackendUser(BodyCleaner::cleanFor(BackendUser::class, ['username' => $username]));
        $user->setRoles([AuthRole::SUPER_USER]); // first account = the governor (ADR-021)
        $user->setSortKey(0);
        $user->seedAuthEpoch(time()); // a user store emptied by hand may have left sessions behind
        $user->setPasswordWeak(PasswordPolicy::isWeak($password, [$username], $tier));

        $validator = new BackendUserValidator($user, $this->repo(), $password, true, null, $tier);
        if (!$validator->isValid()) {
            return $this->renderForm(null, $username, $validator);
        }

        $user->setPasswordHash(password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]));

        // Claim the token atomically before storing (SETUP-RACE-001): two requests that both
        // passed gates 1–3 cannot both create a «first» admin — only one gets the file.
        $claim = FirstAdminSetup::claimToken(ABS_BASE_PATH, $token);
        if ($claim === null) {
            return $this->html(['mode' => 'unavailable']);
        }
        if (FirstAdminSetup::userExists($this->repo())) {
            FirstAdminSetup::burnClaim($claim); // an admin appeared meanwhile: gate 1 holds
            return $this->html(['mode' => 'locked']);
        }
        try {
            $this->em()->persist($user);
            $this->em()->flush();
        } catch (\Throwable $e) {
            FirstAdminSetup::releaseClaim(ABS_BASE_PATH, $claim); // nothing stored: the token stays usable
            throw $e;
        }

        // Single-use: burn the token so /setup locks immediately afterwards.
        FirstAdminSetup::burnClaim($claim);
        AccessLog::write('user.created', AccessLog::BACKEND, $user->getId(), $user->getUsername(), 'setup');

        $this->messageService->pushFlashAfterRedirect('success', 'Administrator-Konto erstellt. Bitte melde dich an.');
        if ($user->isPasswordWeak()) {
            $this->messageService->pushMessageAfterRedirect(
                'error',
                'Das gewählte Passwort ist unsicher. Du wirst bei jedem Login daran erinnert.'
            );
        }

        return $this->redirect('/login');
    }

    private function renderForm(?string $error = null, string $username = 'admin', ?BackendUserValidator $validator = null): HtmlResponse
    {
        $response = $this->html([
            'mode'              => 'form',
            'error'             => $error,
            'username'          => $username,
            'csrfToken'         => DI::getCsrfService()->getToken(),
            'validator'         => $validator,
            'passwordMinLength' => $this->passwordTier()->minLength(),
        ]);
        // Live password-strength meter (hint only; the server policy decides on save).
        // Reused from user management; on this full-page render it self-inits on DOM ready.
        $this->layoutManager->addJs('password-meter', self::NAMESPACE);
        // Show-password toggle on the password field (self-inits on DOM ready).
        $this->layoutManager->addJs('password-toggle', self::NAMESPACE);
        return $response;
    }

    private function repo(): BackendUserRepository
    {
        return $this->em()->getRepository(BackendUser::class);
    }
}
