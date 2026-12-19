<?php
namespace Z77\Module\Backend\Ui\Controllers\System;

use Z77\Core\DI,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Backend\Ui\System\AccessLogListing,
    Z77\Module\Backend\Ui\System\AccessLogNames,
    Z77\Shared\Auth\AccessLog,
    Z77\Shared\Entities\BackendUser,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition
;

/**
 * Service › Protokolle › Anmeldeprotokoll: who signed in to the backend, the member area and the app,
 * who was refused, whose access changed ({@see AccessLog}, access-log.md). Read only; the module
 * role ADMIN is the rule, no entry of its own in `backendConfig`.
 *
 * URL: /backend/system/access-log/list. The toolbar (`list.hc2.tpl.php`) holds the two filters, the
 * action cell stays empty.
 */
class AccessLogController extends BackendAbstractController
{
    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $definition = ColumnChoice::apply(AccessLogListing::definition());
        $state      = $definition->readRequest($request);
        $log        = AccessLog::recent();
        $names      = new AccessLogNames(DI::getModuleManager(), $this->em()->getRepository(BackendUser::class));
        $roleLabels = BackendUserController::roleLabels();

        // What the row shows is what the search finds: the same closures for both.
        $user   = $names->user(...);
        $detail = static function (array $row) use ($names, $roleLabels): string {
            $actor = $names->actor($row);

            return implode(', ', array_filter([AccessLogListing::detail($row, $roleLabels), $actor !== '' ? 'durch ' . $actor : '']));
        };
        $rows   = AccessLogListing::apply($log['rows'], $state, $user, $detail);
        $paging = $state->paging(count($rows));

        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — a page request only.
        if (!ListDefinition::isFetch($request)) {
            $this->help->attach('System/AccessLogController/list.help', self::NAMESPACE, [], 'Hilfe: Anmeldeprotokoll', toolbar: true);
        }

        return $this->html([
            'rows'       => array_slice($rows, $paging->offset(), $paging->pageSize),
            'cut'        => $log['cut'],
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'user'       => $user,
            'detail'     => $detail,
        ]);
    }
}
