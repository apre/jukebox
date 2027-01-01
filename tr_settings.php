<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/audio_files.php';

require_post();
$user = require_user();
verify_csrf();

// La console web (assets/terminal.js) attend du JSON, le formulaire une redirection.
$wants_json = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;
$field = function ($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
};

try {
    if ($field('action') === 'password') {
        confirm_password($user, $field('current_password'));
        if ($field('password') !== $field('password_confirmation')) {
            throw new AccountError('Les mots de passe ne correspondent pas.');
        }
        $remembered = remembered_user_id() === (int) $user['id'];
        $had_audio_key = audio_password_key($user['id']) !== null;
        set_user_password($user, $field('password'));
        // Rechiffrée par le navigateur (assets/password.js). Sinon, il faudra refaire « jb pair ».
        $kept_audio_key = $had_audio_key && $field('audio_key') !== '' && save_audio_password_key($user['id'], $field('audio_key'));
        session_regenerate_id(true);
        if ($remembered) {
            // Les autres appareils sont oubliés, pas celui-ci.
            remember_device((int) $user['id']);
        }
        $message = 'Mot de passe changé.' . ($had_audio_key && !$kept_audio_key ? ' Il n’ouvre plus tes fichiers audio : refais « jb pair » pour le réactiver.' : '');
    } elseif ($field('action') === 'forget_audio_key') {
        save_audio_password_key($user['id'], null);
        $message = 'Ton mot de passe n’ouvre plus tes fichiers audio. Les navigateurs déjà autorisés le restent.';
    } else {
        // Seuls les réglages envoyés changent.
        save_user_settings($user['id'], array_intersect_key($_POST, user_setting_choices()));
        $message = 'Réglages enregistrés.';
    }
} catch (AccountError $exception) {
    if ($wants_json) {
        json_response(422, ['ok' => false, 'error' => $exception->getMessage()]);
    }
    set_flash('error', $exception->getMessage());
    redirect('settings.php');
}

if ($wants_json) {
    json_response(200, ['ok' => true]);
}
set_flash('success', $message);
redirect('settings.php');
