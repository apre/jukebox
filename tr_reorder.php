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

$mysqli = db();
$playlist_id = (int) $playlist['id'];
try {
    $mysqli->begin_transaction();
    $stmt = $mysqli->prepare('SELECT id FROM playlist WHERE fk_session = ? ORDER BY `position` ASC, id ASC FOR UPDATE');
    $stmt->bind_param('i', $playlist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $existing_ids = [];
    while ($row = $result->fetch_assoc()) {
        $existing_ids[] = (int) $row['id'];
    }

    $sorted_ids = $ids;
    $sorted_existing = $existing_ids;
    sort($sorted_ids);
    sort($sorted_existing);
    if ($sorted_ids !== $sorted_existing) {
        throw new InvalidArgumentException('La liste ne correspond pas au contenu de la playlist.');
    }

    $stmt = $mysqli->prepare('UPDATE playlist SET `position` = ? WHERE id = ? AND fk_session = ?');
    foreach ($ids as $index => $id) {
        $position = $index + 1;
        $stmt->bind_param('iii', $position, $id, $playlist_id);
        $stmt->execute();
    }
    $mysqli->commit();
} catch (InvalidArgumentException $exception) {
    $mysqli->rollback();
    json_response(422, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    $mysqli->rollback();
    error_log($exception->getMessage());
    json_response(500, ['error' => 'L’ordre n’a pas pu être enregistré.']);
}

json_response(200, ['ok' => true]);
