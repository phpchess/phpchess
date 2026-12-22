<?php

/*********************
 * PLAY THE COMPUTER *
 *********************/

/**
 * Play the computer: every computer player as a
 * card with face, name, rating, personality and bio, and a button to start an
 * unrated game against it. One column on a phone.
 * "Choose" goes back to the new game pop-up with the player chosen, so the
 * pace and colour are picked there.
 *
 * Variables: $players (list of ComputerPlayer, weakest first),
 * $faces (array of player id => face URL, or null when the player has no face yet),
 * $basePath, $csrfToken, $t.
 *
 * Shown by ComputerController.
 */

?>
<p><?= e($t->text('computer.intro')) ?></p>

<ul class="card-list computer-players">
    <?php foreach ($players as $player) : ?>
        <li class="card computer-player">
            <!-- ===== Who the player is ===== -->
            <?php if ($faces[$player->id] !== null) : ?>
                <img class="computer-face" src="<?= e($faces[$player->id]) ?>" alt="" width="100" height="100" loading="lazy">
            <?php else : ?>
                <img class="computer-face" src="<?= e($basePath) ?>/assets/avatars/knight.svg" alt="" width="100" height="100" loading="lazy">
            <?php endif; ?>
            <p class="card-title"><?= e($player->name) ?> <span class="badge"><?= e($t->text('computer.label')) ?></span></p>
            <p class="muted">
                <?= e($t->text('computer.rating', ['elo' => $player->elo])) ?>
                · <?= e($t->text('computer.personality.' . $player->personality)) ?>
                <?php if ($player->age !== null) : ?>
                    · <?= e($t->text('computer.age', ['age' => $player->age])) ?>
                <?php endif; ?>
            </p>
            <p><?= e($player->bio) ?></p>
            <?php if ($player->slowOnPhones) : ?>
                <p class="hint"><?= e($t->text('computer.slow_on_phones')) ?></p>
            <?php endif; ?>

            <!-- ===== Choosing: back to the new game pop-up, this player already chosen (A85) ===== -->
            <div class="card-actions">
                <a class="button" href="<?= e($basePath) ?>/play?new=computer&amp;player=<?= e($player->id) ?>"><?= $template->render('partials/icon', ['icon' => 'play']) ?> <?= e($t->text('computer.choose', ['name' => $player->name])) ?></a>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
