<?php

namespace App\Services\App\Post;

use DateTimeInterface;
use PDO;
use RuntimeException;

// Этот класс вызывается и из cron на PHP 8.1 без загрузки Laravel.
final class ScheduledPostPublisher
{
    public static function run(PDO $db, DateTimeInterface $now, bool $dryRun): int
    {
        $statuses = $db->query("SELECT alias, id FROM post_statuses WHERE alias IN ('scheduled', 'published')")
            ->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        if (count($statuses['scheduled'] ?? []) !== 1 || count($statuses['published'] ?? []) !== 1) {
            throw new RuntimeException('Проверьте статусы scheduled и published в post_statuses.');
        }

        $time = $now->format('Y-m-d H:i:s');
        $where = 'WHERE status_id = ? AND scheduled_at <= ?';
        $due = [$statuses['scheduled'][0], $time];

        if ($dryRun) {
            $query = $db->prepare("SELECT COUNT(*) FROM posts {$where}");
            $query->execute($due);

            return (int) $query->fetchColumn();
        }

        // Проверяем статус и срок прямо в UPDATE на случай отмены или параллельного запуска.
        $query = $db->prepare("UPDATE posts SET status_id = ?, scheduled_at = NULL, published_at = ?, updated_at = ? {$where}");
        $query->execute([$statuses['published'][0], $time, $time, ...$due]);

        return $query->rowCount();
    }
}
