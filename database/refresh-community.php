<?php

declare(strict_types=1);

use ThreadHub\Config;
use ThreadHub\Database;
use ThreadHub\Http\ForumAssets;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

$options = getopt('', ['db:', 'previous:', 'dataset:', 'apply']);
$name = $options['db'] ?? '';
if (!is_string($name) || !preg_match('/^threadhub_(?:v2(?:_test(?:_[a-z0-9]+)?)?|community_verify(?:_[a-z0-9]+)?)$/D', $name)
    || !is_string($options['previous'] ?? null) || !is_string($options['dataset'] ?? null)) {
    fwrite(STDERR, "Usage: php database/refresh-community.php --db=<local database> --previous=<imported JSON> --dataset=<updated JSON> [--apply]\n");
    exit(2);
}

function readCommunityDataset(string $path): array
{
    if (!is_file($path) || ($json = file_get_contents($path)) === false) {
        throw new RuntimeException('A dataset file is missing or unreadable.');
    }
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (($data['schema_version'] ?? null) !== '2.0.0') {
        throw new RuntimeException('The dataset must use schema version 2.0.0.');
    }
    foreach (['users', 'threads', 'replies', 'reputation_events', 'user_badges'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            throw new RuntimeException("Missing dataset records for {$key}.");
        }
    }
    return [hash('sha256', $json), $data];
}

function fixtureRowsById(array $rows): array
{
    $byId = array_column($rows, null, 'id');
    if (count($rows) !== count($byId)) {
        throw new RuntimeException('Dataset contains duplicate or missing row IDs.');
    }
    ksort($byId, SORT_NUMERIC);
    return $byId;
}

function fixtureMedia(?string $path): ?string
{
    if ($path === null) {
        return null;
    }
    $asset = preg_replace('~^frontend/prototype/~', '', $path);
    if (!ForumAssets::packagedMedia($asset)) {
        throw new RuntimeException('Dataset references an unavailable bundled asset.');
    }
    return 'bundled:' . $asset;
}

function fixturePostFields(array $row, array $fields): array
{
    $values = array_intersect_key($row, array_flip($fields));
    if (count($values) !== count($fields)) {
        throw new RuntimeException('A fixture is missing editable fields.');
    }
    $values['media_path'] = fixtureMedia($values['media_path']);
    return $values;
}

function sameFixtureFields(array $current, array $expected, array $fields): bool
{
    foreach ($fields as $field) {
        $actual = $current[$field] ?? null;
        $wanted = $expected[$field] ?? null;
        if ((string) (is_bool($actual) ? (int) $actual : $actual)
            !== (string) (is_bool($wanted) ? (int) $wanted : $wanted)) {
            return false;
        }
    }
    return true;
}

function refreshFixturePosts(PDO $pdo, string $table, array $previous, array $updated, array $identity, array $editable): int
{
    $select = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? FOR UPDATE");
    $assignments = implode(', ', array_map(static fn (string $field): string => "{$field} = :{$field}", $editable));
    $update = $pdo->prepare("UPDATE {$table} SET {$assignments} WHERE id = :id");
    $changed = 0;

    foreach ($previous as $id => $before) {
        $after = $updated[$id] ?? [];
        if ($after === [] || !sameFixtureFields($after, $before, $identity)) {
            throw new RuntimeException("The dataset removed or moved {$table} fixture {$id}.");
        }
        $select->execute([$id]);
        $current = $select->fetch();
        if ($current === false || !sameFixtureFields($current, $before, $identity)) {
            throw new RuntimeException("Could not verify the identity of {$table} fixture {$id}.");
        }

        $oldValues = fixturePostFields($before, $editable);
        $newValues = fixturePostFields($after, $editable);
        $changes = array_filter(
            $newValues,
            static fn (string $field): bool => !sameFixtureFields($newValues, $oldValues, [$field]),
            ARRAY_FILTER_USE_KEY
        );
        if ($changes === []) {
            continue;
        }
        foreach ($editable as $field) {
            if (!array_key_exists($field, $changes)) {
                $newValues[$field] = $current[$field];
            } elseif (!sameFixtureFields($current, $oldValues, [$field]) && !sameFixtureFields($current, $newValues, [$field])) {
                throw new RuntimeException("The current {$table} fixture {$id} has a local edit to {$field}.");
            }
        }
        $update->execute($newValues + ['id' => $id]);
        $changed += $update->rowCount();
    }
    return $changed;
}

