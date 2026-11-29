<?php
declare(strict_types=1);

require __DIR__ . '/../app/agenda.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Ative a extensão pdo_sqlite no PHP.\n");
    exit(1);
}

$storage = __DIR__ . '/../storage';
$file = $storage . '/agenda.sqlite';
$reset = ($argv[1] ?? '') === '--reset-password';
if ($argc > ($reset ? 2 : 1)) {
    fwrite(STDERR, "Uso: php scripts/init.php [--reset-password]\n");
    exit(1);
}
if (is_file($file)) {
    $db = database($file);
    if (!$reset && query($db, "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'receptionist'")->fetchColumn()
        && query($db, 'SELECT 1 FROM receptionist WHERE id = 1')->fetchColumn()) {
        echo "Banco já inicializado. A senha e a agenda existentes foram preservadas.\n";
        exit(0);
    }
}

$password = bin2hex(random_bytes(10));
if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
    fwrite(STDERR, "Não foi possível criar a pasta storage.\n");
    exit(1);
}
$db ??= database($file);
$created = writeTransaction($db, function () use ($db, $password, $reset) {
    $db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    if ($reset) {
        query($db, 'INSERT INTO receptionist (id, password_hash) VALUES (1, ?)
            ON CONFLICT(id) DO UPDATE SET password_hash = excluded.password_hash, failed_attempts = 0, window_start = 0',
            [password_hash($password, PASSWORD_DEFAULT)]);
        return true;
    }
    return query($db, 'INSERT OR IGNORE INTO receptionist (id, password_hash) VALUES (1, ?)',
        [password_hash($password, PASSWORD_DEFAULT)])->rowCount() === 1;
});
echo $created
    ? "Guarde esta senha local da recepção: $password\n"
    : "Banco já inicializado por outro processo. A senha existente foi preservada.\n";
