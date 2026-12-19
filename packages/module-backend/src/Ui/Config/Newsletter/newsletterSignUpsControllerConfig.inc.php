<?php
/**
 * Backend mount of Newsletter › Anmeldungen (ADR-064 stage 5, ADR-018 pattern): pin the page body to the
 * fragment's `listAction` template in `module-newsletter`. One-line delegation — the layout lives with the
 * fragment, not the host.
 */
return \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::config();
