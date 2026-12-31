<?php

ini_set('display_errors', '0');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = getenv('DB_HOST') ?: 'localhost';
$port = (int) (getenv('DB_PORT') ?: 3306);
$user = getenv('DB_USER');
$pass = getenv('DB_PASS');
$name = getenv('DB_NAME') ?: 'jukebox';

if (!is_string($user) || $user === '') {
    throw new RuntimeException('La variable DB_USER doit être définie.');
}

$con = mysqli_init();
mysqli_real_connect($con, $host, $user, is_string($pass) ? $pass : '', $name, $port);
mysqli_set_charset($con, 'utf8mb4');
