<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/audio_files.php';
require_once __DIR__ . '/administration.php';

require_post();
$admin = require_admin();
verify_csrf();

$field = function ($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
};
$action = $field('action');
$on_playlist = strpos($action, 'playlist_') === 0;
$query = array_filter(['q' => $field('q'), 'filter' => $field('filter'), 'user' => $field('user'), 'playlist' => $field('playlist'), 'page' => $field('page')], 'strlen');
$back = ($on_playlist ? 'admin_playlists.php' : 'admin.php') . ($query ? '?' . http_build_query($query) : '');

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

    if ($action === 'logins_clear') {
        $target = $field('target');
        clear_logins($target === '' ? null : $target);
        set_flash('success', $target === '' ? 'Tous les blocages de connexion sont levés.' : 'Échecs de connexion effacés pour ' . $target . '.');
        redirect($back);
    }
    if ($on_playlist) {
        $playlists = fetch_playlists('s.id = ?', [(int) positive_int($field('id'))]);
        if (!$playlists) {
            throw new AccountError('Cette playlist n’existe plus.');
        }
        $playlist = $playlists[0];
        $name = '« ' . $playlist['name'] . ' »';
        switch ($action) {
            case 'playlist_public':
            case 'playlist_private':
                $public = $action === 'playlist_public';
                set_playlist_public($playlist['id'], $public);
                $message = $name . ' est ' . ($public ? 'publique.' : 'privée.');
                break;
            case 'playlist_transfer':
                $owners = fetch_users('u.email = ?', [strtolower($field('email'))]);
                if (!$owners) {
                    throw new AccountError('Aucun compte n’a cette adresse : la playlist n’a pas changé de propriétaire.');
                }
                transfer_playlist($playlist['id'], $owners[0]['id']);
                $message = $name . ' appartient à ' . $owners[0]['email'] . '.';
                break;
            case 'playlist_delete':
                delete_playlist($playlist['id']);
                $message = $name . ' est supprimée.';
                // Sa page de détail n’existe plus.
                $back = 'admin_playlists.php';
                if (!isset($query['playlist']) && $query) {
                    $back .= '?' . http_build_query($query);
                }
                break;
            default:
                throw new AccountError('Action inconnue.');
        }
        set_flash('success', $message);
        redirect($back);
    }

    $users = fetch_users('u.id = ?', [(int) positive_int($field('id'))]);
    if (!$users) {
        throw new AccountError('Ce compte n’existe plus.');
    }
    $user = $users[0];
    // Garantit aussi qu’il reste toujours un administrateur : celui qui agit. Le droit audio n’y change rien.
    if ($user['id'] === (int) $admin['id'] && !in_array($action, ['audio_allow', 'audio_deny'], true)) {
        throw new AccountError('Tu ne peux pas modifier ton propre compte ici.');
    }

    switch ($action) {
        case 'password':
            $password = generate_password();
            set_user_password($user, $password);
            $message = 'Nouveau mot de passe de ' . $user['email'] . ', affiché une seule fois : ' . $password;
            break;
        case 'password_email':
            if (mail_sender() === '') {
                throw new AccountError('L’envoi d’e-mails n’est pas configuré : définis MAIL_FROM. Le mot de passe n’a pas changé.');
            }
            $password = generate_password();
            set_user_password($user, $password);
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
            if (!send_password_email($user, $password, ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $folder . '/login.php')) {
                // L’ancien mot de passe ne marche plus : l’administration doit pouvoir transmettre le nouveau.
                throw new AccountError('L’e-mail à ' . $user['email'] . ' n’est pas parti. Transmets-lui son nouveau mot de passe, affiché une seule fois : ' . $password);
            }
            $message = 'Nouveau mot de passe envoyé à ' . $user['email'] . '.';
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
        case 'audio_allow':
            set_user_offline_audio($user['id'], true);
            $message = $user['email'] . ' peut envoyer ses fichiers audio.'
                . (is_audio_enabled() ? '' : ' Il reste à ouvrir la fonction sur le site : OFFLINE_AUDIO dans config.php.');
            break;
        case 'audio_deny':
            set_user_offline_audio($user['id'], false);
            $message = $user['email'] . ' ne peut plus envoyer de fichiers audio. Ceux déjà envoyés sont conservés.';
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
