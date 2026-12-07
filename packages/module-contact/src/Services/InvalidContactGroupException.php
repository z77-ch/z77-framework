<?php

namespace Z77\Module\Contact\Services;

use Z77\Module\Contact\Validators\ContactGroupValidator;

/** A contact-group save refused by its validator — the dialog shows the field errors of `$validator` and re-renders `$draft`. */
final class InvalidContactGroupException extends ContactException
{
    public function __construct(
        public readonly ContactGroupValidator $validator,
        public readonly ContactGroupDraft $draft,
    ) {
        parent::__construct('Contact group is not valid: ' . implode(' | ', [...$validator->getErrors(), ...$validator->getFieldErrors()]));
    }
}
