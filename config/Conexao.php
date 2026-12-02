<?php

class Conexao {
    private static $host = 'localhost';
    private static $dbName = 'crm_armazem_casa_pet';
    private static $usuario = 'crm_app';
    private static $senha = 'crm123';
    private static $charset = 'utf8mb4';
    private static $instancia = null;

    private function __construct() {
        // Construtor privado para evitar múltiplas instâncias soltas
    }

    public static function getConexao(): PDO {
        if (self::$instancia === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                self::$host,
                self::$dbName,
                self::$charset
            );

            $opcoes = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            try {
                self::$instancia = new PDO($dsn, self::$usuario, self::$senha, $opcoes);
                self::$instancia->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci");
            } catch (PDOException $e) {
                throw new RuntimeException(
                    'Falha ao conectar ao banco de dados MySQL (crm_armazem_casa_pet): ' . $e->getMessage(),
                    (int) $e->getCode(),
                    $e
                );
            }
        }

        return self::$instancia;
    }
}