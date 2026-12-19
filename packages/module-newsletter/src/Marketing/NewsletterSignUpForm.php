<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Shared\Forms\FormDefinition;

/**
 * The default sign-up form (ADR-064 decision 21, owner Q8): the e-mail address, nothing else. It sends no
 * form mail — `Main\SignUpController` hands a valid submit to `SignUp\SignUpRequests::request()` — so there is no
 * emailConfig entry of this key; it is the scope of the bot and rate limits.
 *
 * No `checkUrl()`: the handler derives the blur endpoint from the routing target, whatever alias the project
 * gave the page.
 */
final class NewsletterSignUpForm extends FormDefinition
{
    public const EMAIL = 'email';

    public function formKey(): string
    {
        return 'newsletter-signup';
    }

    public function fields(): array
    {
        return [
            self::EMAIL => [
                'label'        => 'form.field.email',
                'type'         => self::TYPE_EMAIL,
                'autocomplete' => 'email',
                // 254: the longest address, the width of `signup_request.email`.
                'rules'        => ['required' => true, 'max' => 254, 'email' => true],
            ],
        ];
    }
}
