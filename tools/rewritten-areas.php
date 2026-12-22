<?php

/*****************************************
 * FOLDERS ALREADY ON THE BANNER PATTERN *
 *****************************************/

declare(strict_types=1);

/**
 * Read by check-banners.php and check-headers.php. The folders (and single
 * files) listed here have been rewritten to the banner pattern, so the
 * stricter rules apply to them: a banner on the file and on every public
 * function, and no outside references in comments. A folder is added when its rewrite is done; once
 * every folder is listed, this file goes and the rules apply everywhere.
 *
 * @return list<string> (PHPStan strict code check)
 */
return [
    'src/Domain/Play',
    'src/Infra/Play',
    'src/Http/Web/Play',
    'src/Domain/Tournament',
    'src/Infra/Tournament',
    'src/Http/Web/Tournament',
    'src/Domain/Review',
    'src/Infra/Review',
    'src/Http/Web/ReviewController.php',
];
