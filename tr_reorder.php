<?php

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(405, ['error' => 'Méthode non autorisée.']);
}
$user = current_user();
if (!$user) {
    json_response(401, ['error' => 'Connexion requise.']);
}
if (!csrf_is_valid()) {
    json_response(419, ['error' => 'La session a expiré.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['session'], $input['ids']) || !is_string($input['session']) || !is_array($input['ids'])) {
    json_response(400, ['error' => 'Requête invalide.']);
}

$ids = [];
$seen = [];
foreach ($input['ids'] as $value) {
    $id = positive_int($value);
    if (!$id || isset($seen[$id])) {
        json_response(422, ['error' => 'La liste des vidéos est invalide.']);
    }
    $seen[$id] = true;
    $ids[] = $id;
}

$playlist = find_playlist($input['session']);
if (!$playlist || !is_playlist_owner($playlist, $user)) {
    json_response(404, ['error' => 'Playlist introuvable.']);
}

$db = db();
$playlist_id = (int) $playlist['id'];
$db->beginTransaction();
try {
    if (!lock_playlist($playlist_id, (int) $user['id'])) {
        throw new InvalidArgumentException('Playlist introuvable.');
    }
    $existing_ids = array_map('intval', db_query('SELECT id FROM playlist WHERE fk_session = ?', [$playlist_id])->fetchAll(PDO::FETCH_COLUMN));

    $sorted_ids = $ids;
    $sorted_existing = $existing_ids;
    sort($sorted_ids);
    sort($sorted_existing);
    if ($sorted_ids !== $sorted_existing) {
        throw new InvalidArgumentException('La liste ne correspond pas au contenu de la playlist.');
    }

    $stmt = $db->prepare('UPDATE playlist SET `position` = ? WHERE id = ? AND fk_session = ?');
    foreach ($ids as $index => $id) {
        $stmt->execute([$index + 1, $id, $playlist_id]);
    }
    $db->commit();
} catch (InvalidArgumentException $exception) {
    $db->rollBack();
    json_response(422, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    $db->rollBack();
    error_log($exception->getMessage());
    json_response(500, ['error' => 'L’ordre n’a pas pu être enregistré.']);
}

json_response(200, ['ok' => true]);
