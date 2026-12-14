<?php

use Symfony\Component\Process\Process;

it('runs the publication script from outside the project and reports failures to cron', function () {
    $file = tempnam(sys_get_temp_dir(), 'afr-posts-');
    $script = [PHP_BINARY, base_path('scripts/publish-scheduled-posts.php')];
    $env = [
        'APP_ENV' => 'testing',
        'APP_CONFIG_CACHE' => $file.'.config.php',
        'DB_URL' => '',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $file,
        'LOG_CHANNEL' => 'null',
    ];

    try {
        $db = new PDO('sqlite:'.$file);
        $db->exec('CREATE TABLE post_statuses (id INTEGER PRIMARY KEY, alias TEXT)');
        $db->exec("INSERT INTO post_statuses VALUES (1, 'scheduled'), (2, 'published'), (3, 'under-moderation')");
        $db->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, status_id INTEGER, scheduled_at TEXT, published_at TEXT, updated_at TEXT)');
        $db->exec("INSERT INTO posts (id, status_id, scheduled_at) VALUES
            (1, 1, '2000-01-01 10:00:00'), (2, 1, '2099-01-01 10:00:00'), (3, 3, '2000-01-01 10:00:00')");

        $posts = fn () => $db->query('SELECT * FROM posts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $before = $posts();
        $check = new Process([...$script, '--dry-run'], sys_get_temp_dir(), $env);
        $check->mustRun();
        expect($check->getOutput())->toContain('Проверка пройдена. Готово к публикации — 1. Посты не изменены.')
            ->and($check->getErrorOutput())->toBe('')
            ->and($posts())->toBe($before);

        $typo = new Process([...$script, '--dryrun'], sys_get_temp_dir(), $env);
        expect($typo->run())->toBe(2)
            ->and($typo->getErrorOutput())->toContain('--dry-run')
            ->and($posts())->toBe($before);

        $run = new Process($script, sys_get_temp_dir(), $env);
        $run->mustRun();
        expect($run->getOutput())->toBe('')
            ->and($run->getErrorOutput())->toBe('')
            ->and($db->query('SELECT status_id FROM posts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe([2, 1, 3]);

        $repeat = new Process([...$script, '--verbose'], sys_get_temp_dir(), $env);
        $repeat->mustRun();
        expect(trim($repeat->getOutput()))->toBe('Опубликовано постов: 0');

        $check->mustRun();
        expect($check->getOutput())->toContain('Готово к публикации — 0.');

        $db->exec('DROP TABLE posts');
        expect($check->run())->toBe(1)
            ->and($check->getErrorOutput())->toContain('Не удалось проверить');
        expect($run->run())->toBe(1)
            ->and($run->getErrorOutput())->toContain('Не удалось опубликовать');
    } finally {
        unset($posts, $db);
        unlink($file);
    }
});
