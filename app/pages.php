<?php
$prototype = $prototype ?? false;
$receptionArea = $receptionArea ?? false;
$assets = $prototype ? 'assets' : '/assets';
$url = fn (string $name, int $id = 0, array $parameters = []): string => e(pageUrl($name, $prototype, $id, $parameters));
$titles = [
    'home' => 'Corte, barba e acabamento',
    'booking' => 'Agende seu horário',
    'confirmation' => 'Sua reserva',
    'login' => 'Área da recepção',
    'agenda' => 'Agenda da recepção',
    'edit' => 'Gerenciar agendamento',
    'error' => 'Não foi possível continuar',
];
$selections = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
$serviceIds = array_column($services, 'id');
$checkValues = is_array($selections['services'] ?? null)
    ? array_values(array_filter($selections['services'], fn ($id) => in_array($id, $serviceIds, true))) : [];
$minDate = $now->format('Y-m-d');
$maxDate = $now->modify('+30 days')->format('Y-m-d');
$invalidField = $invalidField ?? '';
$contactNumber = getenv('LINHA_FINA_CONTACT_PHONE') ?: '';
$contactNumber = preg_match('/^\+55[1-9][0-9]{9,10}$/D', $contactNumber) ? $contactNumber : '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#151412">
    <title><?= e($titles[$page]) ?> | Barbearia Linha Fina</title>
    <link rel="stylesheet" href="<?= e($assets) ?>/style.css">
    <script src="<?= e($assets) ?>/app.js" defer></script>
</head>
<body<?= $prototype ? ' data-prototype' : '' ?>>
<a class="skip" href="#conteudo">Pular para o conteúdo</a>
<header class="site-header"><div class="wrap header-row">
    <a class="brand" href="<?= $url('home') ?>"><span class="brand-mark" aria-hidden="true">LF</span><span>Linha Fina<small>Barbearia</small></span></a>
    <?php if ($receptionArea): ?>
        <span class="staff-label">Área da equipe</span>
    <?php else: ?>
        <nav aria-label="Menu principal">
            <a href="<?= $url('home') ?>#servicos">Serviços</a>
            <a class="button button-outline button-small" href="<?= $url('booking') ?>"<?= $page === 'home' ? ' data-catalog-link' : '' ?>>Agendar</a>
        </nav>
    <?php endif; ?>
