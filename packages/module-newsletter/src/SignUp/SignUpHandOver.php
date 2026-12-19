<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Module\Newsletter\Marketing\MarketingRecords;

/**
 * What a confirmed sign-up request becomes (ADR-064 decision 16, build plan §4 «sign-up contract v1»):
 * the framework's part ends with «confirmed, by whom, when»; the hand-over does the rest — by default
 * the marketing record's yes ({@see \Z77\Module\Newsletter\Marketing\NewsletterSignUp}), in a
 * subscription shop a contact, a debtor and a contract.
 *
 * Registered under `signUpHandOvers`, key ⇒ class, in a module config or the extension file
 * `App/Config/signUpHandOversConfig.inc.php` of any module ({@see SignUpHandOvers}); a no-arg constructor,
 * the services through DI. Extend {@see AbstractSignUpHandOver} for the defaults.
 *
 * Rules (decisions 12, 17, 18, 22): {@see handOver()} runs without session, request and current user
 * (a capability POST or the backend calls it); it is called once per request by the framework, but MUST
 * be safe to call again for the same request id — the operator may repeat it — so it stores the request
 * id as the reference of what it creates and looks it up first; it re-validates the payload, which may
 * be days old; it gives the advertising yes only through the {@see MarketingRecords} instance it receives,
 * `consentByPerson()` when the PERSON confirmed, `recordConsent()` when the OPERATOR released; before
 * `consentByPerson()` it asks `refusedSince($request->email, $request->confirmedAt)` and gives no yes when that
 * is true — a run repeated days after the click would lift a «no» given since; it never puts a payload value into a mail. An exception means «failed»: the click stays recorded and the
 * operator repeats.
 *
 * Who may release, resend or repeat is NOT declared here: it is the config's role per controller action
 * of the operator's list (owner 2026-12-18, plan §0 Q3).
 */
interface SignUpHandOver
{
    /** The thing signed up for, for the confirmation page and mail («Newsletter», «Geschenkabo»). Plain text. */
    public function title(): string;

    /** How long the confirmation link is valid after the submit — the first, or the same one again that got its mail again —, in hours: 1 to 168 (owner Q2: 7 days by default). */
    public function linkHours(): int;

    /**
     * The confirmation mails one target address may get for this hand-over (decision 14, owner Q4): window
     * in seconds ⇒ the most mails in it; every window must hold. At least one window.
     *
     * @return array<int, int> e.g. `[86400 => 1]`, a shop `[3600 => 3, 86400 => 6]`
     */
    public function mailCap(): array;

    /** Whether the operator may release a request whose click is missing (owner Q6 b). Who may is the config's. */
    public function allowsRelease(): bool;

    /**
     * Plain-text lines that tell the holder of the link what he confirms — on the confirmation PAGE only,
     * escaped; never in the mail (decision 5: no typed text goes to an address the sender may not own).
     *
     * @param array<string, mixed> $payload the validated field values of the form
     * @return list<string>
     */
    public function summary(array $payload): array;

    /**
     * Does what the confirmed request stands for. Runs inside the framework's unit of work and behind the
     * marketing records' writers' lock (build plan §2.1); $records is that lock's instance — use it, never
     * a second `MarketingRecords::create()`.
     *
     * @throws \Throwable anything = the hand-over failed (decision 18); a refusal is a result, not an exception
     */
    public function handOver(SignUpRequest $request, MarketingRecords $records): HandOverResult;
}
