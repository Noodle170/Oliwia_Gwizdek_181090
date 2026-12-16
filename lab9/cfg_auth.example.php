<?php
$auth_db_host = '127.0.0.1';
$auth_db_port = '3306';
$auth_db_name = 'moja_strona_kopia';
$auth_db_user = 'auth_user';
$auth_db_pass = 'ZMIEN_HASLO';

$auth_dsn = "mysql:host={$auth_db_host};port={$auth_db_port};dbname={$auth_db_name};charset=utf8mb4";
$auth_options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];
$pdo_auth = new PDO($auth_dsn, $auth_db_user, $auth_db_pass, $auth_options);