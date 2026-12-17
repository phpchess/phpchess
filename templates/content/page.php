<?php
/**
 * A static page by the admin (C-09), such as /pages/rules.
 *
 * Variables: $page (content item: title, body), $template.
 */
?>
<?= $template->render('content/text', ['text' => $page['body']]) ?>
