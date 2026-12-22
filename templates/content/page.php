<?php

/****************************************************
 * A STATIC PAGE BY THE ADMIN, SUCH AS /PAGES/RULES *
 ****************************************************/

/**
 * A static page by the admin, such as /pages/rules.
 *
 * Variables: $page (content item: title, body), $template.
 *
 * Shown by ContentController.
 */
?>
<?= $template->render('content/text', ['text' => $page['body']]) ?>
