<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

final class Rule extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly string $step = '', public readonly string $field = '')
    {
        parent::__construct($message, $status);
    }
}

function database(string $file): PDO
{
    $db = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 3000');
    return $db;
}

function query(PDO $db, string $sql, array $parameters = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function writeTransaction(PDO $db, callable $operation): mixed
{
    // Acquiring the write lock before reads keeps decisions and writes in the same snapshot.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result = $operation();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
}

function catalog(PDO $db): array
{
    return query($db, 'SELECT * FROM services ORDER BY rowid')->fetchAll();
}

function agendaFilters(array $input): array
{
    $view = ($input['view'] ?? null) === 'history' ? 'history' : 'upcoming';
    $date = is_string($input['filter_date'] ?? null) ? $input['filter_date'] : '';
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        $date = '';
    }
    $offset = filter_var($input['offset'] ?? null, FILTER_VALIDATE_INT, ['options' => [
        'min_range' => 0, 'max_range' => 100000,
    ]]) ?: 0;
    return ['view' => $view, 'filter_date' => $date, 'offset' => $offset];
}

function agendaBookings(PDO $db, array $filters, DateTimeImmutable $now): array
{
    $history = $filters['view'] === 'history';
    $condition = $history ? "(status = 'cancelled' OR starts_at <= ?)" : "(status = 'booked' AND starts_at > ?)";
    $order = $history ? 'DESC' : 'ASC';
    $parameters = [$now->format('Y-m-d H:i')];
    if ($filters['filter_date'] !== '') {
        $day = new DateTimeImmutable($filters['filter_date']);
        $condition .= ' AND starts_at >= ? AND starts_at <= ?';
        $parameters[] = $day->format('Y-m-d 00:00');
        $parameters[] = $day->format('Y-m-d 23:59');
    }
    $parameters[] = $filters['offset'];
    return query($db, "SELECT * FROM bookings WHERE $condition ORDER BY starts_at $order, id $order LIMIT 21 OFFSET ?",
        $parameters)->fetchAll();
}

function selectedServices(array $catalog, mixed $ids): array
{
    $services = array_column($catalog, null, 'id');
    if (!is_array($ids) || count($ids) < 1 || count($ids) > count($services)) {
        throw new Rule('Selecione pelo menos um serviço válido.', 422, 'services');
    }
    $selected = [];
    foreach ($ids as $id) {
        if (!is_string($id) || !isset($services[$id]) || isset($selected[$id])) {
            throw new Rule('Selecione serviços válidos, uma vez cada.', 422, 'services');
        }
        $selected[$id] = true;
    }
    return array_values(array_intersect_key($services, $selected));
}

function bookingDate(string $date, DateTimeImmutable $now): DateTimeImmutable
{
    $day = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if (!$day || $day->format('Y-m-d') !== $date || $day < $now->setTime(0, 0)
        || $day > $now->setTime(0, 0)->modify('+30 days')) {
        throw new Rule('Escolha uma data entre hoje e os próximos 30 dias.', 422, 'schedule');
    }
    return $day;
}

function freeTimes(PDO $db, string $date, int $minutes, DateTimeImmutable $now, int $except = 0): array
{
    $day = bookingDate($date, $now);
    $busy = query($db, 'SELECT starts_at FROM slots WHERE starts_at >= ? AND starts_at < ? AND booking_id <> ?',
        [$date . ' 00:00', $day->modify('+1 day')->format('Y-m-d') . ' 00:00', $except])->fetchAll(PDO::FETCH_COLUMN);
    return iterator_to_array(availableTimes($day, $minutes, $now, array_fill_keys($busy, true)), false);
}

function availableTimes(DateTimeImmutable $day, int $minutes, DateTimeImmutable $now, array $busy): Generator
{
    if (in_array((int) $day->format('N'), [1, 7], true)) {
        return;
    }
    $close = $day->setTime(18, 0);
    for ($start = $day->setTime(9, 0); $start->modify("+$minutes minutes") <= $close; $start = $start->modify('+30 minutes')) {
        if ($start <= $now) {
            continue;
        }
        foreach (slotKeys($start, $minutes) as $slot) {
            if (isset($busy[$slot])) {
                continue 2;
            }
        }
        yield $start->format('H:i');
    }
}

function nextAvailable(PDO $db, string $date, int $minutes, DateTimeImmutable $now): array
{
    $day = bookingDate($date, $now)->modify('+1 day');
    $limit = $now->setTime(0, 0)->modify('+30 days');
    $next = null;
    if ($day <= $limit) {
        $rows = query($db, 'SELECT starts_at FROM slots WHERE starts_at >= ? AND starts_at < ?',
            [$day->format('Y-m-d 00:00'), $limit->modify('+1 day')->format('Y-m-d 00:00')])->fetchAll(PDO::FETCH_COLUMN);
        $busy = array_fill_keys($rows, true);
        for (; $day <= $limit; $day = $day->modify('+1 day')) {
            $times = availableTimes($day, $minutes, $now, $busy);
            if ($times->valid()) {
                $next = ['date' => $day->format('Y-m-d'), 'time' => $times->current()];
                break;
            }
        }
    }
    return ['next' => $next, 'until' => $limit->format('Y-m-d')];
}

