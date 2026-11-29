<?php
declare(strict_types=1);

require __DIR__ . '/../app/agenda.php';
require __DIR__ . '/../app/views.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

$receptionArea = $receptionArea ?? false;
$page = field($_GET, 'page') ?: ($receptionArea ? 'login' : 'home');
$method = $_SERVER['REQUEST_METHOD'];
$data = __DIR__ . '/../storage/agenda.sqlite';
$now = new DateTimeImmutable();
$error = '';
$csrf = '';
$services = $bookings = [];
$booking = null;
$agendaFilters = agendaFilters($_GET);
$step = '';
$invalidField = '';

try {
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new Rule('Método indisponível.', 405);
    }
    if (!$receptionArea && $page === 'login' && $method === 'GET') {
        redirect('login');
    }
    $allowed = $receptionArea ? ['login', 'agenda', 'edit', 'logout', 'times'] : ['home', 'booking', 'confirmation', 'times'];
    if (!in_array($page, $allowed, true)) {
        throw new Rule('Página não encontrada.', 404);
    }
    if (!is_file($data)) {
        throw new Rule('A agenda ainda não foi inicializada. Execute o passo de instalação do README.', 503);
    }
    session_start([
        'use_strict_mode' => 1,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    $csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $sessionKey = $_SESSION['booking_key'] ??= bin2hex(random_bytes(32));
    $db = database($data);
    $admin = $receptionArea && ($_SESSION['reception_until'] ?? 0) > time();
    if ($admin) {
        $currentHash = query($db, 'SELECT password_hash FROM receptionist WHERE id = 1')->fetchColumn();
        $admin = is_string($currentHash)
            && hash_equals(hash('sha256', $currentHash), $_SESSION['reception_credential'] ?? '');
    }
    if ($receptionArea && !$admin) {
        unset($_SESSION['reception_until'], $_SESSION['reception_credential']);
    }

    if ($page === 'times' && $method === 'GET') {
        $id = filter_var(field($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($receptionArea) {
            if (!$admin) {
                throw new Rule('Entre na recepção para continuar.', 403);
            }
            if (!$id) {
                throw new Rule('Agendamento inválido.', 422);
            }
            $minutes = (int) activeBooking($db, $id, $now)['minutes'];
        } else {
            if (array_key_exists('id', $_GET)) {
                throw new Rule('Esta consulta pertence à recepção.', 403);
            }
            $minutes = array_sum(array_column(selectedServices(catalog($db), $_GET['services'] ?? null), 'minutes'));
            if (field($_GET, 'next') === '1') {
                sendJson(nextAvailable($db, field($_GET, 'date'), $minutes, $now));
                exit;
            }
        }
        sendJson(['times' => freeTimes($db, field($_GET, 'date'), $minutes, $now, $id ?: 0)]);
        exit;
    }

    if (in_array($page, ['agenda', 'edit', 'logout'], true)) {
        if (!$admin) {
            if ($method === 'POST') {
                throw new Rule('Sessão da recepção encerrada. Entre novamente.', 403);
            }
            redirect('login');
        }
        $_SESSION['reception_until'] = time() + 1800;
    }
    if ($method === 'POST' && !in_array($page, ['booking', 'login', 'edit', 'logout'], true)) {
        header('Allow: GET');
        throw new Rule('Método indisponível.', 405);
    }

    switch ($page) {
        case 'home':
            $services = catalog($db);
            break;
        case 'booking':
            $services = catalog($db);
            if ($method === 'POST') {
                requireCsrf($csrf);
                $token = field($_POST, 'request');
                if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
                    throw new Rule('O formulário foi renovado. Confira os dados antes de confirmar.', 422, 'review');
                }
                $id = createBooking($db, hash_hmac('sha256', $token, $sessionKey), field($_POST, 'name'),
                    field($_POST, 'phone'), selectedServices($services, $_POST['services'] ?? null),
                    field($_POST, 'date'), field($_POST, 'time'), $now);
                if (isset($_SESSION['last_booking'])) {
                    $_SESSION['booking_receipts'][$_SESSION['last_booking']] = true;
                }
                $_SESSION['booking_receipts'][$id] = true;
                $_SESSION['last_booking'] = $id;
                redirect('confirmation', $id);
            }
            break;
        case 'confirmation':
            $last = (int) ($_SESSION['last_booking'] ?? 0);
            if (!array_key_exists('id', $_GET)) {
                if ($last > 0) {
                    redirect('confirmation', $last);
                }
                redirect('booking');
            }
            $id = filter_var(field($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id && ($id === $last || isset($_SESSION['booking_receipts'][$id]))) {
                $booking = query($db, 'SELECT * FROM bookings WHERE id = ?', [$id])->fetch();
            }
            if (!$booking) {
                throw new Rule('Comprovante indisponível nesta sessão.', 404);
            }
            break;
        case 'login':
            if ($admin && $method === 'GET') {
                redirect('agenda');
            }
            if ($method === 'POST') {
                requireCsrf($csrf);
                $result = login($db, field($_POST, 'password'), time());
                if ($result === 'locked' || $result === 'invalid') {
                    throw $result === 'locked'
                        ? new Rule('Muitas tentativas. Aguarde até 5 minutos e tente novamente.', 429)
                        : new Rule('Senha incorreta.', 422);
                }
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['reception_until'] = time() + 1800;
                $_SESSION['reception_credential'] = $result;
                redirect('agenda');
            }
            break;
        case 'agenda':
            $bookings = agendaBookings($db, $agendaFilters, $now);
            break;
        case 'edit':
            $id = filter_var(field($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new Rule('Agendamento inválido.', 422);
            }
            $booking = activeBooking($db, $id, $now);
            if ($method === 'POST') {
                requireCsrf($csrf);
                $action = field($_POST, 'action');
                if (!in_array($action, ['cancel', 'reschedule'], true)) {
                    throw new Rule('Operação inválida.', 422);
                }
                changeBooking($db, $id, field($_POST, 'expected'), $action, field($_POST, 'date'), field($_POST, 'time'), $now);
                $_SESSION['notice'] = $action === 'cancel' ? 'Agendamento cancelado e horário liberado.' : 'Agendamento remarcado.';
                redirect('agenda', 0, $agendaFilters);
            }
            break;
        case 'logout':
            if ($method !== 'POST') {
                header('Allow: POST');
                throw new Rule('Método indisponível.', 405);
            }
            requireCsrf($csrf);
            unset($_SESSION['reception_until'], $_SESSION['reception_credential']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            redirect('login');
        default:
            throw new Rule('Página não encontrada.', 404);
    }
} catch (Rule $exception) {
    $error = $exception->getMessage();
    $step = $exception->step ?: 'review';
    $invalidField = $exception->field;
    http_response_code($exception->getCode());
    if ($page === 'times') {
        sendJson(['error' => $error]);
        exit;
    }
    if ($exception->getCode() === 403 || !$csrf || !in_array($page, ['booking', 'login', 'edit'], true)
        || ($page === 'edit' && !$booking)) {
        $page = 'error';
    }
} catch (Throwable $exception) {
    $locked = $exception instanceof PDOException && ($exception->errorInfo[1] ?? null) === 5;
    http_response_code($locked ? 503 : 500);
    error_log('Linha Fina: ' . $exception::class . ' (' . $exception->getCode() . ')');
    $error = $locked ? 'A agenda está ocupada. Tente novamente em instantes.' : 'A agenda está indisponível. Tente novamente em instantes.';
    if ($page === 'times') {
        sendJson(['error' => $error]);
        exit;
    }
    if (!$locked || !$csrf || !in_array($page, ['booking', 'login', 'edit'], true) || ($page === 'edit' && !$booking)) {
        $page = 'error';
    }
}

require __DIR__ . '/../app/pages.php';
