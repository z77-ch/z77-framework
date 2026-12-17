<?php
/**
 * Backend mount of Newsletter › Marketing-Datensätze (ADR-062 stage 5, ADR-018 pattern): pin the page body
 * to the fragment's `listAction` template in `module-newsletter`. One-line delegation — the layout
 * lives with the fragment, not the host.
 */
return \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::config();
