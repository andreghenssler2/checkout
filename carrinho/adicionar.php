<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Support::redirect('/');
}

try {
    if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
        throw new RuntimeException('Sessão expirada.');
    }

    $id = (int)($_POST['idOferta'] ?? 0);
    $fixed = Support::decimal($_POST['valor_escolhido'] ?? 0);
    $free = Support::decimal($_POST['valor_livre'] ?? 0);
    $value = $free > 0 ? $free : $fixed;

    CartService::add(
        $id,
        $value,
        !empty($_POST['anonimo']),
        MarketingService::sanitizeSource(
            $_POST['origem'] ?? null
        )
    );

    Support::flash(
        'success',
        'Oferta adicionada ao carrinho.'
    );

    Support::redirect('/carrinho/');
} catch (Throwable $e) {
    $_SESSION['_checkout_error'] = $e->getMessage();

    $offer = OfertaRepository::find(
        (int)($_POST['idOferta'] ?? 0)
    );

    Support::redirect(
        '/oferta/'
        . (string)($offer['slug'] ?? '')
    );
}
