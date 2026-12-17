<?php
/**
 * A language text with a little markup (A231): `x` is shown as code, **x** in bold.
 *
 * Texts in lang/en.php stay plain text, so translators never write HTML.
 * The whole text is escaped first (K6); only then are the two marks turned
 * into <code> and <strong>, so nothing in the text can become other HTML.
 *
 *   <p><?= $template->render('partials/rich_text', ['text' => $t->text('install.locked.update')]) ?></p>
 *
 * Variables: $text (string, a text from the language file, placeholders already filled).
 */

// --- Escape, then turn the marks into tags ---
$textHtml = e($text);
$textHtml = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $textHtml);
$textHtml = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $textHtml);
?>
<?= $textHtml ?>
