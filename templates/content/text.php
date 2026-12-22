<?php

/*****************************
 * PLAIN TEXT FROM THE ADMIN *
 *****************************/

/**
 * Plain text from the admin (news, tips, FAQ, pages) as
 * paragraphs: a blank line starts a new paragraph, a single line break
 * stays a line break. Everything is escaped, so content can never carry
 * HTML or a script.
 *
 * Variables: $text (string).
 *
 * Shown by templates/community/profile.php, templates/content/faq.php,
 * templates/content/news.php, templates/content/page.php and
 * templates/home.php.
 */
$paragraphs = preg_split('/\R\s*\R/', trim($text)) ?: [];
?>
<?php foreach ($paragraphs as $paragraph) : ?>
    <?php $lines = preg_split('/\R/', trim($paragraph)) ?: []; ?>
    <p><?php foreach ($lines as $index => $line) : ?><?php if ($index > 0) : ?><br><?php endif; ?><?= e($line) ?><?php endforeach; ?></p>
<?php endforeach; ?>
