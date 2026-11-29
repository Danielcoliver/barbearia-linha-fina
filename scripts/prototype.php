<?php
declare(strict_types=1);

require __DIR__ . '/../app/agenda.php';
require __DIR__ . '/../app/views.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$output = $root . '/prototipo';
if (!is_dir($output . '/assets')) {
    mkdir($output . '/assets', 0777, true);
}

$db = database(':memory:');
$db->exec(file_get_contents($root . '/database/schema.sql'));
$services = catalog($db);
$now = new DateTimeImmutable('2026-12-01 08:00');
$booking = [
    'id' => 1,
    'customer' => 'Alex Demo',
    'phone' => '(61) 90000-0000',
    'starts_at' => '2026-12-02 10:30',
    'services' => 'Corte, Barba',
    'minutes' => 60,
    'price_cents' => 7500,
    'status' => 'booked',
];
$bookings = [$booking, array_replace($booking, [
    'id' => 2,
    'customer' => 'Marina Demo',
    'phone' => '(61) 90000-0001',
    'starts_at' => '2026-12-01 15:00',
    'services' => 'Acabamento',
    'minutes' => 30,
    'price_cents' => 2000,
    'status' => 'cancelled',
])];
$error = $csrf = '';
$agendaFilters = agendaFilters([]);
$prototype = true;
foreach (['home', 'booking', 'confirmation', 'login', 'agenda', 'edit'] as $page) {
    $receptionArea = in_array($page, ['login', 'agenda', 'edit'], true);
    ob_start();
    require $root . '/app/pages.php';
    file_put_contents($output . '/' . pageUrl($page, true), ob_get_clean());
}
foreach (['style.css', 'app.js'] as $asset) {
    copy($root . '/public/assets/' . $asset, $output . '/assets/' . $asset);
}
$photoOutput = $output . '/assets/photos';
if (!is_dir($photoOutput)) {
    mkdir($photoOutput, 0777, true);
}
foreach (['barbearia', 'corte', 'barba', 'acabamento'] as $photo) {
    if (!copy("$root/public/assets/photos/$photo.webp", "$photoOutput/$photo.webp")) {
        exit(1);
    }
}
echo "Protótipo atualizado em prototipo/index.html.\n";
