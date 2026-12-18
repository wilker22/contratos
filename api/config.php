<?php
/*
 * Copie para: C:\laragon\umc_config\config.php
 * (fora de C:\laragon\www, para o Apache não servir este arquivo)
 * Gere o hash da senha de publicação com:
 *   php -r "echo password_hash('SUA_SENHA_DE_PUBLICACAO', PASSWORD_DEFAULT);"
 */
return [
    'host' => 'localhost',
    'banco' => 'umc',
    'usuario' => 'umc_app',
    'senha' => 'TROCAR_SENHA_FORTE',
    'exigir_senha_publicacao' => false,   // false = carregar planilha sem senha; true = exige senha
    'senha_publicacao_hash' => 'COLE_AQUI_O_HASH_GERADO',
];