function slotKeys(DateTimeImmutable $start, int $minutes): array
{
    $slots = [];
    for ($offset = 0; $offset < $minutes; $offset += 30) {
        $slots[] = $start->modify("+$offset minutes")->format('Y-m-d H:i');
    }
    return $slots;
}

function requireTime(PDO $db, string $date, string $time, int $minutes, DateTimeImmutable $now, int $except = 0): string
{
    if (!in_array($time, freeTimes($db, $date, $minutes, $now, $except), true)) {
        throw new Rule('Esse horário não está disponível. Escolha outro.', 409, 'schedule');
    }
    return "$date $time";
}

function reserveSlots(PDO $db, int $id, string $start, int $minutes): void
{
    foreach (slotKeys(new DateTimeImmutable($start), $minutes) as $slot) {
        query($db, 'INSERT INTO slots VALUES (?, ?)', [$slot, $id]);
    }
}

function createBooking(PDO $db, string $key, string $name, string $phone, array $services,
    string $date, string $time, DateTimeImmutable $now): int
{
    $name = trim($name);
    $phone = trim($phone);
    if (preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\x{27}\x{2019}-]{1,79}$/uD', $name) !== 1) {
        throw new Rule('Informe um nome válido com 2 a 80 caracteres.', 422, 'contact', 'name');
    }
    $digits = preg_replace('/\D/', '', $phone);
    if (preg_match('/^[0-9 ()-]{10,18}$/D', $phone) !== 1 || !in_array(strlen($digits), [10, 11], true)) {
        throw new Rule('Informe um telefone com DDD e 10 ou 11 dígitos.', 422, 'contact', 'phone');
    }
    $minutes = array_sum(array_column($services, 'minutes'));
    $price = array_sum(array_column($services, 'price_cents'));
    $names = implode(', ', array_column($services, 'name'));
    $hash = hash('sha256', json_encode([$name, $digits, array_column($services, 'id'), $date, $time], JSON_THROW_ON_ERROR));

    return writeTransaction($db, function () use ($db, $key, $hash, $name, $digits, $minutes, $price, $names, $date, $time, $now) {
        $existing = query($db, 'SELECT id, request_hash FROM bookings WHERE request_key = ?', [$key])->fetch();
        if ($existing) {
            if (!hash_equals($existing['request_hash'], $hash)) {
                throw new Rule('Este formulário já foi enviado. Abra um novo agendamento.', 409);
            }
            return (int) $existing['id'];
        }
        $start = requireTime($db, $date, $time, $minutes, $now);
        query($db, 'INSERT INTO bookings (request_key, request_hash, customer, phone, services, price_cents, minutes, starts_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$key, $hash, $name, $digits, $names, $price, $minutes, $start]);
        $id = (int) $db->lastInsertId();
        reserveSlots($db, $id, $start, $minutes);
        return $id;
    });
}

function activeBooking(PDO $db, int $id, DateTimeImmutable $now): array
{
    $booking = query($db, 'SELECT * FROM bookings WHERE id = ?', [$id])->fetch();
    if (!$booking) {
        throw new Rule('Agendamento não encontrado.', 404);
    }
    if ($booking['status'] !== 'booked' || new DateTimeImmutable($booking['starts_at']) <= $now) {
        throw new Rule('Somente agendamentos futuros e ativos podem ser alterados.', 409);
    }
    return $booking;
}

function changeBooking(PDO $db, int $id, string $expectedStart, string $action, string $date, string $time, DateTimeImmutable $now): void
{
    writeTransaction($db, function () use ($db, $id, $expectedStart, $action, $date, $time, $now) {
        $booking = activeBooking($db, $id, $now);
        if ($booking['starts_at'] !== $expectedStart) {
            throw new Rule('O agendamento mudou. Volte à agenda e confira o horário atual.', 409);
        }
        if ($action === 'reschedule') {
            $start = requireTime($db, $date, $time, (int) $booking['minutes'], $now, $id);
        }
        query($db, 'DELETE FROM slots WHERE booking_id = ?', [$id]);
        if ($action === 'cancel') {
            query($db, "UPDATE bookings SET status = 'cancelled' WHERE id = ?", [$id]);
        } else {
            query($db, 'UPDATE bookings SET starts_at = ? WHERE id = ?', [$start, $id]);
            reserveSlots($db, $id, $start, (int) $booking['minutes']);
        }
    });
}

function login(PDO $db, string $password, int $now): string
{
    return writeTransaction($db, function () use ($db, $password, $now) {
        $account = query($db, 'SELECT * FROM receptionist WHERE id = 1')->fetch();
        $newWindow = $now - $account['window_start'] >= 300;
        $attempts = $newWindow ? 0 : (int) $account['failed_attempts'];
        if ($attempts >= 5) {
            return 'locked';
        }
        if (strlen($password) <= 72 && !str_contains($password, "\0") && password_verify($password, $account['password_hash'])) {
            query($db, 'UPDATE receptionist SET failed_attempts = 0, window_start = 0 WHERE id = 1');
            return hash('sha256', $account['password_hash']);
        }
        query($db, 'UPDATE receptionist SET failed_attempts = ?, window_start = ? WHERE id = 1',
            [$attempts + 1, $newWindow ? $now : $account['window_start']]);
        return 'invalid';
    });
}
