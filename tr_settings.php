<?php

require_once __DIR__ . '/bootstrap.php';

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
        $ip = client_ip_key($_SERVER['REMOTE_ADDR']);
        // Même limite qu’à la connexion : une session volée ne permet pas de deviner le mot de passe.
        if (!register_login_attempt($user['email'], $ip)) {
            throw new AccountError('Trop de tentatives. Réessaie dans ' . (LOGIN_WINDOW / 60) . ' minutes.');
        }
        $hash = db_query('SELECT password_hash FROM users WHERE id = ?', [$user['id']])->fetchColumn();
        if (!password_verify($field('current_password'), $hash)) {
            throw new AccountError('Le mot de passe actuel est incorrect.');
        }
        clear_login_attempts($user['email'], $ip);
        if ($field('password') !== $field('password_confirmation')) {
            throw new AccountError('Les mots de passe ne correspondent pas.');
        }
        $remembered = remembered_user_id() === (int) $user['id'];
        set_user_password($user, $field('password'));
        session_regenerate_id(true);
        if ($remembered) {
            // Les autres appareils sont oubliés, pas celui-ci.
            remember_device((int) $user['id']);
        }
        $message = 'Mot de passe changé.';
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
