<?php
require __DIR__ . '/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    responder(405, ['sucesso' => false, 'mensagem' => 'Método não permitido.']);
}

$pdo = conectar();

try {
    $linha = $pdo->query(
        'SELECT criado_em, dados FROM importacoes WHERE ativa = 1 ORDER BY id DESC LIMIT 1'
    )->fetch();
} catch (PDOException $e) {
    error_log('painel consultar: ' . $e->getMessage());
    responder(500, ['sucesso' => false, 'mensagem' => 'Não foi possível consultar a base.']);
}

// Banco vazio: resposta controlada, diferente de falha.
if (!$linha) {
    responder(200, ['sucesso' => true, 'dados' => null]);
}

$base = json_decode((string) $linha['dados'], true);
if (!is_array($base) || json_last_error() !== JSON_ERROR_NONE) {
    error_log('painel consultar: JSON armazenado inválido');
    responder(500, ['sucesso' => false, 'mensagem' => 'A base armazenada está corrompida.']);
}

// "up" = momento em que a base foi gravada no servidor (usado pelo painel).
$base['up'] = (new DateTime($linha['criado_em']))->format(DATE_ATOM);

responder(200, ['sucesso' => true, 'dados' => $base]);