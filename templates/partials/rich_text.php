<?php

/****************************************
 * A LANGUAGE TEXT WITH A LITTLE MARKUP *
 ****************************************/

/**
 * A language text with a little markup: `x` is shown as code, **x** in
 * bold, and [label](/path) is a link to a page of this site.
 *
 * Texts in lang/en.php stay plain text, so translators never write HTML.
 * The whole text is escaped first; only then are the marks turned
 * into <code>, <strong> and <a>, so nothing in the text can become other HTML.
 * A link may only point inside the site: its path starts with "/" and holds
 * only letters, digits, "/", "-", "_" and "#".
 *
 *   <p><?= $template->render('partials/rich_text', ['text' => $t->text('install.locked.update')]) ?></p>
 *
 * Variables: $text (string, a text from the language file, placeholders already filled),
 * $basePath (string, optional: needed only for texts with links).
 *
 * Shown in many places, among them templates/admin/guide/faq.php,
 * templates/admin/guide/manual.php and templates/install/config_upload.php.
 */

/**********************************************************************
 * TEMPLATE PARTIALS RICH TEXT: ESCAPE, THEN TURN THE MARKS INTO TAGS *
 **********************************************************************/

$textHtml = e($text);
$textHtml = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $textHtml);
$textHtml = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $textHtml);
$linkStart = '<a href="' . e($basePath ?? '');
$textHtml = (string) preg_replace('#\[([^\]]+)\]\((/[A-Za-z0-9/_\#-]*)\)#', $linkStart . '$2">$1</a>', $textHtml);
?>
<?= $textHtml ?>
