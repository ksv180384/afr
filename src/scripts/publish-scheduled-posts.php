<?php

use App\Services\App\Post\ScheduledPostPublisher;
use Composer\Autoload\ClassLoader;
use Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Опечатка в --dry-run не должна приводить к публикации.
if (! isset($argv) || array_diff(array_slice($argv, 1), ['--dry-run', '--verbose'])) {
    fwrite(STDERR, "Допустимые параметры: --dry-run (без публикации), --verbose (показать результат).\n");
    exit(2);
}

$dryRun = in_array('--dry-run', $argv, true);
$root = dirname(__DIR__);

try {
    require $root.'/app/Services/App/Post/ScheduledPostPublisher.php';
    [$settings, $timezone] = postCronSettings($root);
    $db = postCronConnection($settings);
    $now = new DateTimeImmutable('now', new DateTimeZone($timezone));
    $count = ScheduledPostPublisher::run($db, $now, $dryRun);
} catch (Throwable $error) {
    // Ошибки PDO и парсера .env могут содержать пароль или строку подключения.
    $detail = get_class($error) === RuntimeException::class
        ? $error->getMessage()
        : get_class($error).' (код '.$error->getCode().'). Проверьте конфигурацию, подключение к БД и миграции.';
    $action = $dryRun ? 'проверить' : 'опубликовать';
    fwrite(STDERR, "Не удалось {$action} отложенные посты. {$detail}\n");
    exit(1);
}

if ($dryRun) {
    echo $now->format(DATE_ATOM)." Проверка пройдена. Готово к публикации — {$count}. Посты не изменены.\n";
} elseif (in_array('--verbose', $argv, true)) {
    echo "Опубликовано постов: {$count}\n";
}

function postCronSettings(string $root): array
{
    $cache = getenv('APP_CONFIG_CACHE') ?: $root.'/bootstrap/cache/config.php';
    if (is_file($cache)) {
        $config = require $cache;
        $database = $config['database'];

        return [$database['connections'][$database['default']], $config['app']['timezone']];
    }

    // Общий автозагрузчик сайта требует PHP 8.2. Здесь нужны только phpdotenv и его зависимости.
    $vendor = $root.'/vendor';
    require $vendor.'/composer/ClassLoader.php';
    $loader = new ClassLoader;
    $paths = require $vendor.'/composer/autoload_psr4.php';
    foreach (['Dotenv\\', 'PhpOption\\', 'GrahamCampbell\\ResultType\\', 'Symfony\\Polyfill\\Mbstring\\', 'Symfony\\Polyfill\\Ctype\\'] as $prefix) {
        $loader->addPsr4($prefix, $paths[$prefix]);
    }
    $loader->register();
    require $vendor.'/symfony/polyfill-mbstring/bootstrap.php';
    require $vendor.'/symfony/polyfill-ctype/bootstrap.php';

    $settings = Dotenv::createArrayBacked($root)->safeLoad();
    $env = static fn ($key, $default = '') => getenv($key) !== false ? getenv($key) : ($settings[$key] ?? $default);
    $db = [
        'driver' => $env('DB_CONNECTION'),
        'url' => $env('DB_URL'),
        'database' => $env('DB_DATABASE'),
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => $env('DB_PORT', '3306'),
        'unix_socket' => $env('DB_SOCKET'),
        'username' => $env('DB_USERNAME'),
        'password' => $env('DB_PASSWORD'),
        'charset' => $env('DB_CHARSET', 'utf8mb4'),
    ];
    if (extension_loaded('pdo_mysql') && $env('MYSQL_ATTR_SSL_CA') !== '') {
        $db['options'][PDO::MYSQL_ATTR_SSL_CA] = $env('MYSQL_ATTR_SSL_CA');
    }

    return [$db, $env('APP_TIMEZONE', 'UTC')];
}

function postCronConnection(array $db): PDO
{
    if (! empty($db['url']) || ! empty($db['prefix']) || empty($db['database'])) {
        throw new RuntimeException('Для скрипта нужен DB_DATABASE без DB_URL и префикса таблиц.');
    }
    if ($db['driver'] === 'sqlite' && is_file($db['database'])) {
        return new PDO('sqlite:'.$db['database']);
    }
    if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('Проверьте DB_CONNECTION и DB_DATABASE. Поддерживаются MySQL, MariaDB и файл SQLite.');
    }
    if (! extension_loaded('pdo_mysql')) {
        throw new RuntimeException('Для этой версии PHP CLI требуется расширение pdo_mysql.');
    }

    $server = ! empty($db['unix_socket']) ? "unix_socket={$db['unix_socket']}" : "host={$db['host']};port={$db['port']}";
    $dsn = "mysql:{$server};dbname={$db['database']};charset={$db['charset']}";

    return new PDO($dsn, $db['username'], $db['password'], $db['options'] ?? []);
}
