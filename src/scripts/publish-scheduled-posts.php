<?php

use App\Services\App\Post\PostPublicationService;
use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Не запускаем публикацию при опечатке в параметрах проверки.
if (! isset($argv) || array_diff(array_slice($argv, 1), ['--dry-run', '--verbose'])) {
    fwrite(STDERR, "Допустимые параметры: --dry-run (без публикации), --verbose (показать результат).\n");
    exit(2);
}

$dryRun = in_array('--dry-run', $argv, true);

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $count = $app->make(PostPublicationService::class)->publishDue(dryRun: $dryRun);
} catch (Throwable $error) {
    report($error);
    $action = $dryRun ? 'проверить' : 'опубликовать';
    fwrite(STDERR, "Не удалось {$action} отложенные посты. Проверьте журнал Laravel.\n");
    exit(1);
}

if ($dryRun) {
    echo now()->toIso8601String()." Проверка пройдена. Готово к публикации — {$count}. Посты не изменены.\n";
} elseif (in_array('--verbose', $argv, true)) {
    echo "Опубликовано постов: {$count}\n";
}
