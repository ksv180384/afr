<?php

use Symfony\Component\Process\Process;

it('runs the standalone PHP script from outside the project and reports failures to cron', function () {
    $file = tempnam(sys_get_temp_dir(), 'afr-posts-');
    $command = [PHP_BINARY, base_path('scripts/publish-scheduled-posts.php')];
    $env = [
        'APP_CONFIG_CACHE' => $file.'.config.php',
        'APP_TIMEZONE' => 'Europe/Moscow',
        'DB_URL' => '',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $file,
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
        $check = new Process([...$command, '--dry-run'], sys_get_temp_dir(), $env);
        $check->mustRun();
        expect($check->getOutput())->toContain('Проверка пройдена. Готово к публикации — 1. Посты не изменены.')
            ->and($check->getOutput())->toContain('+03:00')
            ->and($check->getErrorOutput())->toBe('')
            ->and($posts())->toBe($before);

        $typo = new Process([...$command, '--dryrun'], sys_get_temp_dir(), $env);
        expect($typo->run())->toBe(2)
            ->and($typo->getErrorOutput())->toContain('--dry-run')
            ->and($posts())->toBe($before);

        $run = new Process($command, sys_get_temp_dir(), $env);
        $run->mustRun();
        expect($run->getOutput())->toBe('')
            ->and($run->getErrorOutput())->toBe('')
            ->and($db->query('SELECT status_id FROM posts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe([2, 1, 3]);
        $after = $posts();
        expect($after[0]['scheduled_at'])->toBeNull()
            ->and($after[0]['published_at'])->not->toBeNull()
            ->and($after[0]['updated_at'])->toBe($after[0]['published_at'])
            ->and(array_slice($after, 1))->toBe(array_slice($before, 1));

        $repeat = new Process([...$command, '--verbose'], sys_get_temp_dir(), $env);
        $repeat->mustRun();
        expect(trim($repeat->getOutput()))->toBe('Опубликовано постов: 0')
            ->and($posts())->toBe($after);

        $check->mustRun();
        expect($check->getOutput())->toContain('Готово к публикации — 0.');

        $db->exec("INSERT INTO post_statuses VALUES (4, 'scheduled')");
        expect($run->run())->toBe(1)
            ->and($run->getErrorOutput())->toContain('post_statuses')
            ->and($posts())->toBe($after);

        $db->exec('DELETE FROM post_statuses WHERE id = 4');
        $db->exec('DROP TABLE posts');
        expect($check->run())->toBe(1)
            ->and($check->getErrorOutput())->toContain('Не удалось проверить')
            ->and($run->run())->toBe(1)
            ->and($run->getErrorOutput())->toContain('Не удалось опубликовать');
    } finally {
        unset($posts, $db);
        unlink($file);
    }
});

it('refuses ambiguous database settings without printing the connection URL', function () {
    $file = tempnam(sys_get_temp_dir(), 'afr-posts-');
    try {
        $check = new Process([PHP_BINARY, base_path('scripts/publish-scheduled-posts.php'), '--dry-run'], sys_get_temp_dir(), [
            'APP_CONFIG_CACHE' => $file.'.config.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $file,
            'DB_URL' => 'mysql://user:private-test-password@localhost/example',
        ]);
        expect($check->run())->toBe(1)
            ->and($check->getErrorOutput())->toContain('DB_URL')
            ->and($check->getErrorOutput())->not->toContain('private-test-password')
            ->and($check->getOutput())->toBe('');
    } finally {
        unlink($file);
    }
});
