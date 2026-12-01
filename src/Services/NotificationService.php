<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\Config;

final class NotificationService
{
    public static function emit(PDO $pdo, int $recipient, ?int $actor, string $type, string $key,
        ?int $thread = null, ?int $reply = null, ?int $badge = null): void
    {
        if ($recipient === $actor) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, actor_id, type, event_key, thread_id, reply_id, badge_id)
             VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id'
        );
        $stmt->execute([$recipient, $actor, $type, $key, $thread, $reply, $badge]);
    }

    public static function mentions(PDO $pdo, int $actor, string $content, int $thread, ?int $reply = null, ?int $alreadyNotified = null): void
    {
        preg_match_all('/(?<![\w@.-])@([A-Za-z0-9_-]{3,50})(?![\w-])/', $content, $matches);
        $names = array_slice(array_values(array_unique(array_map('strtolower', $matches[1]))), 0, 20);
        if ($names === []) {
            return;
        }
        $params = implode(',', array_fill(0, count($names), '?'));
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username IN ($params) ORDER BY id");
        $stmt->execute($names);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if ((int) $id === $alreadyNotified) {
                continue;
            }
            $target = $reply === null ? "thread:$thread" : "reply:$reply";
            self::emit($pdo, (int) $id, $actor, 'mention', "mention:$target", $thread, $reply);
        }
    }

    public function __construct(private readonly PDO $pdo, private readonly Config $config)
    {
    }

    public function inbox(int $userId, bool $unread = false): array
    {
        $filter = $unread ? ' AND n.read_at IS NULL' : '';
        $stmt = $this->pdo->prepare(
            'SELECT n.*, u.username, u.display_name, u.avatar_path, t.title, r.content, r.deleted_at,
                    b.name AS badge_name
             FROM notifications n
             LEFT JOIN users u ON u.id = n.actor_id
             LEFT JOIN threads t ON t.id = n.thread_id
             LEFT JOIN replies r ON r.id = n.reply_id
             LEFT JOIN badges b ON b.id = n.badge_id
             WHERE n.user_id = ?' . $filter . ' ORDER BY n.id DESC LIMIT 100'
        );
        $stmt->execute([$userId]);
        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'type' => $row['type'],
                'actor' => $row['actor_id'] === null ? null : [
                    'id' => (int) $row['actor_id'],
                    'username' => $row['username'],
                    'display_name' => $row['display_name'],
                    'avatar_url' => MediaService::publicUrl($this->config, $row['avatar_path'], 'image'),
                ],
                'thread_id' => $row['thread_id'] === null ? null : (int) $row['thread_id'],
                'reply_id' => $row['reply_id'] === null ? null : (int) $row['reply_id'],
                'title' => $row['badge_name'] ?? $row['title'] ?? 'ThreadHub',
                'excerpt' => $row['deleted_at'] === null ? mb_substr((string) $row['content'], 0, 160) : '',
                'is_read' => $row['read_at'] !== null,
                'created_at' => $row['created_at'],
            ];
        }
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $count->execute([$userId]);
        return ['items' => $items, 'unread_count' => (int) $count->fetchColumn()];
    }

    public function markRead(int $userId, ?int $notificationId): void
    {
        $where = $notificationId === null ? '' : ' AND id = ?';
        $stmt = $this->pdo->prepare(
            'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL' . $where
        );
        $stmt->execute($notificationId === null ? [$userId] : [$userId, $notificationId]);
    }
}
