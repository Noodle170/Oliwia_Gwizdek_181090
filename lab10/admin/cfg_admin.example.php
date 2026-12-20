<?php
$admin_login = '';
$admin_pass_hash = '';

$db_host = '127.0.0.1';
$db_port = '3306';
$db_name = 'moja_strona';
$db_user = '';
$db_pass = '';

$dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdo_admin = new PDO($dsn, $db_user, $db_pass, $options);