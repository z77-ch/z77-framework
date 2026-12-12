# Findings — 01 auth-sessions

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: package 01, static inspection of the clean checkout. No harness or live requests were run.

## Findings

### EXT-AUTH-01 — An invitation can attach a membership after redemption was refused

- **Severity:** high
- **Location:** `packages/module-member/src/Services/InvitationFlow.php:367`, `:392`, `:406`, `:480`, `:493`; `packages/module-member/src/Services/TokenService.php:124`, `:215`.
- **What is wrong:** MEM-TOKEN-RACE-001 serializes the token transition, and the token service correctly returns null when a different operation has already consumed or revoked the token. The invitation flow grants the project membership and notifies the operator even if the locked transition returned null. The new-account branch also inserts the account before that transition. This is a gap in the fix at its call sites.
- **Attack / failure scenario:** An invitation is revoked while acceptance is already being processed. For an existing account, the project join hook can still run after revocation won the token lock. Duplicate accepts can also invoke the hook twice. The concrete grant depends on the project's hook.
- **Suggested fix:** Make successful token consumption a precondition for the grant and notification. For a new account, coordinate token reservation and account creation so a losing request leaves no new account and an unrelated registration failure does not silently burn a usable invitation.
- **Confidence:** certain

### EXT-AUTH-02 — Member sign-out of all devices leaves other live sessions signed in

- **Severity:** high
- **Location:** `packages/module-member/res/i18n/de.json:181`; `packages/module-member/src/Ui/Controllers/Main/ProfileController.php:524`; `packages/module-member/src/Services/DeviceKeys.php:172`; `packages/module-member/src/Services/MemberAuth.php:52`; `packages/module-member/src/Services/MemberSession.php:60`, `:75`.
- **What is wrong:** The success message says every access now requires a login link. The action removes remembered-device keys only. A live member session is checked against the account's existence and a sliding idle clock. There is no account-wide revocation stamp or absolute deadline. Operator TOTP reset and TOTP enrollment also leave other live sessions intact.
- **Attack / failure scenario:** A member uses the all-device action to contain a copied session cookie. The other session continues to reach member routes while it stays active, even after the member is told a fresh link is required.
- **Suggested fix:** Bind sessions to an account-level revocation generation and advance it on account-wide sign-out. Preserve the initiating session only if that is the intended contract. Decide explicitly which TOTP changes advance the same generation.
- **Confidence:** certain

### EXT-AUTH-03 — Member TOTP enrollment leaves pre-enrollment remembered keys valid

- **Severity:** high
- **Location:** `packages/module-member/src/Services/TotpSetup.php:89`, `:182`; `packages/module-member/src/Services/MemberAuth.php:76`; `packages/module-member/src/Services/DeviceKeys.php:84`.
- **What is wrong:** TOTP enrollment saves only the new factor state. Existing remembered keys carry no proof of when the factor was satisfied, and the restore path starts a fresh session after authenticating the key alone. The comment that a key was issued after a complete login covers the policy at issuance time.
- **Attack / failure scenario:** A remembered key was issued before the member enabled TOTP. That key still restores a new session under the stronger policy without proving the newly enrolled factor.
- **Suggested fix:** Invalidate old keys as part of successful enrollment, and bind key issue and restore to the current account authentication generation so an in-flight restore cannot preserve the old assurance level.
- **Confidence:** certain

### EXT-AUTH-04 — Member TOTP enrollment trusts the existing session as the only account proof

- **Severity:** medium
- **Location:** `packages/module-member/src/Ui/Controllers/Main/ProfileController.php:549`; `packages/module-member/src/Services/TotpSetup.php:59`, `:89`, `:125`.
- **What is wrong:** Enrollment requires CSRF and a code generated from the secret that the current session just received. There is no recent mailbox proof, and successful enrollment produces a log entry and an in-session message only.
- **Attack / failure scenario:** Someone already in possession of a member session can bind their own authenticator to a previously unenrolled account. The legitimate member's next magic-link login then requires the new authenticator, leaving the member dependent on operator reset.
- **Suggested fix:** Require fresh, purpose-bound mailbox proof for enrollment and send an account-owner notification on successful factor changes.
- **Confidence:** certain

### EXT-AUTH-05 — Backend authorization keeps cached roles when the account lookup throws

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Services/AuthService.php:153`, `:198`; `packages/kernel/persistence/src/File/Storage/FileStorage.php:31`; `docs/topics/login.md:422`.
- **What is wrong:** A failed account lookup is accepted as a current session. Invalid nonempty JSON triggers a concrete exception in the production file driver. Requests that can complete without the user store can then authorize using the old role snapshot for the remainder of the applicable session clocks. This differs from the documented fail-open throttle decision, which concerns rate counters.
- **Attack / failure scenario:** During a user-store corruption incident, a session whose epoch should already be obsolete can pass the ACL with cached roles. Store failure is a prerequisite. There is no evidence here that a web caller can cause it.
- **Suggested fix:** Refuse privileged authorization on lookup failure while keeping a recoverable service error distinct from an ordinary sign-out. Narrow any offline fixture accommodations to the fixture.
- **Confidence:** certain for the authorization branch; end-to-end impact depends on the action

## Challenges to decisions

- **ADR-029, member role projection.** Shipped activation grants CUSTOMER, and no shipped guest flow that sets elevated roles was identified. A project activation hook receives a mutable account before it is saved, and the projection accepts its role list as-is. Since the shared gate compares levels across realms, an extension assigning a backend-level role to a member can unlock matching backend routes. Keep project member authorization extensible while enforcing the backend realm boundary explicitly. The stock member module also deliberately falls back to GUEST for unlisted routes. A project override adding a protected action needs an explicit ACL entry.
- **SEC-004, IP throttle forgiveness.** Password reset intentionally clears the address-wide failure count as well as the resetting account's count. The rationale considers guessing that same account's password. It overlooks the effect on attempts across other accounts from the same origin. Preserve the address-wide budget and provide a narrow recovery path for the account that completed reset.
- **LOGIN-REMEMBER-001, device replay response.** The code classifies any validator mismatch for a live selector as reuse, including a mismatch with neither retained hash. A selector alone should not authorize account-wide revocation. Distinguish authenticated replay evidence from an invalid credential when deciding whether to raise the account stamp.

## Checked and fine

- **ACL routing:** `ControllerHandler` uses reflection to canonicalize the loaded class and declared action name, and `AuthService` uses that same resolved tuple for the request ACL. Exact controller and action entries take precedence over their corresponding wildcards. The raw member tenant choice has one consumer, `TenantChoice::activeRef()`, which checks current memberships.
- **Backend create/edit:** The fixed add action carries `#[Csrf]`; existing-account edits check an entity-specific token. The inspected 2FA mutation actions require Fetch POST, with the guard's POST token.
- **Session transitions:** Backend login, password-to-code transition, stamp renewal, and member start/end regenerate the session ID. Backend logout clears the backend identity and enrollment/pending slots without regenerating. The session-global CSRF token survives these transitions. No independent cross-account authorization resulting from that token lifetime was established in this pass.
- **Clocks and TOTP:** Backend live polls leave the idle timestamp alone. Password and password-only device markers are epoch-bound, expire, and converge on the same code check. The device marker preserves its existing remembered key. A new request with an obsolete backend session stamp is normally rejected on a successful store read.
- **Token operations:** Backend reset issue, consume and purge serialize against the same token file lock, and the reset POST checks its CSRF token and TOTP before consumption. Member direct login and other-device approval both require successful locked redemption before proceeding. The invitation call sites are covered by EXT-AUTH-01.