try {
    $step = 'reading the fixture datasets';
    [$previousHash, $before] = readCommunityDataset($options['previous']);
    [$updatedHash, $after] = readCommunityDataset($options['dataset']);
    $config = new Config(['db' => ['database' => $name]]);
    if ($config->isProduction() || !in_array($config->get('db.host'), ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Community refresh requires a local development or isolated verification database.');
    }

    $step = 'checking the import receipts';
    $pdo = (new Database($config))->pdo();
    $pdo->beginTransaction();
    $receipt = $pdo->prepare('SELECT source_hash FROM community_imports WHERE source_hash = ? FOR UPDATE');
    $receipt->execute([$previousHash]);
    if ($receipt->fetchColumn() === false) {
        throw new RuntimeException('The database has no receipt for the supplied previous dataset.');
    }
    $receipt->execute([$updatedHash]);
    if ($receipt->fetchColumn() !== false) {
        $pdo->rollBack();
        echo "[OK] The supplied dataset is already recorded in '{$name}'.\n";
        exit(0);
    }

    $oldThreads = fixtureRowsById($before['threads']);
    $threads = fixtureRowsById($after['threads']);
    $oldReplies = fixtureRowsById($before['replies']);
    $replies = fixtureRowsById($after['replies']);
    $oldUsers = fixtureRowsById($before['users']);
    $users = fixtureRowsById($after['users']);
    if (array_keys($oldThreads) !== array_keys($threads) || array_keys($oldUsers) !== array_keys($users)) {
        throw new RuntimeException('This refresh requires the existing set of discussion and author IDs.');
    }

    $step = 'updating verified discussions';
    $changedThreads = refreshFixturePosts(
        $pdo, 'threads', $oldThreads, $threads, ['user_id', 'category_id', 'created_at'],
        ['title', 'content', 'media_path', 'media_kind', 'is_solved']
    );
    $step = 'updating verified replies';
    $changedReplies = refreshFixturePosts(
        $pdo, 'replies', $oldReplies, $replies, ['thread_id', 'user_id', 'parent_id', 'created_at', 'deleted_at'],
        ['content', 'media_path', 'media_kind']
    );

    $step = 'verifying fixture authors and updating reputation totals';
    $author = $pdo->prepare("SELECT username, email FROM users WHERE id = ? AND password_hash = '!imported' FOR UPDATE");
    $setXp = $pdo->prepare('UPDATE users SET reputation_xp = GREATEST(0, CAST(reputation_xp AS SIGNED) + ?) WHERE id = ?');
    foreach ($users as $id => $user) {
        $author->execute([$id]);
        $current = $author->fetch();
        if ($current === false || !str_ends_with($user['email'], '@example.test')
            || !sameFixtureFields($current, $user, ['username', 'email'])) {
            throw new RuntimeException("Could not verify disabled fixture account {$id}.");
        }
        $setXp->execute([(int) $user['reputation_xp'] - (int) $oldUsers[$id]['reputation_xp'], $id]);
    }

    $step = 'inserting new fixture replies';
    $insertReply = $pdo->prepare(
        'INSERT INTO replies (id, thread_id, user_id, parent_id, content, media_path, media_kind, created_at, updated_at)
         VALUES (:id, :thread_id, :user_id, :parent_id, :content, :media_path, :media_kind, :created_at, :updated_at)'
    );
    $newReplies = array_diff_key($replies, $oldReplies);
    $touchedThreads = [];
    foreach ($newReplies as $id => $reply) {
        $threadId = $reply['thread_id'];
        $parent = $replies[$reply['parent_id']] ?? null;
        if ($reply['deleted_at'] !== null || !isset($threads[$threadId], $users[$reply['user_id']])
            || ($reply['parent_id'] !== null && ($parent === null || $parent['thread_id'] !== $threadId || $parent['id'] >= $id))) {
            throw new RuntimeException("Invalid new fixture reply {$id}.");
        }
        $fields = array_flip(['id', 'thread_id', 'user_id', 'parent_id', 'content', 'media_path', 'media_kind', 'created_at', 'updated_at']);
        $reply['media_path'] = fixtureMedia($reply['media_path']);
        $insertReply->execute(array_intersect_key($reply, $fields));
        $touchedThreads[$threadId] = true;
    }
    $step = 'recounting the affected reply trees';
    $replyCount = $pdo->prepare(
        'UPDATE threads SET reply_count = (SELECT COUNT(*) FROM replies WHERE thread_id = ? AND deleted_at IS NULL) WHERE id = ?'
    );
    foreach (array_keys($touchedThreads) as $threadId) {
        $replyCount->execute([$threadId, $threadId]);
    }

    $step = 'inserting fixture reputation events';
    $eventKey = static fn (array $event): string => implode(':', [$event['event_type'], $event['source_type'], $event['source_id']]);
    $previousEventKeys = array_flip(array_map($eventKey, $before['reputation_events']));
    $insertEvent = $pdo->prepare(
        'INSERT INTO reputation_events (user_id, event_type, source_type, source_id, context_thread_id, delta_xp, created_at)
         VALUES (:user_id, :event_type, :source_type, :source_id, :context_thread_id, :delta_xp, :created_at)'
    );
    foreach ($after['reputation_events'] as $event) {
        $source = match ($event['source_type']) {
            'thread' => $threads[$event['source_id']] ?? null,
            'reply' => $replies[$event['source_id']] ?? null,
            default => null,
        };
        if ($source === null || $source['user_id'] !== $event['user_id'] || !isset($users[$event['user_id']])) {
            throw new RuntimeException('A reputation event does not belong to its stated fixture author.');
        }
        if (!isset($previousEventKeys[$eventKey($event)])) {
            $insertEvent->execute($event);
        }
    }

    $step = 'inserting fixture badges';
    $badges = $pdo->query('SELECT slug, id FROM badges')->fetchAll(PDO::FETCH_KEY_PAIR);
    $insertBadge = $pdo->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id, awarded_at) VALUES (?, ?, ?)');
    foreach ($after['user_badges'] as $badge) {
        if (!isset($users[$badge['user_id']], $badges[$badge['badge_slug']])) {
            throw new RuntimeException('A badge does not belong to a valid fixture and badge definition.');
        }
        $insertBadge->execute([$badge['user_id'], $badges[$badge['badge_slug']], $badge['awarded_at']]);
    }

    if (isset($options['apply'])) {
        $pdo->prepare('INSERT INTO community_imports (source_hash) VALUES (?)')->execute([$updatedHash]);
        $pdo->commit();
        $result = 'Refreshed';
    } else {
        $pdo->rollBack();
        $result = 'Validated and rolled back';
    }
    echo "[OK] {$result} '{$name}' ({$changedThreads} discussions changed, {$changedReplies} replies changed, "
        . count($newReplies) . " replies added).\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($error instanceof PDOException) {
        $driverCode = $error->errorInfo[1] ?? 'unknown';
        fwrite(STDERR, "[ABORT] Database operation failed while {$step} (SQLSTATE {$error->getCode()}, database code {$driverCode}).\n");
    } else {
        fwrite(STDERR, "[ABORT] {$error->getMessage()}\n");
    }
    exit(1);
}
