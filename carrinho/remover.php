<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Support::redirect('/carrinho/');
}

if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
    Support::flash('error', 'Sessão expirada.');
    Support::redirect('/carrinho/');
}

CartService::remove(
    (int)($_POST['idOferta'] ?? 0)
);

Support::flash(
    'success',
    'Item removido do carrinho.'
);

Support::redirect('/carrinho/');
