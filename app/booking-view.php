<?php
$steps = [
    'services' => 'Serviços',
    'schedule' => 'Data e horário',
    'contact' => 'Contato',
    'review' => 'Revisão',
];
$step = ($step ?? '') ?: ($error ? 'review' : ($checkValues ? 'schedule' : 'services'));
$weekdays = [2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb'];
$dateValue = field($_POST, 'date');
?>
<header class="booking-heading">
    <div>
        <a class="back-link" href="<?= $url('home') ?>">← Voltar ao início</a>
        <h1>Agende seu horário</h1>
        <p class="lead">Na Linha Fina, de terça a sábado, das 9h às 18h.</p>
    </div>
    <img src="<?= e($assets) ?>/photos/barbearia.webp" alt="" width="1440" height="960">
</header>
<noscript><p class="notice">Ative o JavaScript para consultar os horários e concluir a reserva.</p></noscript>
<form class="booking-form" action="<?= $url('booking') ?>" method="post" data-booking hidden
    data-step="<?= e($step) ?>" data-selected="<?= e(field($_POST, 'time')) ?>" data-last-date="<?= e($maxDate) ?>" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="request" value="<?= $prototype ? '' : e(preg_match('/^[a-f0-9]{32}$/D', field($_POST, 'request')) ? field($_POST, 'request') : bin2hex(random_bytes(16))) ?>">
    <ol class="progress" aria-label="Etapas do agendamento">
        <?php $number = 0; foreach ($steps as $key => $label): ?>
            <li data-progress="<?= e($key) ?>"><span><?= ++$number ?></span><?= e($label) ?></li>
        <?php endforeach; ?>
    </ol>
    <div class="booking-grid">
        <div class="form-panel wizard-panel">
            <section data-stage="services" aria-labelledby="step-services" hidden>
                <h2 id="step-services" tabindex="-1">Escolha seus serviços</h2>
                <p class="step-hint">Você pode combinar mais de um serviço na mesma reserva.</p>
                <div class="service-grid wizard-services" role="group" aria-labelledby="step-services">
                    <?php serviceChoices($services, $checkValues, $assets); ?>
                </div>
            </section>
            <section data-stage="schedule" aria-labelledby="step-schedule" hidden>
                <h2 id="step-schedule" tabindex="-1">Escolha data e horário</h2>
                <p class="step-hint">Horários de Brasília. As vagas consideram a duração dos seus serviços.</p>
                <fieldset class="day-picker">
                    <legend>Data</legend>
                    <div class="day-controls">
                        <button class="icon-button" type="button" data-day-nav="-1" aria-label="Datas anteriores">←</button>
                        <p data-date-range aria-live="polite"></p>
                        <button class="icon-button" type="button" data-day-nav="1" aria-label="Próximas datas">→</button>
                    </div>
                    <div class="date-options">
                        <?php for ($day = $now->setTime(0, 0), $limit = $day->modify('+30 days'); $day <= $limit; $day = $day->modify('+1 day')):
                            $weekday = $weekdays[(int) $day->format('N')] ?? null;
                            if (!$weekday) { continue; }
                            $value = $day->format('Y-m-d'); ?>
                            <label class="slot day" data-day>
                                <input type="radio" name="date" value="<?= e($value) ?>" <?= $value === $dateValue ? 'checked' : '' ?>>
                                <span><small><?= e($weekday) ?></small><strong><?= e($day->format('d/m')) ?></strong></span>
                            </label>
                        <?php endfor; ?>
                    </div>
                </fieldset>
                <fieldset class="time-picker">
                    <legend>Horário<span data-time-date></span></legend>
                    <div class="time-options" data-time-options></div>
                    <p class="feedback" data-times-status role="status">Selecione uma data para conferir as vagas.</p>
                    <button class="button button-outline button-small" type="button" data-retry hidden>Tentar novamente</button>
                    <button class="button button-outline button-small" type="button" data-find-next hidden>Ver próximo horário disponível</button>
                    <p class="feedback" data-next-result role="status"></p>
                </fieldset>
            </section>
            <section data-stage="contact" aria-labelledby="step-contact" hidden>
                <h2 id="step-contact" tabindex="-1">Seus dados de contato</h2>
                <p class="step-hint">A recepção usa o seu telefone se precisar falar sobre a reserva.</p>
                <div class="fields contact-fields">
                    <div class="contact-field">
                        <label for="booking-name">Seu nome</label>
                        <input id="booking-name" name="name" autocomplete="name" required minlength="2" maxlength="80"
                            aria-describedby="name-error"<?= $invalidField === 'name' ? ' aria-invalid="true"' : '' ?> value="<?= e(field($_POST, 'name')) ?>">
                        <p class="field-error" id="name-error"<?= $invalidField === 'name' ? '' : ' hidden' ?>><?= $invalidField === 'name' ? e($error) : '' ?></p>
                    </div>
                    <div class="contact-field">
                        <label for="booking-phone">Telefone com DDD</label>
                        <input id="booking-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" required maxlength="18"
                            aria-describedby="phone-hint phone-error"<?= $invalidField === 'phone' ? ' aria-invalid="true"' : '' ?> value="<?= e(field($_POST, 'phone')) ?>">
                        <p class="field-hint" id="phone-hint">Exemplo: (61) 90000-0000</p>
                        <p class="field-error" id="phone-error"<?= $invalidField === 'phone' ? '' : ' hidden' ?>><?= $invalidField === 'phone' ? e($error) : '' ?></p>
                    </div>
                </div>
            </section>
            <section data-stage="review" aria-labelledby="step-review" hidden>
                <h2 id="step-review" tabindex="-1">Revise sua reserva</h2>
                <p class="step-hint">Confira os dados antes de confirmar.</p>
                <dl class="details review-details">
                    <div><dt>Serviços</dt><dd data-review="services"></dd></div>
                    <div><dt>Duração e total</dt><dd data-review="total"></dd></div>
                    <div><dt>Data e hora</dt><dd data-review="schedule"></dd></div>
                    <div><dt>Nome</dt><dd data-review="name"></dd></div>
                    <div><dt>Telefone</dt><dd data-review="phone"></dd></div>
                </dl>
                <div class="review-edit-actions">
                    <button class="text-button" type="button" data-edit-step="services">Alterar serviços</button>
                    <button class="text-button" type="button" data-edit-step="schedule">Alterar horário</button>
                    <button class="text-button" type="button" data-edit-step="contact">Editar contato</button>
                </div>
                <p class="muted">Pagamento presencial na barbearia.</p>
            </section>
            <p class="feedback wizard-error" data-step-error role="alert"></p>
        </div>
        <aside class="summary" aria-labelledby="summary-title">
            <h2 id="summary-title">Resumo da reserva</h2>
            <table><thead><tr><th scope="col">Serviço</th><th scope="col">Valor</th></tr></thead>
                <tbody data-items></tbody>
            </table>
            <dl class="totals" aria-live="polite">
                <div><dt>Duração</dt><dd data-duration>0 min</dd></div>
                <div><dt>Total</dt><dd data-total>R$ 0,00</dd></div>
            </dl>
            <p class="summary-time" data-summary-time hidden></p>
            <div class="wizard-actions" data-action-bar>
                <div class="mobile-totals" aria-hidden="true"><strong data-mobile-total></strong><span data-mobile-duration></span></div>
                <div class="wizard-buttons">
                    <button class="button button-outline" type="button" data-back hidden>Voltar</button>
                    <button class="button" type="button" data-next>Continuar <span aria-hidden="true">→</span></button>
                    <button class="button" type="submit" data-confirm hidden>Confirmar agendamento</button>
                </div>
            </div>
        </aside>
    </div>
</form>
