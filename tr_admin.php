<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$admin = require_admin();
verify_csrf();

$field = function ($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
};
$query = array_filter(['q' => $field('q'), 'filter' => $field('filter'), 'page' => $field('page')], 'strlen');
$back = 'admin.php' . ($query ? '?' . http_build_query($query) : '');
$action = $field('action');

try {
    if ($action === 'create') {
        $password = generate_password();
        create_user($field('email'), $field('display_name'), $password, $field('role'));
        set_flash('success', 'Compte créé : ' . strtolower($field('email')) . '. Mot de passe, affiché une seule fois : ' . $password);
        redirect('admin.php');
    }
    if ($action === 'registration') {
        $open = $field('open') === '1';
        set_registration_open($open);
        set_flash('success', $open ? 'Les inscriptions sont ouvertes.' : 'Les inscriptions sont fermées.');
        redirect($back);
    }

    $users = fetch_users('u.id = ?', [(int) positive_int($field('id'))]);
    if (!$users) {
        throw new AccountError('Ce compte n’existe plus.');
    }
    $user = $users[0];
    // Garantit aussi qu’il reste toujours un administrateur : celui qui agit.
    if ($user['id'] === (int) $admin['id']) {
        throw new AccountError('Tu ne peux pas modifier ton propre compte ici.');
    }

    switch ($action) {
        case 'password':
            $password = generate_password();
            set_user_password($user, $password);
            $message = 'Nouveau mot de passe de ' . $user['email'] . ', affiché une seule fois : ' . $password;
            break;
        case 'disable':
            set_user_disabled($user['id'], true);
            $message = $user['email'] . ' est désactivé et déconnecté.';
            break;
        case 'enable':
            set_user_disabled($user['id'], false);
            $message = $user['email'] . ' est réactivé.';
            break;
        case 'promote':
            set_user_role($user['id'], 'admin');
            $message = $user['email'] . ' administre maintenant le site.';
            break;
        case 'demote':
            set_user_role($user['id'], 'user');
            $message = $user['email'] . ' n’a plus les droits d’administration.';
            break;
        case 'delete':
            if (strtolower($field('confirm_email')) !== strtolower($user['email'])) {
                throw new AccountError('L’adresse retapée ne correspond pas : rien n’a été supprimé.');
            }
            delete_user($user);
            $message = $user['email'] . ' est supprimé.';
            break;
        default:
            throw new AccountError('Action inconnue.');
    }
    set_flash('success', $message);
} catch (AccountError $exception) {
    set_flash('error', $exception->getMessage());
}
redirect($back);
