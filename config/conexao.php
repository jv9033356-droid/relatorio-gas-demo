<?php
/**
 * Conexão com o banco. As credenciais vêm do arquivo .env,
 * que não é versionado. Use o .env.example como modelo.
 */
$arquivoEnv = __DIR__ . '/../.env';
$env = is_file($arquivoEnv) ? parse_ini_file($arquivoEnv, false, INI_SCANNER_RAW) : false;

if (!$env || empty($env['DB_HOST']) || empty($env['DB_NAME']) || empty($env['DB_USER'])) {
    http_response_code(500);
    exit('Configure o arquivo .env a partir do .env.example.');
}

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'],
            $env['DB_PORT'] ?? '3306',
            $env['DB_NAME']
        ),
        $env['DB_USER'],
        $env['DB_PASS'] ?? '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    error_log('[Relatorio gas] ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível conectar ao banco de dados.');
}
