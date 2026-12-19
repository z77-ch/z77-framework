<?php
/**
 * The default sign-up form in the website's layout (ADR-064 decision 21, board S3): heading and lead from
 * `signUpTexts`, the website's shared form partial — unchanged, the project's own one where it overrides it —,
 * and under its button one line with the link to the website's privacy page.
 *
 * @var string $heading
 * @var string $lead
 * @var string $privacyUrl  '' = the website has no privacy page: no line
 * @var \Z77\Shared\Forms\PublicForm $form
 * @var array<string,array>  $fields
 * @var array<string,string> $errors
 * @var string $formError
 * @var string $checkUrl
 * @var string $csrfToken
 */
$formHtml = $this->partial('partials/publicForm', [
    'form'      => $form,
    'fields'    => $fields,
    'errors'    => $errors,
    'formError' => $formError,
    'checkUrl'  => $checkUrl,
    'csrfToken' => $csrfToken,
], 'Z77\\Module\\Frontend');

/* The line stands inside the form, right under its button (board S3). The partial has no place for it and is
   every public form's, so it is put in front of the closing tag here: everything in it is escaped, and it
   works with a project's own partial as well. */
if ($privacyUrl !== '') {
    $link     = '<a href="' . e($privacyUrl) . '" style="text-decoration: underline;">' . e(t('newsletter.signup.privacyLink')) . '</a>';
    $line     = '<p class="fe-form__note">' . str_replace('{$link}', $link, e(t('newsletter.signup.privacy'))) . '</p>';
    $formHtml = str_replace('</form>', $line . "\n        </form>", $formHtml);
}
?>
<section class="fe-section fe-section--form">
    <div class="fe-container">
        <h1 class="fe-section__title"><?= e($heading) ?></h1>
        <p class="fe-section__lead"><?= e($lead) ?></p>
    </div>
</section>
<?= raw($formHtml) ?>
