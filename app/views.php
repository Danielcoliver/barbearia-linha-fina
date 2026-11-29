<?php
declare(strict_types=1);

function e(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(array $input, string $name): string
{
    return is_string($input[$name] ?? null) ? $input[$name] : '';
}

function redirect(string $page, int $id = 0, array $parameters = []): never
{
    header('Location: ' . pageUrl($page, false, $id, $parameters), true, 303);
    exit;
}

function sendJson(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

function requireCsrf(string $token): void
{
    if (!hash_equals($token, field($_POST, 'csrf'))) {
        throw new Rule('O formulário expirou. Recarregue a página e tente novamente.', 403);
    }
}

function money(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function localDate(string $startsAt): string
{
    return (new DateTimeImmutable($startsAt))->format('d/m/Y · H:i');
}

function pageUrl(string $page, bool $prototype, int $id = 0, array $parameters = []): string
{
    $query = $id ? ['id' => $id] + $parameters : $parameters;
    if ($prototype) {
        return ($page === 'home' ? 'index' : $page) . '.html' . ($parameters ? '?' . http_build_query($parameters) : '');
    }
    if ($page === 'home') {
        return '/';
    }
    $base = in_array($page, ['login', 'agenda', 'edit', 'logout'], true) ? '/recepcao/' : '/';
    return $page === 'login' ? $base : $base . '?' . http_build_query(['page' => $page] + $query);
}

function serviceChoices(array $services, array $selected, string $assets): void
{
    $photos = ['cut' => 'corte', 'beard' => 'barba', 'finish' => 'acabamento'];
    foreach ($services as $service):
        $photo = $photos[$service['id']] ?? null;
        ?>
        <label class="service-option">
            <input type="checkbox" name="services[]" value="<?= e($service['id']) ?>"
                data-name="<?= e($service['name']) ?>" data-price="<?= e($service['price_cents']) ?>"
                data-minutes="<?= e($service['minutes']) ?>" <?= in_array($service['id'], $selected, true) ? 'checked' : '' ?>>
            <?php if ($photo): ?><img src="<?= e($assets . '/photos/' . $photo . '.webp') ?>" alt="" width="640" height="426" loading="lazy"><?php endif; ?>
            <span class="service-copy">
                <strong class="service-name"><?= e($service['name']) ?></strong>
                <span class="selection-tag" aria-hidden="true">✓ Selecionado</span>
                <span class="service-description"><?= e($service['description']) ?></span>
                <span class="service-meta"><b><?= e(money((int) $service['price_cents'])) ?></b><span><?= e($service['minutes']) ?> min</span></span>
            </span>
        </label>
        <?php
    endforeach;
}
