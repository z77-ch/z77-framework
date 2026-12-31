/* z77 page editor — the backend side (ADR-045 §4)
 *
 * Loaded only by ContentController::slotAction on its bare page, which the
 * website shows in an iframe (content-edit.js of module-frontend). Three jobs:
 *
 *   1. Start the block editor on the full page. In the shell the editor is a
 *      modal and `load-script` runs its init; here the page is loaded whole, so
 *      the init runs once on DOMContentLoaded against the page body
 *      ([data-z77-popup-body], html-bare-skeleton). A form re-rendered after a
 *      failed save brings its own `load-script` command, as in the shell.
 *   2. Closing: «Abbrechen» ([data-ce-slot-close]) and Esc ask the parent window
 *      to close the editor — {type: 'z77:content-edit-close'}, same origin only.
 *      Esc is handled here because a key pressed inside the iframe never reaches
 *      the parent document. One layer per press: the editor closes only when
 *      nothing stands above the form (a window, a dialog, a popover).
 *   3. The website's own × and Esc: {type: 'z77:content-edit-back'} from the parent
 *      window takes off the layer in front, as an Esc in here does; with none it asks
 *      the parent to close. `data-content-edit-back` on <html> says that this page
 *      listens; any other page in the frame (a login) is closed by the website itself.
 *
 * Saving is not handled here: the server answers a successful save with the
 * core command `post-message` {type: 'z77:content-saved'}.
 */
(function () {
    'use strict';

    function closeEditor() {
        if (window.parent === window) return;
        window.parent.postMessage({ type: 'z77:content-edit-close' }, window.location.origin);
    }

    // One step back, asked for by the website. An Esc sent through the page takes the ways of a real
    // one: the menu, the picker and the dialogs close in their order and ask about unsaved changes,
    // and with nothing above the form the listener below closes the editor. The browser closes a
    // popover only for a real key, so that one is closed here.
    function back() {
        var tree = document.querySelector('[data-tree-picker-on] details[open]');
        var key  = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
        if (!(tree || document.body).dispatchEvent(key) || !_Z77.core.windows.popoverOpen()) return;
        var open = document.querySelectorAll(':popover-open');
        open[open.length - 1].hidePopover();
    }

    document.addEventListener('DOMContentLoaded', function () {
        var body = document.querySelector('[data-z77-popup-body]');
        var init = _Z77.scriptInit['content-editor'];
        if (body && typeof init === 'function') init(body);
        document.documentElement.setAttribute('data-content-edit-back', '');
    });
    window.addEventListener('message', function (e) {
        if (window.parent === window || e.origin !== window.location.origin || e.source !== window.parent) return;
        if (e.data && e.data.type === 'z77:content-edit-back') back();
    });

    // Delegated: the cancel button is replaced with the form after a failed save.
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('[data-ce-slot-close]')) closeEditor();
    });

    // On window, after every handler of the document: core.js closes the layer in front
    // (the picker, «Bild anpassen») and marks the key as used. An open popover or native
    // dialog is closed by the browser, which marks nothing.
    window.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || e.defaultPrevented) return;
        if (document.querySelector('dialog[open]') || _Z77.core.windows.popoverOpen()) return;
        closeEditor();
    });
})();
