<?php
declare(strict_types=1);

require __DIR__ . '/../app/agenda.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectRule(int $status, callable $operation): void
{
    try {
        $operation();
    } catch (Rule $error) {
        check($error->getCode() === $status, 'Código inesperado: ' . $error->getCode());
        return;
    }
    throw new RuntimeException("Esperava erro $status.");
}

$db = database(':memory:');
$db->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
$now = new DateTimeImmutable('2026-12-01 08:00');
$day = '2026-12-01';
$all = catalog($db);
$combo = selectedServices($all, ['cut', 'beard']);
$cut = selectedServices($all, ['cut']);
expectRule(422, fn () => selectedServices($all, ['cut', 'cut']));
expectRule(422, fn () => selectedServices($all, ['unknown']));
expectRule(422, fn () => freeTimes($db, '2026-12-32', 30, $now));
expectRule(422, fn () => freeTimes($db, "2026-12-01\0", 30, $now));
expectRule(422, fn () => freeTimes($db, '2027-01-01', 30, $now));
check(freeTimes($db, '2026-12-06', 30, $now) === [], 'Domingo deveria estar fechado.');
check(freeTimes($db, '2026-12-07', 30, $now) === [], 'Segunda deveria estar fechada.');
check(in_array('09:30', freeTimes($db, $day, 30, new DateTimeImmutable("$day 09:00")), true), 'Primeiro horário futuro deveria aparecer.');
check(!in_array('09:00', freeTimes($db, $day, 30, new DateTimeImmutable("$day 09:00")), true), 'Horário corrente deveria ser omitido.');
expectRule(409, fn () => createBooking($db, 'out-of-hours', 'Alex Demo', '61900000000', $combo, $day, '17:30', $now));
expectRule(422, fn () => createBooking($db, 'invalid-phone', 'Alex Demo', '123', $cut, $day, '09:00', $now));
$id = createBooking($db, 'first', 'Alex Demo', '(61) 90000-0000', $combo, $day, '09:00', $now);
$original = activeBooking($db, $id, $now);
check((int) $original['price_cents'] === 7500 && (int) $original['minutes'] === 60, 'Preço ou duração divergente.');
check(createBooking($db, 'first', 'Alex Demo', '61900000000', $combo, $day, '09:00', $now) === $id, 'Reenvio deveria retornar a mesma reserva.');
expectRule(409, fn () => createBooking($db, 'first', 'Alex Demo', '61900000000', $combo, $day, '11:00', $now));
expectRule(409, fn () => createBooking($db, 'overlap', 'Ana Demo', '61900000001', $cut, $day, '09:30', $now));
check(in_array('10:00', freeTimes($db, $day, 30, $now), true), 'O primeiro horário adjacente deveria estar livre.');
$other = createBooking($db, 'other', 'Ana Demo', '61900000001', $cut, $day, '10:30', $now);
expectRule(409, fn () => changeBooking($db, $id, $original['starts_at'], 'reschedule', $day, '10:00', $now));
check(activeBooking($db, $id, $now)['starts_at'] === $original['starts_at'], 'Conflito alterou a reserva original.');
check(!in_array('09:30', freeTimes($db, $day, 30, $now), true), 'Conflito liberou a reserva original.');
changeBooking($db, $id, $original['starts_at'], 'reschedule', $day, '09:30', $now);
expectRule(409, fn () => changeBooking($db, $id, $original['starts_at'], 'cancel', '', '', $now));
changeBooking($db, $id, "$day 09:30", 'cancel', '', '', $now);
check(in_array('09:00', freeTimes($db, $day, 60, $now), true), 'Cancelamento não liberou os intervalos.');
check(!in_array('10:30', freeTimes($db, $day, 30, $now), true), 'Cancelamento afetou outra reserva.');
check(query($db, 'SELECT status FROM bookings WHERE id = ?', [$id])->fetchColumn() === 'cancelled', 'Histórico deveria manter status cancelado.');
check(createBooking($db, 'first', 'Alex Demo', '61900000000', $combo, $day, '09:00', $now) === $id, 'Reenvio após cancelamento recriou reserva.');
check((int) query($db, 'SELECT COUNT(*) FROM bookings')->fetchColumn() === 2, 'Houve criação duplicada.');
check((int) query($db, 'SELECT booking_id FROM slots')->fetchColumn() === $other, 'Slot restante incorreto.');

$later = createBooking($db, 'later', 'Outro Cliente', '61900000002', $cut, '2026-12-02', '09:00', $now);
check(nextAvailable($db, $day, 60, $now) === [
    'next' => ['date' => '2026-12-02', 'time' => '09:30'], 'until' => '2026-12-31',
], 'A próxima vaga deve caber depois de um intervalo ocupado.');
check(nextAvailable($db, '2026-12-05', 60, $now)['next'] === ['date' => '2026-12-08', 'time' => '09:00'],
    'A busca deve pular domingo e segunda.');
check(nextAvailable($db, '2026-12-31', 60, $now) === ['next' => null, 'until' => '2026-12-31'],
    'O resultado sem vagas deve respeitar o último dia de reservas.');
check(array_column(agendaBookings($db, agendaFilters([]), $now), 'id') === [$other, $later], 'A agenda deve começar pelos horários futuros mais próximos.');
check(array_column(agendaBookings($db, agendaFilters(['filter_date' => '2026-12-02']), $now), 'id') === [$later], 'O filtro de data deve limitar os resultados.');
check(array_column(agendaBookings($db, agendaFilters(['view' => 'history']), $now), 'id') === [$id], 'O histórico deve incluir um cancelamento futuro.');
$cutoff = new DateTimeImmutable("$day 10:30");
check(array_column(agendaBookings($db, agendaFilters(['view' => 'history']), $cutoff), 'id') === [$other, $id], 'O histórico deve partir do horário mais recente e incluir o instante atual.');
check(agendaFilters(['view' => 'unknown', 'filter_date' => '2026-02-30', 'offset' => -1]) === [
    'view' => 'upcoming', 'filter_date' => '', 'offset' => 0,
], 'Filtros inválidos devem retornar aos padrões.');

$password = bin2hex(random_bytes(10));
query($db, 'INSERT INTO receptionist (id, password_hash) VALUES (1, ?)', [password_hash($password, PASSWORD_DEFAULT)]);
$epoch = $now->getTimestamp();
for ($attempt = 0; $attempt < 5; $attempt++) {
    check(login($db, 'senha incorreta', $epoch + $attempt) === 'invalid', 'Falha de login não registrada.');
}
check(login($db, $password, $epoch + 5) === 'locked', 'Limite de login não aplicado.');
check(strlen(login($db, $password, $epoch + 300)) === 64, 'Login deveria funcionar após a janela.');
echo "Agenda SQLite: validação, cálculo, sobreposição, reenvio, remarcação, cancelamento, filtros e login passaram.\n";
