<?php
declare(strict_types=1);

date_default_timezone_set('America/Recife');

/*
 * Configuração (host, banco, usuário, senha e hash da senha de publicação)
 * fica FORA da pasta pública do Apache:
 *   C:\laragon\umc_config\config.php
 * Modelo em config_exemplo/config.php deste pacote.
 */
function carregar_config(): array
{
    $arquivo = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'umc_config' . DIRECTORY_SEPARATOR . 'config.php';
    if (!is_file($arquivo)) {
        error_log('painel: arquivo de configuração não encontrado em ' . $arquivo);
        responder(500, ['sucesso' => false, 'mensagem' => 'Configuração do servidor ausente.']);
    }
    $cfg = require $arquivo;
    if (!is_array($cfg)) {
        error_log('painel: configuração inválida');
        responder(500, ['sucesso' => false, 'mensagem' => 'Configuração do servidor inválida.']);
    }
    return $cfg;
}

function conectar(): PDO
{
    $c = carregar_config();
    try {
        return new PDO(
            "mysql:host={$c['host']};dbname={$c['banco']};charset=utf8mb4",
            $c['usuario'],
            $c['senha'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('painel: falha de conexão com o banco: ' . $e->getMessage());
        responder(500, ['sucesso' => false, 'mensagem' => 'Não foi possível conectar ao banco.']);
    }
}

function responder(int $codigo, array $corpo): void
{
    $json = json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $json === false ? '{"sucesso":false,"mensagem":"Erro interno ao montar a resposta."}' : $json;
    exit;
}