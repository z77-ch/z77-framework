<?php

namespace Z77\Module\Newsletter\Marketing;

/**
 * Lists the e-mail addresses that have a marketing record (ADR-063 decisions 5 and 8), registered
 * under `marketingAddresses` ({@see MarketingProviders}). {@see MarketingRecords::reconcile()} asks
 * every provider before every recipient list: an address without a record gets one («never asked»),
 * an unanswered record no provider lists any more goes.
 *
 * Works without session, request or current user (the job asks too). It lists ALL its addresses at
 * every call and THROWS when it cannot — a shorter list would remove records. It leaves out what is
 * no e-mail address.
 */
interface AddressProvider
{
    /** @return iterable<MarketingAddress> the first one of an address names its record */
    public function addresses(): iterable;
}