</div></header>
<?php if ($prototype): ?><div class="prototype-banner">Protótipo navegável · Dados e ações simulados</div><?php endif; ?>
<main id="conteudo" class="<?= $page === 'home' ? 'home' : 'wrap inner' ?>" tabindex="-1">
<?php if ($page === 'home'): ?>
    <section class="hero" aria-labelledby="hero-title">
        <img class="hero-image" src="<?= e($assets) ?>/photos/barbearia.webp" alt="" width="1440" height="960" fetchpriority="high">
        <div class="wrap hero-copy">
            <p class="eyebrow">Terça a sábado · 9h às 18h</p>
            <h1 id="hero-title">Corte no estilo.<br><em>Hora marcada.</em></h1>
            <p class="lead">Escolha o seu serviço e reserve um horário na Linha Fina.</p>
            <a class="button" href="#servicos">Escolher serviços <span aria-hidden="true">↓</span></a>
        </div>
    </section>
    <section class="wrap services" id="servicos" aria-labelledby="services-title">
        <h2 id="services-title">Selecione seus serviços</h2>
        <p class="lead">Escolha um serviço ou combine os três no mesmo horário.</p>
        <form action="<?= e($prototype ? 'booking.html' : '/') ?>" method="get" data-catalog>
            <?php if (!$prototype): ?><input type="hidden" name="page" value="booking"><?php endif; ?>
            <div class="service-grid" role="group" aria-label="Serviços disponíveis">
                <?php serviceChoices($services, $checkValues, $assets); ?>
            </div>
            <div class="catalog-total" data-action-bar>
                <div aria-live="polite"><strong data-catalog-total>R$ 0,00</strong><span data-catalog-duration>Escolha os serviços para calcular o tempo.</span></div>
                <button class="button" type="submit">Continuar agendamento <span aria-hidden="true">→</span></button>
            </div>
        </form>
    </section>
    <section class="wrap customer-help" id="atendimento" aria-labelledby="help-title">
        <h2 id="help-title">Atendimento ao cliente</h2>
        <p>Para remarcar ou cancelar, informe à recepção o código do seu comprovante. Atendemos de terça a sábado, das 9h às 18h.</p>
        <?php if ($contactNumber): ?>
            <a class="button button-outline" href="<?= e('tel:' . $contactNumber) ?>">Ligar para a barbearia</a>
        <?php else: ?>
            <p class="muted">As alterações são atendidas presencialmente na barbearia.</p>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php if ($error && $page !== 'error' && $invalidField === ''): ?><p class="notice error" role="alert" tabindex="-1" data-server-error><?= e($error) ?></p><?php endif; ?>
    <?php if ($page === 'booking'): ?>
        <?php require __DIR__ . '/booking-view.php'; ?>
    <?php elseif ($page === 'confirmation'): ?>
        <section class="form-panel narrow receipt">
            <p class="eyebrow">Comprovante · <?= e(sprintf('LF-%05d', $booking['id'])) ?></p>
            <h1><?= $booking['status'] === 'cancelled' ? 'Agendamento cancelado' : 'Agendamento confirmado' ?></h1>
            <dl class="details" data-confirmation>
                <div><dt>Serviços</dt><dd data-confirm-services><?= e($booking['services']) ?></dd></div>
                <div><dt>Quando</dt><dd data-confirm-date><?= e(localDate($booking['starts_at'])) ?></dd></div>
                <div><dt>Duração</dt><dd data-confirm-duration><?= e($booking['minutes']) ?> min</dd></div>
                <div><dt>Total</dt><dd data-confirm-price><?= e(money((int) $booking['price_cents'])) ?></dd></div>
            </dl>
            <?php if ($prototype): ?>
                <template data-confirmation-catalog>
                    <?php foreach ($services as $service): ?>
                        <span data-service-id="<?= e($service['id']) ?>" data-name="<?= e($service['name']) ?>"
                            data-price="<?= e($service['price_cents']) ?>" data-minutes="<?= e($service['minutes']) ?>"></span>
                    <?php endforeach; ?>
                </template>
            <?php endif; ?>
            <?php if ($booking['status'] !== 'cancelled'): ?><p class="muted">Pagamento na barbearia.</p><?php endif; ?>
            <section class="receipt-help" aria-labelledby="receipt-help-title">
                <h2 id="receipt-help-title"><?= $booking['status'] === 'cancelled' ? 'Dúvidas sobre o cancelamento?' : 'Precisa alterar sua reserva?' ?></h2>
                <p>Informe à recepção o código <strong><?= e(sprintf('LF-%05d', $booking['id'])) ?></strong>.
                    <?php if (!$contactNumber): ?>Procure a barbearia presencialmente, de terça a sábado, das 9h às 18h.<?php endif; ?>
                </p>
                <?php if ($contactNumber): ?><a href="<?= e('tel:' . $contactNumber) ?>">Ligar para a barbearia</a><?php endif; ?>
            </section>
            <div class="receipt-actions">
                <button type="button" class="button" data-print hidden>Imprimir comprovante</button>
                <a class="button button-outline" href="<?= $url('home') ?>">Voltar ao início</a>
            </div>
        </section>
    <?php elseif ($page === 'login'): ?>
        <section class="form-panel narrow">
            <p class="eyebrow">Acesso da equipe</p><h1>Área da recepção</h1>
            <p>Entre para consultar e gerenciar os agendamentos.</p>
            <form action="<?= $url('login') ?>" method="post" class="stack" data-login>
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <label>Senha da recepção<input type="password" name="password" autocomplete="current-password" required maxlength="72"></label>
                <button class="button" type="submit">Entrar na agenda</button>
                <?php if ($prototype): ?><p class="muted">Para testar, digite qualquer senha fictícia.</p><?php endif; ?>
            </form>
        </section>
    <?php elseif ($page === 'agenda'): ?>
        <?php
        $history = $agendaFilters['view'] === 'history';
        $offset = $agendaFilters['offset'];
        $filters = [...$agendaFilters, 'offset' => 0];
        $emptyAgenda = $history ? 'Nenhum registro no histórico para este filtro.' : 'Nenhum atendimento futuro para este filtro.';
        ?>
        <div class="section-row">
            <div><p class="eyebrow">Recepção</p><h1>Agenda da recepção</h1></div>
            <form action="<?= $url('logout') ?>" method="post" data-logout><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="button button-secondary" type="submit">Sair</button></form>
        </div>
        <?php if (!empty($_SESSION['notice'])): ?>
            <p class="notice" role="status"><?= e($_SESSION['notice']) ?></p>
            <?php unset($_SESSION['notice']); ?>
        <?php endif; ?>
        <?php if ($prototype): ?><p class="notice" role="status" data-agenda-notice hidden></p><?php endif; ?>
        <div class="agenda-controls">
            <nav aria-label="Visões da agenda">
                <?php foreach (['upcoming' => 'Próximos atendimentos', 'history' => 'Histórico'] as $view => $label): ?>
                    <a class="button button-outline" data-agenda-view="<?= e($view) ?>"
                        href="<?= $url('agenda', 0, [...$filters, 'view' => $view]) ?>"<?= $view === $agendaFilters['view'] ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="get" action="<?= e($prototype ? 'agenda.html' : '/recepcao/') ?>" data-agenda-filter>
                <?php if (!$prototype): ?><input type="hidden" name="page" value="agenda"><?php endif; ?>
                <input type="hidden" name="view" value="<?= e($agendaFilters['view']) ?>">
                <label>Data <input type="date" name="filter_date" value="<?= e($agendaFilters['filter_date']) ?>"></label>
                <button class="button button-outline" type="submit">Filtrar</button>
                <a data-clear-filter href="<?= $url('agenda', 0, [...$filters, 'filter_date' => '']) ?>"<?= $agendaFilters['filter_date'] === '' ? ' hidden' : '' ?>>Limpar data</a>
            </form>
        </div>
        <p class="notice" data-agenda-empty<?= $bookings ? ' hidden' : '' ?>><?= e($emptyAgenda) ?></p>
        <?php if ($bookings): ?>
            <div class="table-wrap" data-agenda-table role="region" aria-label="Lista de agendamentos" tabindex="0">
                <table class="agenda-table">
                    <thead><tr><th scope="col">Data e hora</th><th scope="col">Cliente</th><th scope="col">Serviços</th><th scope="col">Total</th><th scope="col">Situação</th><th scope="col">Ações</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($bookings, 0, 20) as $row): ?>
                        <tr data-agenda-row data-date="<?= e(substr($row['starts_at'], 0, 10)) ?>" data-status="<?= e($row['status']) ?>">
                            <td data-row-date><?= e(localDate($row['starts_at'])) ?></td>
                            <td><?= e($row['customer']) ?><small><?= e($row['phone']) ?></small></td>
                            <td><?= e($row['services']) ?><small><?= e($row['minutes']) ?> min</small></td>
                            <td><?= e(money((int) $row['price_cents'])) ?></td>
                            <td><span class="badge" data-row-status><?= $row['status'] === 'booked' ? 'Agendado' : 'Cancelado' ?></span></td>
                            <td><?php if ($row['status'] === 'booked' && ($prototype || new DateTimeImmutable($row['starts_at']) > $now)): ?>
                                <a data-row-action href="<?= $url('edit', (int) $row['id'], $agendaFilters) ?>" aria-label="Gerenciar reserva de <?= e($row['customer']) ?>">Gerenciar</a>
                            <?php else: ?>—<?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($offset || count($bookings) > 20): ?>
            <nav class="pager" aria-label="Páginas da agenda">
                <?php if ($offset): ?><a href="<?= $url('agenda', 0, [...$filters, 'offset' => max(0, $offset - 20)]) ?>">Anteriores</a><?php endif; ?>
                <?php if (count($bookings) > 20): ?><a href="<?= $url('agenda', 0, [...$filters, 'offset' => $offset + 20]) ?>">Próximos</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php elseif ($page === 'edit'): ?>
        <a data-agenda-back href="<?= $url('agenda', 0, $agendaFilters) ?>">← Voltar à agenda</a>
        <section class="form-panel narrow edit-panel">
            <h1>Gerenciar agendamento</h1>
            <p><?= e($booking['customer']) ?> · <?= e($booking['services']) ?> · <?= e($booking['minutes']) ?> min</p>
            <p><strong>Horário atual</strong> <?= e(localDate($booking['starts_at'])) ?></p>
            <form action="<?= $url('edit', (int) $booking['id'], $agendaFilters) ?>" method="post" class="stack"
                data-schedule="reschedule" data-booking-id="<?= e($booking['id']) ?>"
                data-selected="<?= e(field($_POST, 'time')) ?>">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="expected" value="<?= e($booking['starts_at']) ?>">
                <input type="hidden" name="action" value="reschedule">
                <div class="fields">
                    <label>Nova data<input type="date" name="date" required<?= $prototype ? '' : ' min="' . e($minDate) . '" max="' . e($maxDate) . '"' ?> value="<?= e(field($_POST, 'date') ?: substr($booking['starts_at'], 0, 10)) ?>"></label>
                    <label>Novo horário<select name="time" required disabled><option value="">Consultar horários</option></select></label>
                </div>
                <p class="feedback" data-times-status role="status"></p>
                <button class="button" type="submit" disabled>Salvar novo horário</button>
            </form>
            <details class="cancel-panel"><summary>Cancelar agendamento</summary>
                <p>O horário ficará disponível para outra pessoa.</p>
                <form method="post" action="<?= $url('edit', (int) $booking['id'], $agendaFilters) ?>" data-cancel>
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="expected" value="<?= e($booking['starts_at']) ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button class="button button-danger" type="submit">Confirmar cancelamento</button>
                </form>
            </details>
        </section>
    <?php else: ?>
        <section class="form-panel narrow"><h1><?= e($titles['error']) ?></h1><p role="alert"><?= e($error) ?></p><a class="button" href="<?= $url($receptionArea ? 'login' : 'home') ?>"><?= $receptionArea ? 'Voltar à recepção' : 'Voltar ao início' ?></a></section>
    <?php endif; ?>
<?php endif; ?>
</main>
<footer class="site-footer"><div class="wrap footer-row"><strong>Barbearia Linha Fina</strong><span>Terça a sábado, 9h às 18h</span><span>Projeto acadêmico · CEUB</span></div></footer>
</body>
</html>
