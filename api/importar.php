<?php
require __DIR__ . '/conexao.php';

const LIMITE_BYTES = 30 * 1024 * 1024;   // 30 MB de corpo JSON
const LIMITE_LINHAS = 100000;            // instrumentos por base
const NOME_LOCK = 'painel_importacao';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, ['sucesso' => false, 'mensagem' => 'Método não permitido.']);
}

if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') === false) {
    responder(415, ['sucesso' => false, 'mensagem' => 'Use Content-Type application/json.']);
}

// Autorização: senha de publicação validada no servidor (hash no config fora do Apache).
$cfg = carregar_config();
// Senha só é exigida se o config mantiver exigir_senha_publicacao = true (padrão, quando ausente).
if (($cfg['exigir_senha_publicacao'] ?? true) === true) {
    $senha = (string) ($_SERVER['HTTP_X_PAINEL_SENHA'] ?? '');
    $hashSenha = (string) ($cfg['senha_publicacao_hash'] ?? '');
    if ($senha === '' || $hashSenha === '' || !password_verify($senha, $hashSenha)) {
        usleep(500000); // freio simples contra tentativas repetidas
        responder(403, ['sucesso' => false, 'mensagem' => 'Senha incorreta.']);
    }
}

$corpo = file_get_contents('php://input');
if ($corpo === false || $corpo === '') {
    responder(400, ['sucesso' => false, 'mensagem' => 'Corpo da requisição vazio.']);
}
if (strlen($corpo) > LIMITE_BYTES) {
    responder(413, ['sucesso' => false, 'mensagem' => 'Base maior que o limite permitido.']);
}

$base = json_decode($corpo, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($base)) {
    responder(400, ['sucesso' => false, 'mensagem' => 'JSON inválido.']);
}

$erro = validar_base($base);
if ($erro !== null) {
    responder(422, ['sucesso' => false, 'mensagem' => $erro]);
}

$hash = hash('sha256', $corpo);
$quantidade = count($base['I']);
$pdo = conectar();

$resultado = null;
try {
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 15)');
    $lock->execute([NOME_LOCK]);
    if ((int) $lock->fetchColumn() !== 1) {
        responder(409, ['sucesso' => false, 'mensagem' => 'Outra importação está em andamento. Tente em instantes.']);
    }

    $pdo->beginTransaction();

    $atual = $pdo->query(
        'SELECT id, hash_conteudo, criado_em FROM importacoes WHERE ativa = 1 ORDER BY id DESC LIMIT 1 FOR UPDATE'
    )->fetch();

    if ($atual && hash_equals((string) $atual['hash_conteudo'], $hash)) {
        // Reenvio da mesma planilha: não cria versão nova.
        $pdo->commit();
        $resultado = [
            'sucesso' => true,
            'mensagem' => 'Base idêntica à ativa; nada foi alterado.',
            'id' => (int) $atual['id'],
            'quantidade_registros' => $quantidade,
            'up' => (new DateTime($atual['criado_em']))->format(DATE_ATOM),
        ];
    } else {
        $agora = date('Y-m-d H:i:s');
        $pdo->exec('UPDATE importacoes SET ativa = 0 WHERE ativa = 1');
        $ins = $pdo->prepare(
            'INSERT INTO importacoes (data_base, nome_arquivo, criado_em, quantidade_registros, hash_conteudo, ativa, dados)
             VALUES (?, ?, ?, ?, ?, 1, ?)'
        );
        $ins->execute([$base['T'], 'carga ' . $base['T'], $agora, $quantidade, $hash, $corpo]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();

        $resultado = [
            'sucesso' => true,
            'mensagem' => 'Importação gravada.',
            'id' => $id,
            'quantidade_registros' => $quantidade,
            'up' => (new DateTime($agora))->format(DATE_ATOM),
        ];
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('painel importar: ' . $e->getMessage());
    $resultado = ['sucesso' => false, 'mensagem' => 'Não foi possível gravar a base. Nada foi alterado.'];
} finally {
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([NOME_LOCK]);
}

responder($resultado['sucesso'] ? 200 : 500, $resultado);

/* ---------- validação do contrato ---------- */
function validar_base(array $b): ?string
{
    if (!isset($b['T']) || !is_string($b['T']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['T'])) {
        return 'Data-base (T) ausente ou inválida.';
    }
    [$ano, $mes, $dia] = array_map('intval', explode('-', $b['T']));
    if (!checkdate($mes, $dia, $ano)) {
        return 'Data-base (T) não é uma data válida.';
    }
    if (!isset($b['I']) || !is_array($b['I']) || count($b['I']) === 0) {
        return 'Lista de instrumentos (I) vazia ou ausente.';
    }
    if (count($b['I']) > LIMITE_LINHAS) {
        return 'Quantidade de instrumentos acima do limite.';
    }
    foreach ($b['I'] as $linha) {
        if (!is_array($linha) || !isset($linha[0]) || !is_numeric($linha[0])) {
            return 'Estrutura de instrumentos inválida (identificador ausente).';
        }
    }
    if (isset($b['M']) && !is_array($b['M'])) {
        return 'Campo M (metas) inválido.';
    }
    if (isset($b['A']) && !is_array($b['A'])) {
        return 'Campo A (aditivos) inválido.';
    }
    return null;
}
