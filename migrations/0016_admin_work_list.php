<?php

/**
 * Migration 16: the admin work list (Admin-1, A170-A177).
 *
 * admin_tasks: recurring tasks with a due date (A167, A175).
 * - role:           who the task is for: 'admin' (technical admin) or 'teacher';
 * - owner_id:       one person's own task, or NULL for everyone with the role;
 * - code:           a built-in task's fixed name (for example 'chat_review'), or '' for an own task;
 * - title:          the admin's own words for an own task ('' for built-in tasks, whose text is in lang/);
 * - interval_days:  how often it comes back; ticking it off moves due_at on by this many days;
 * - due_at:         when it is due next;
 * - done_at:        when it was last ticked off, or NULL.
 *
 * admin_messages: messages from members to the admins (A174).
 * - read_at:        when an admin opened it, or NULL (unread messages are counted);
 * - summarised_at:  when it went out in the daily summary email, or NULL.
 *
 * error_groups: the error log, grouped by message (A172).
 * - fingerprint:    a hash of the error's kind and message, the same for every repeat;
 * - handled_at:     "mark handled": hidden until it happens again after this time;
 * - is_ignored:     "ignore this kind": never shown as waiting, until the admin undoes it.
 *
 * reminders_sent: one row per reminder already sent, so none goes out twice (A176).
 *
 * New tables only, so everything keeps working before it runs (A54).
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

$tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return new Migration(16, 'Admin work list', [
    new MigrationStep(
        'Create admin_tasks',
        'CREATE TABLE {admin_tasks} ('
        . ' id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' role VARCHAR(20) NOT NULL,'
        . ' owner_id INT UNSIGNED NULL,'
        . " code VARCHAR(40) NOT NULL DEFAULT '',"
        . " title VARCHAR(200) NOT NULL DEFAULT '',"
        . ' interval_days SMALLINT UNSIGNED NOT NULL,'
        . ' due_at DATETIME(3) NOT NULL,'
        . ' done_at DATETIME(3) NULL,'
        . ' KEY admin_tasks_by_role (role, due_at)'
        . ') ' . $tableOptions,
    ),
    new MigrationStep(
        'Add the built-in admin tasks',
        "INSERT INTO {admin_tasks} (role, owner_id, code, title, interval_days, due_at) VALUES"
        . " ('admin', NULL, 'news_week', '', 7, UTC_TIMESTAMP(3)),"
        . " ('admin', NULL, 'chat_review', '', 7, UTC_TIMESTAMP(3)),"
        . " ('admin', NULL, 'read_manual', '', 90, UTC_TIMESTAMP(3))",
    ),
    new MigrationStep(
        'Create admin_messages',
        'CREATE TABLE {admin_messages} ('
        . ' id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' sender_id INT UNSIGNED NOT NULL,'
        . ' subject VARCHAR(200) NOT NULL,'
        . ' body TEXT NOT NULL,'
        . ' created_at DATETIME(3) NOT NULL,'
        . ' read_at DATETIME(3) NULL,'
        . ' summarised_at DATETIME(3) NULL,'
        . ' KEY admin_messages_by_read (read_at, created_at)'
        . ') ' . $tableOptions,
    ),
    new MigrationStep(
        'Create error_groups',
        'CREATE TABLE {error_groups} ('
        . ' id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' fingerprint CHAR(40) NOT NULL,'
        . ' kind VARCHAR(200) NOT NULL,'
        . ' message VARCHAR(1000) NOT NULL,'
        . ' place VARCHAR(300) NOT NULL,'
        . ' times INT UNSIGNED NOT NULL DEFAULT 0,'
        . ' first_at DATETIME(3) NOT NULL,'
        . ' last_at DATETIME(3) NOT NULL,'
        . ' handled_at DATETIME(3) NULL,'
        . ' is_ignored TINYINT(1) NOT NULL DEFAULT 0,'
        . ' UNIQUE KEY error_groups_fingerprint (fingerprint)'
        . ') ' . $tableOptions,
    ),
    new MigrationStep(
        'Create reminders_sent',
        'CREATE TABLE {reminders_sent} ('
        . ' code VARCHAR(40) NOT NULL,'
        . ' ref_id INT UNSIGNED NOT NULL,'
        . ' user_id INT UNSIGNED NOT NULL,'
        . ' sent_at DATETIME(3) NOT NULL,'
        . ' PRIMARY KEY (code, ref_id, user_id)'
        . ') ' . $tableOptions,
    ),
]);
