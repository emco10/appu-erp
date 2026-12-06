<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../global/connection.php';
if (!isset($pdo) || !str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) exit(1);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== DB) exit(1);
echo 'QA_DATABASE_READY';
